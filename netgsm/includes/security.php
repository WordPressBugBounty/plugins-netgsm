<?php

if (!defined('ABSPATH')) exit;

/**
 * Guvenlik yardimcilari (ic guvenlik raporu, 2026-11).
 *
 * Fonksiyonlar dosya kokunde tanimli (login-otp.php ile ayni sebep):
 * hem panel AJAX'inda hem on yuz isteklerinde kullaniliyor, netgsm_options()
 * sadece admin_init'te calisiyor.
 *
 * Limitler kodda varsayilanla gelir, WordPress filtreleriyle degistirilebilir:
 *   netgsm_otp_ip_hourly_limit          (5)   ayni IP'den saatte en fazla OTP
 *   netgsm_otp_site_daily_limit         (300) site genelinde gunde en fazla OTP
 *   netgsm_stock_form_ip_hourly_limit   (10)  ayni IP'den saatte en fazla stok bildirimi kaydi
 *   netgsm_stock_notify_max_per_product (500) stok gelince urun basina tek seferde en fazla SMS
 *   netgsm_otp_send_allowed             (true) baska bir captcha'nin kendi kontrolunu baglamasi icin
 *   netgsm_otp_client_ip                (REMOTE_ADDR; Cloudflare'de CF-Connecting-IP) diger proxy'ler icin
 */

/* ---------------------------------------------------------------------------
 * Yetki
 * ------------------------------------------------------------------------- */

/**
 * Eklenti panelindeki erisim kuraliyla ayni: yonetici ya da panelde
 * (Giris > Yetkilendirme) izin verilmis bir rol. Panel AJAX islemleri de
 * bu kurala uyar (Bulgu 3, 12).
 */
function netgsm_current_user_can_manage()
{
    if (!is_user_logged_in()) {
        return false;
    }
    if (is_multisite() && is_super_admin()) {
        return true;
    }

    $roles = (array) wp_get_current_user()->roles;
    if (in_array('administrator', $roles, true)) {
        return true;
    }

    if (get_option('netgsm_auth_roles_control') == 1) {
        $allowed = array_filter(array_map('trim', explode(',', (string) get_option('netgsm_auth_roles'))));
        if (array_intersect($roles, $allowed)) {
            return true;
        }
    }

    return false;
}

/* ---------------------------------------------------------------------------
 * Hiz sinirlari (Bulgu 1, 5)
 * ------------------------------------------------------------------------- */

/**
 * Ziyaretcinin IP'si. Site Cloudflare arkasindaysa REMOTE_ADDR Cloudflare'in
 * IP'sidir; bu durumda gercek IP CF-Connecting-IP basligindadir. Baslik sadece
 * istek gercekten Cloudflare'den geldiginde kullanilir, yoksa disaridan sahte
 * baslik gonderilerek sinir asilabilirdi. Diger proxy'ler icin:
 * netgsm_otp_client_ip filtresi.
 */
function netgsm_client_ip()
{
    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';

    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) && netgsm_is_cloudflare_ip($ip)) {
        $cf_ip = trim((string) $_SERVER['HTTP_CF_CONNECTING_IP']);
        if (filter_var($cf_ip, FILTER_VALIDATE_IP)) {
            $ip = $cf_ip;
        }
    }

    return (string) apply_filters('netgsm_otp_client_ip', $ip);
}

/** https://www.cloudflare.com/ips/ (2026-11 itibariyla). */
function netgsm_cloudflare_ranges()
{
    return array(
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    );
}

function netgsm_is_cloudflare_ip($ip)
{
    foreach (netgsm_cloudflare_ranges() as $cidr) {
        if (netgsm_ip_in_cidr($ip, $cidr)) {
            return true;
        }
    }
    return false;
}

/** IPv4 ve IPv6 icin "IP bu aralikta mi". */
function netgsm_ip_in_cidr($ip, $cidr)
{
    list($subnet, $bits) = explode('/', $cidr);
    $ip_bin  = @inet_pton((string) $ip);
    $net_bin = @inet_pton($subnet);
    if ($ip_bin === false || $net_bin === false || strlen($ip_bin) !== strlen($net_bin)) {
        return false;
    }

    $bits  = (int) $bits;
    $bytes = intdiv($bits, 8);
    if (substr($ip_bin, 0, $bytes) !== substr($net_bin, 0, $bytes)) {
        return false;
    }
    $rest = $bits % 8;
    if ($rest === 0) {
        return true;
    }
    $mask = chr((0xFF << (8 - $rest)) & 0xFF);
    return ($ip_bin[$bytes] & $mask) === ($net_bin[$bytes] & $mask);
}

/** IP acik halde saklanmaz; site anahtariyla hash'lenir. */
function netgsm_rate_key($bucket)
{
    return 'netgsm_rl_' . $bucket . '_' . md5(netgsm_client_ip() . wp_salt('nonce'));
}

function netgsm_rate_limited($bucket, $limit)
{
    return $limit > 0 && (int) get_transient(netgsm_rate_key($bucket)) >= $limit;
}

function netgsm_rate_hit($bucket, $ttl)
{
    $key = netgsm_rate_key($bucket);
    set_transient($key, (int) get_transient($key) + 1, $ttl);
}

function netgsm_otp_daily_key()
{
    return 'netgsm_otp_day_' . current_time('Ymd');
}

/**
 * OTP gondermeden once cagrilir. Bos donerse gonderime izin var,
 * dolu donerse kullaniciya gosterilecek mesajdir.
 */
function netgsm_otp_rate_limit_error()
{
    $daily = (int) apply_filters('netgsm_otp_site_daily_limit', 300);
    if ($daily > 0 && (int) get_transient(netgsm_otp_daily_key()) >= $daily) {
        netgsm_notify_admin_once(
            'otp_daily_limit',
            'Netgsm: Günlük doğrulama SMS sınırına ulaşıldı',
            "Sitenizde bugün $daily doğrulama kodu (OTP SMS) gönderildi ve günlük sınıra ulaşıldı. "
            . "Gönderim yarına kadar durduruldu.\n\n"
            . "Bu beklenmedik bir yoğunluksa sitenize yönelik bir SMS saldırısı olabilir. "
            . "Netgsm > Üyelik Doğrulama ekranından Cloudflare Turnstile korumasını açmanızı öneririz.\n\n"
            . "Sınırı değiştirmek için geliştiriciniz netgsm_otp_site_daily_limit filtresini kullanabilir.",
            DAY_IN_SECONDS
        );
        return 'Doğrulama kodu şu anda gönderilemiyor. Lütfen daha sonra tekrar deneyin.';
    }

    if (netgsm_rate_limited('otp', (int) apply_filters('netgsm_otp_ip_hourly_limit', 5))) {
        return 'Çok fazla doğrulama kodu istendi. Lütfen bir süre sonra tekrar deneyin.';
    }

    return '';
}

/** Basarili OTP gonderiminden sonra sayaclari arttirir. */
function netgsm_otp_rate_limit_record()
{
    netgsm_rate_hit('otp', HOUR_IN_SECONDS);
    $key = netgsm_otp_daily_key();
    set_transient($key, (int) get_transient($key) + 1, DAY_IN_SECONDS);
}

/* ---------------------------------------------------------------------------
 * Yoneticiye bildirim
 * ------------------------------------------------------------------------- */

/** Ayni konuda $ttl suresince en fazla bir e-posta gonderir. */
function netgsm_notify_admin_once($id, $subject, $message, $ttl)
{
    $key = 'netgsm_notified_' . $id;
    if (get_transient($key)) {
        return;
    }
    set_transient($key, 1, $ttl);

    $to = get_option('admin_email');
    if ($to) {
        wp_mail($to, $subject, $message);
    }
}

/* ---------------------------------------------------------------------------
 * Girdi / cikti
 * ------------------------------------------------------------------------- */

/**
 * Formdan gelen metin alani: temizlenir, uzunlugu sinirlanir. SMS metnine
 * giren ad/soyad/e-posta icin (Bulgu 10). sanitize_text_field satir
 * sonlarini ve sekmeleri zaten kaldiriyor.
 */
function netgsm_post_text($key, $max)
{
    $value = isset($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
    return function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max);
}

/**
 * Tek bir Turkiye cep numarasi: 5XXXXXXXXX (10 hane). Gecersizse ya da
 * birden fazla numara iceriyorsa bos doner (Bulgu 9).
 * Kabul: 5321234567, 05321234567, 905321234567, +90 532 123 45 67
 */
function netgsm_single_gsm($raw)
{
    $raw = trim((string) $raw);
    if ($raw === '' || preg_match('/[,;\/|]/', $raw)) {
        return '';
    }
    $digits = preg_replace('/\D+/', '', $raw);
    $digits = preg_replace('/^(0090|90|0)(?=5\d{9}$)/', '', $digits);
    return preg_match('/^5\d{9}$/', $digits) ? $digits : '';
}

/** CDATA icine konacak metin: "]]>" bolumu kapatmasin (Bulgu 14b). */
function netgsm_cdata($text)
{
    return str_replace(']]>', ']]]]><![CDATA[>', (string) $text);
}

/* ---------------------------------------------------------------------------
 * Kayitli numara (Bulgu 7)
 * ------------------------------------------------------------------------- */

/** Onceki kontrolle ayni sorgu: billing_phone'da numara geciyor mu. */
function netgsm_phone_is_registered($phone)
{
    $needle = trim((string) $phone, '0');
    if ($needle === '') {
        return false;
    }
    $query = new WP_User_Query(array(
        'number'      => 1,
        'fields'      => 'ID',
        'count_total' => false,
        'meta_query'  => array(
            array(
                'key'     => 'billing_phone',
                'value'   => $needle,
                'compare' => 'LIKE',
            ),
        ),
    ));
    return !empty($query->get_results());
}

/* ---------------------------------------------------------------------------
 * Ayar temizleyicileri
 * ------------------------------------------------------------------------- */

/**
 * Netgsm sifresi panelde artik sayfaya basilmiyor, alan bos gelir (Bulgu 13).
 * Bos sifre "degistirme" demektir; kullanici adi da bos ise "Cikis" demektir.
 */
function netgsm_resolve_password($user, $pass)
{
    if (trim((string) $user) === '') {
        return '';
    }
    if ((string) $pass === '') {
        return (string) get_option('netgsm_pass');
    }
    return (string) $pass;
}

/** register_setting temizleyicisi: ayar formu bos sifreyle kaydedilirse eskisi korunur. */
function netgsm_sanitize_pass($value)
{
    $user = isset($_POST['netgsm_user']) ? sanitize_text_field(wp_unslash($_POST['netgsm_user'])) : (string) get_option('netgsm_user');
    return netgsm_resolve_password($user, (string) $value);
}

function netgsm_sanitize_login_otp_fail_mode($value)
{
    return $value === 'block' ? 'block' : 'allow';
}
