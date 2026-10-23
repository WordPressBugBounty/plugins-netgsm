<?php

if (!defined('ABSPATH')) exit;

/**
 * Cloudflare Turnstile ile OTP SMS isteklerinin bot korumasi (istege bagli).
 *
 * Kayit formu, klasik odeme ve blok odeme sayfasindaki "kod gonder" istekleri
 * ayni sunucu servisine (netgsm_sendtf2SMS) gidiyor. Bu yuzden koruma tek bir
 * ac/kapa ile hepsini birden kapsar; ayri ayri acilabilseydi istege type=cod
 * eklenerek korumasiz yol kullanilabilirdi.
 *
 * Varsayilan kapali. Ac/kapa acik olsa bile Site Key ve Secret Key girilmeden
 * devreye girmez; boylece anahtarsiz bir sitede kayit formu kilitlenmez.
 *
 * Fonksiyonlar dosya kokunde tanimli (login-otp.php ile ayni sebep):
 * netgsm_options() sadece admin_init'te calisiyor, on yuz istekleri onu gormez.
 */

const NETGSM_TURNSTILE_SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
const NETGSM_TURNSTILE_VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

function netgsm_turnstile_site_key()
{
    return trim((string) get_option('netgsm_turnstile_site_key', ''));
}

function netgsm_turnstile_secret_key()
{
    return trim((string) get_option('netgsm_turnstile_secret_key', ''));
}

/**
 * Koruma gercekten devrede mi? Ac/kapa acik VE iki anahtar da girilmis olmali.
 */
function netgsm_turnstile_enabled()
{
    return get_option('netgsm_turnstile_control') == 1
        && netgsm_turnstile_site_key() !== ''
        && netgsm_turnstile_secret_key() !== '';
}

/**
 * Cloudflare'in test anahtarlari (1x/2x/3x0000...) mi girilmis?
 * "Her zaman gecer" test anahtari HER token'i kabul eder; canli sitede
 * kullanilirsa koruma sessizce etkisiz kalir. Panelde uyari icin.
 */
function netgsm_turnstile_using_test_keys()
{
    $pattern = '/^[123]x0{10}/';
    return preg_match($pattern, netgsm_turnstile_site_key()) === 1
        || preg_match($pattern, netgsm_turnstile_secret_key()) === 1;
}

/*
 * Ayar kayit (register_setting) temizleyicileri.
 */
function netgsm_turnstile_sanitize_control($value)
{
    return $value == 1 ? '1' : '';
}

function netgsm_turnstile_sanitize_site_key($value)
{
    return is_string($value) ? trim(sanitize_text_field($value)) : '';
}

/**
 * Secret Key panelde sayfaya basilmiyor; form bos gelirse kayitli anahtar korunur.
 */
function netgsm_turnstile_sanitize_secret($value)
{
    $value = is_string($value) ? trim(sanitize_text_field($value)) : '';
    if ($value === '') {
        return netgsm_turnstile_secret_key();
    }
    return $value;
}

/**
 * Cloudflare script'ini ve yardimci JS'i kuyruga ekler. Sadece kutucuk basilan
 * sayfalarda cagrilir; script footer'da basildigi icin sayfa govdesinden
 * cagrilmasi sorun degil. Boylece tema acilir pencerelerindeki kayit formlari
 * da calisir, ama script tum sitede yuklenmez.
 */
function netgsm_turnstile_enqueue()
{
    if (!netgsm_turnstile_enabled() || wp_script_is('netgsm-turnstile', 'enqueued')) {
        return;
    }
    // Surum null: Cloudflare script adresine ?ver= eklenmesin.
    wp_enqueue_script('netgsm-turnstile', NETGSM_TURNSTILE_SCRIPT_URL, array(), null, true);
    wp_add_inline_script('netgsm-turnstile', netgsm_turnstile_inline_js(), 'before');
}

add_filter('script_loader_tag', 'netgsm_turnstile_script_tag', 10, 2);
function netgsm_turnstile_script_tag($tag, $handle)
{
    if ($handle === 'netgsm-turnstile' && strpos($tag, ' async') === false) {
        $tag = str_replace(' src=', ' async defer src=', $tag);
    }
    return $tag;
}

/**
 * OTP formuna kutucugun yerlesecegi alani basar. Koruma kapaliysa hicbir sey basmaz.
 *
 * Alanla birlikte basilan kisa script, sayfa ilk yuklendiginde de klasik odeme
 * sayfasi bolumu AJAX ile yeniden cizildiginde de (jQuery eklenen script'leri
 * calistirir) kutucugu cizer.
 */
function netgsm_turnstile_widget($container_id)
{
    if (!netgsm_turnstile_enabled()) {
        return;
    }
    netgsm_turnstile_enqueue();

    $id = wp_json_encode((string) $container_id);
    echo '<div id="' . esc_attr($container_id) . '" class="netgsm-turnstile" style="margin:10px 0;"></div>';
    echo '<script>(function () { var go = function () { if (window.netgsmTurnstile) { netgsmTurnstile.render(' . $id . '); } };'
        . ' if (document.readyState === "loading") { document.addEventListener("DOMContentLoaded", go); } else { go(); } })();</script>';
}

/**
 * Ön yuz yardimcisi: window.netgsmTurnstile
 *
 *   render(id) — kutucugu cizer; ayni alanda tekrar cagrilirsa bir sey yapmaz.
 *                Alan gizliyse (orn. kapida odeme secilmemis, acilir pencere
 *                kapali) gorunur olana kadar bekler.
 *   check(id)  — gondermeden once cagrilir: token varsa doner, yoksa
 *                kullaniciyi uyarir ve false doner.
 *   reset(id)  — token tek kullanimlik; her yanittan sonra cagrilir.
 */
function netgsm_turnstile_inline_js()
{
    $site_key = wp_json_encode(netgsm_turnstile_site_key());

    return <<<JS
window.netgsmTurnstile = (function () {
    var siteKey = {$site_key};
    var widgets = {};
    var waiting = {};
    var tries = {};

    function isHidden(el) {
        return el.getClientRects().length === 0;
    }

    function later(id, ms) {
        if (waiting[id]) { return; }
        waiting[id] = true;
        setTimeout(function () { waiting[id] = false; render(id); }, ms);
    }

    function render(id) {
        var el = document.getElementById(id);
        if (!el || el.getAttribute('data-netgsm-ts') === '1') { return; }

        if (!window.turnstile || typeof window.turnstile.render !== 'function') {
            tries[id] = (tries[id] || 0) + 1;
            if (tries[id] <= 300) { later(id, 200); }
            return;
        }
        if (isHidden(el)) {
            later(id, 500);
            return;
        }

        // Alan yeniden cizildiyse (klasik odeme sayfasi) eski kutucugu temizle
        if (widgets[id] !== undefined) {
            try { window.turnstile.remove(widgets[id]); } catch (e) {}
        }
        el.setAttribute('data-netgsm-ts', '1');
        widgets[id] = window.turnstile.render(el, { sitekey: siteKey, size: 'flexible' });
    }

    function token(id) {
        if (!window.turnstile || widgets[id] === undefined) { return ''; }
        try { return window.turnstile.getResponse(widgets[id]) || ''; } catch (e) { return ''; }
    }

    function reset(id) {
        if (!window.turnstile || widgets[id] === undefined) { return; }
        try { window.turnstile.reset(widgets[id]); } catch (e) {}
    }

    function check(id) {
        render(id);
        if (!window.turnstile) {
            alert('Güvenlik doğrulaması yüklenemedi. Lütfen sayfayı yenileyin; sorun devam ederse reklam engelleyicinizi kapatıp tekrar deneyin.');
            return false;
        }
        var t = token(id);
        if (!t) {
            // Blok odeme sayfasi alani DOM'da tasiyabiliyor; tasinan kutucuk bozulursa
            // yenilenmesi icin sifirla, kullanici bir saniye sonra tekrar deneyebilir.
            reset(id);
            alert('Lütfen güvenlik doğrulamasını tamamlayın ve tekrar deneyin.');
            return false;
        }
        return t;
    }

    return { render: render, token: token, reset: reset, check: check };
})();
JS;
}

/**
 * Token'i Cloudflare'e dogrulatir.
 *
 * true:  token gecerli VEYA Cloudflare'e ulasilamadi.
 * false: token yok, gecersiz, suresi dolmus ya da daha once kullanilmis.
 *
 * Cloudflare'e ulasilamazsa istek gecirilir: saldirgan sunucunun Cloudflare
 * baglantisini kesemez, bu durum yalnizca sitenin kendi ag sorununda olusur;
 * o sirada kayit/odeme akisini kilitlememek icin bilincli tercih.
 *
 * remoteip bilerek gonderilmiyor: proxy/Cloudflare arkasindaki sitelerde
 * REMOTE_ADDR ziyaretcinin degil proxy'nin IP'si olur ve dogrulama gercek
 * kullanicilar icin de basarisiz olabilir.
 */
function netgsm_turnstile_verify($token)
{
    $token = is_string($token) ? trim($token) : '';
    // Cloudflare token'lari en fazla 2048 karakter.
    if ($token === '' || strlen($token) > 2048) {
        return false;
    }

    $response = wp_remote_post(NETGSM_TURNSTILE_VERIFY_URL, array(
        'timeout' => 10,
        'body'    => array(
            'secret'   => netgsm_turnstile_secret_key(),
            'response' => $token,
        ),
    ));

    if (is_wp_error($response)) {
        error_log('[netgsm] Turnstile doğrulama servisine ulaşılamadı, istek geçirildi: ' . $response->get_error_message());
        return true;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $data = json_decode(wp_remote_retrieve_body($response), true);

    if ($code >= 500 || !is_array($data) || !isset($data['success'])) {
        error_log('[netgsm] Turnstile doğrulama servisinden beklenmeyen yanıt (HTTP ' . $code . '), istek geçirildi.');
        return true;
    }

    if ($data['success'] === true) {
        return true;
    }

    $errors = (isset($data['error-codes']) && is_array($data['error-codes'])) ? $data['error-codes'] : array();
    if (in_array('invalid-input-secret', $errors, true) || in_array('missing-input-secret', $errors, true)) {
        // Site sahibinin yanlis anahtar girdigi durum; kayitlarda gorunur olsun.
        error_log('[netgsm] Turnstile Secret Key geçersiz. Netgsm > Üyelik Doğrulama ekranındaki anahtarı kontrol edin.');
    }
    return false;
}
