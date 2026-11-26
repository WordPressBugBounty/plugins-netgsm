<?php

if (!defined('ABSPATH')) exit;

/**
 * Kayit ve kapida odeme OTP kodlarinin dogrulanmasi.
 *
 * Kodlar netgsm_sendtf2SMS() tarafindan post 1'in meta alanlarina yazilir:
 *   {telefon}_2fa       kod
 *   {telefon}_2fa_time  gonderim zamani (Europe/Istanbul, 'Y-m-d H:i:s')
 *   {telefon}_2fa_ref   referans no
 *
 * Kayit formu, klasik odeme ve blok odeme ayni kurallarla dogrulanir:
 * bos kod ve hic istenmemis kod reddedilir, sure kontrol edilir, yanlis
 * denemeler sayilir ve NETGSM_OTP_MAX_ATTEMPTS'e ulasinca kod iptal edilir,
 * basarili kullanimdan sonra kod silinir (tek kullanim).
 *
 * Fonksiyonlar dosya kokunde tanimli (login-otp.php ile ayni sebep): odeme
 * kontrolleri on yuz isteklerinde calisiyor, netgsm_options() orada yok.
 */

const NETGSM_OTP_MAX_ATTEMPTS = 5;
const NETGSM_OTP_DEFAULT_TTL  = 180;

/**
 * Kodun gecerlilik suresi (sn): paneldeki "Kod gecerlilik suresi" ayari.
 */
function netgsm_otp_ttl($ttl_option)
{
    $ttl = get_option($ttl_option);
    return (is_numeric($ttl) && (int) $ttl > 0) ? (int) $ttl : NETGSM_OTP_DEFAULT_TTL;
}

function netgsm_otp_attempts_key($phone)
{
    return 'netgsm_otp_try_' . md5((string) $phone);
}

/**
 * Yeni kod gonderildiginde yanlis deneme sayacini sifirlar.
 */
function netgsm_otp_reset_attempts($phone)
{
    delete_transient(netgsm_otp_attempts_key($phone));
}

/**
 * Kodu ve deneme sayacini siler (tek kullanim ya da iptal).
 */
function netgsm_otp_invalidate($phone)
{
    $phone = (string) $phone;
    delete_post_meta(1, $phone . '_2fa');
    delete_post_meta(1, $phone . '_2fa_time');
    delete_post_meta(1, $phone . '_2fa_ref');
    netgsm_otp_reset_attempts($phone);
}

/**
 * Girilen kodu dogrular.
 *
 * @param string $phone      Kodun gonderildigi numara (meta anahtari)
 * @param string $code       Kullanicinin girdigi kod
 * @param string $ttl_option Gecerlilik suresinin okunacagi ayar
 * @return string 'ok' | 'empty' | 'none' | 'expired' | 'wrong' | 'locked'
 */
function netgsm_otp_check($phone, $code, $ttl_option)
{
    $phone = trim((string) $phone);
    $code  = trim((string) $code);

    if ($code === '') {
        return 'empty';
    }

    $expected = ($phone === '') ? '' : (string) get_post_meta(1, $phone . '_2fa', true);
    if ($expected === '') {
        return 'none';
    }

    $sent_at = (string) get_post_meta(1, $phone . '_2fa_time', true);
    $sent_ts = 0;
    if ($sent_at !== '') {
        try {
            $sent_ts = (new DateTime($sent_at, new DateTimeZone('Europe/Istanbul')))->getTimestamp();
        } catch (Exception $e) {
            $sent_ts = 0;
        }
    }
    if (time() - $sent_ts > netgsm_otp_ttl($ttl_option)) {
        return 'expired';
    }

    $key      = netgsm_otp_attempts_key($phone);
    $attempts = (int) get_transient($key);
    if ($attempts >= NETGSM_OTP_MAX_ATTEMPTS) {
        return 'locked';
    }

    if (!hash_equals($expected, $code)) {
        $attempts++;
        if ($attempts >= NETGSM_OTP_MAX_ATTEMPTS) {
            // Kod iptal: tahmine devam etmek anlamsizlasir, yeni kod istenmeli.
            netgsm_otp_invalidate($phone);
            return 'locked';
        }
        set_transient($key, $attempts, netgsm_otp_ttl($ttl_option));
        return 'wrong';
    }

    return 'ok';
}

/**
 * Dogrulama sonucuna gore kullaniciya gosterilecek mesaj.
 */
function netgsm_otp_error_message($result)
{
    switch ($result) {
        case 'empty':
        case 'none':
            return 'Lütfen telefonunuza gönderilen doğrulama kodunu girin. Kod almadıysanız önce kod gönderin.';
        case 'expired':
            return 'Doğrulama kodunun süresi doldu. Lütfen yeni bir kod alın.';
        case 'locked':
            return 'Çok fazla hatalı deneme yapıldı. Lütfen yeni bir doğrulama kodu alın.';
        default:
            return 'Doğrulama kodunu yanlış girdiniz!';
    }
}

/*
 * Kapida odeme: kod dogrulandiktan sonra hemen silinmez; siparis gercekten
 * olusunca silinir. Boylece odeme sayfasinda baska bir alan hatasi yuzunden
 * siparis olusmazsa musteri ayni kodla tekrar deneyebilir.
 */
function netgsm_otp_mark_used($phone)
{
    $GLOBALS['netgsm_otp_used'][] = (string) $phone;
}

function netgsm_otp_consume_used()
{
    $phones = isset($GLOBALS['netgsm_otp_used']) ? (array) $GLOBALS['netgsm_otp_used'] : array();
    foreach ($phones as $phone) {
        netgsm_otp_invalidate($phone);
    }
    $GLOBALS['netgsm_otp_used'] = array();
}

add_action('woocommerce_checkout_order_processed', 'netgsm_otp_consume_used');
add_action('woocommerce_store_api_checkout_order_processed', 'netgsm_otp_consume_used');
