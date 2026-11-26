<?php
/*
Plugin Name: Netgsm
Plugin URI: https://wordpress.org/plugins/netgsm/
Description: Netgsm hesabınız ile Woocommerce müşterileriniz yeni sipariş verdiğinde, yeni kayıt olan müşterileriniz olduğunda ve toplu smslerde kişiye özel ve yöneticilere sms gönderebileceğiniz bir eklentidir. Bunun yanısıra kişiye özel toplu ve özel sms gönderebilir, Gelen kutunuzdaki smsleri anında cevaplaya bilirsiniz. Yeni kayıt olan müşterileriniz netgsm rehberine ekleyebilir, siparişlerin durumları değiştiğinde kargo takip kodu gibi bilgileri müşterilerinize otomatik olarak gönderebilirsiniz. Ayrıca Contact Form 7 formlarınızda sms gönderimi sağlayabilirsiniz.
Author: Netgsm
Author URI: www.netgsm.com.tr
Version: 2.10.5


*/

/**
 * Copyright (c) 2018 NETGSM Tüm hakları saklıdır.
 *
 * Released under the GPL license
 * http://www.opensource.org/licenses/gpl-license.php
 *
 * This is an add-on for WordPress
 * http://wordpress.org/
 *
 * **********************************************************************
 *
 *
 * NETGSM - Yeni Nesil Telekom Operatörü - www.netgsm.com.tr
 * NETGSM - Toplu SMS - Başlıklı SMS - Sabit Telefon - Sanal Santral - 0850li Numara
 * **********************************************************************
 */



if (!defined('ABSPATH')) exit;

define('PLUGIN_CLASS_PATH', dirname(__FILE__) . '/includes');
require_once PLUGIN_CLASS_PATH . '/netgsmsms.php';
require_once PLUGIN_CLASS_PATH . '/replacefunction.php';
require_once PLUGIN_CLASS_PATH . '/login-otp.php';
require_once PLUGIN_CLASS_PATH . '/turnstile.php';
require_once PLUGIN_CLASS_PATH . '/otp-verify.php';
require_once PLUGIN_CLASS_PATH . '/security.php';

/*
 * Elementor Pro Form entegrasyonu — sadece Elementor Pro sitede aktifken
 * yüklenir. elementor_pro/init hook'u yalnızca Elementor Pro etkinken
 * ateşlendiği için, elementor-forms.php içindeki
 * "extends \ElementorPro\Modules\Forms\Classes\Action_Base" satırının
 * PHP tarafından ayrıştırılması da o an garanti güvenli olur — Elementor
 * Pro olmayan sitelerde bu dosya hiç çağrılmaz, fatal hataya yol açmaz.
 */
// Elementor Pro form action kaydi.
//
// DIKKAT: Bu hook eklenti dosyasi yuklenirken (en erken anda) kaydedilmeli.
// Elementor Pro, 'elementor_pro/forms/actions/register' action'ini Forms
// modulunun constructor'inda (modules/forms/module.php -> new
// Form_Actions_Registrar) tetikliyor; bu da 'elementor_pro/init' action'indan
// ONCE gerceklesiyor (bkz. Pro plugin.php -> on_elementor_init). Dolayisiyla
// hook'u 'elementor_pro/init' icinden kaydedersek cok gec kalir ve action
// listede hic gorunmez. Sinif dosyasi callback icinde require ediliyor; o an
// Pro yuklu oldugu icin Action_Base sinifi kesinlikle mevcut olur.
add_action('elementor_pro/forms/actions/register', 'netgsm_elementor_forms_register');
function netgsm_elementor_forms_register($form_actions_registrar)
{
    require_once PLUGIN_CLASS_PATH . '/elementor-forms.php';

    $form_actions_registrar->register(new Netgsm_Elementor_Form_Action());
}

@ini_set('log_errors', 'On');
@ini_set('display_errors', 'Off');
@ini_set('error_log', 'phperrors.log'); // path to server-writable log file

add_action("admin_menu", "netgsm_addMenuu");
function netgsm_addMenuu()
{
    add_menu_page("NETGSM - Yeni Nesil Telekom Operatörü - www.netgsm.com.tr", "Netgsm", 'edit_pages', "netgsm-wp-plugin", "netgsm_index", plugins_url('lib/image/netgsm.png', __FILE__));
}



function plugin_name_get_version()
{
    $plugin_data = get_plugin_data(__FILE__);
    $plugin_version = $plugin_data['Version'];
    return $plugin_version;
}

function netgsm_index()
{

    require_once('pages/index.php');
}

add_action('admin_enqueue_scripts', 'netgsm_loadcustomadminstyle');
function netgsm_loadcustomadminstyle($hook)
{
    if ($hook != 'toplevel_page_netgsm-wp-plugin') {
        return;
    }

    $plugin_url = plugin_dir_url(__FILE__);
    $plugin_dir = plugin_dir_path(__FILE__);
    wp_enqueue_style('bootstrap',      $plugin_url . 'lib/css/bootstrap.css');
    wp_enqueue_style('font-awesome',   $plugin_url . '/lib/fonts/css/font-awesome.min.css');
    wp_enqueue_style('style',         $plugin_url . 'lib/css/style.css');
    wp_enqueue_style('sweetalert2',    $plugin_url . 'lib/js/sweetalert2/dist/sweetalert2.css');
    wp_enqueue_style('dataTables',    $plugin_url . 'lib/css/bootstrap-table.min.css');

    // Vuexy redesign — self-hosted, no external CDN calls (matches existing font/icon approach).
    wp_enqueue_style('tabler-icons', $plugin_url . 'lib/fonts/tabler/tabler-icons.min.css', array(), '3.14.0');
    wp_enqueue_style('netgsm-vuexy', $plugin_url . 'lib/css/vuexy/styles.css', array(), filemtime($plugin_dir . 'lib/css/vuexy/styles.css'));
    wp_enqueue_style('netgsm-vuexy-shell', $plugin_url . 'lib/css/vuexy/admin-shell.css', array('netgsm-vuexy'), filemtime($plugin_dir . 'lib/css/vuexy/admin-shell.css'));
}

add_action('admin_enqueue_scripts', 'netgsm_script');
function netgsm_script()
{
    //bootstrap-js YAPMALIYIZ
    wp_register_script('bootstrapminjs', plugins_url('bootstrap.min.js', dirname(__FILE__) . '/lib/js/1/'));
    wp_enqueue_script('bootstrapminjs');

    wp_register_script('sweet2', plugins_url('sweetalert2.all.js', dirname(__FILE__) . '/lib/js/sweetalert2/dist/1/'));
    wp_enqueue_script('sweet2');

    wp_register_script('table', plugins_url('bootstrap-table.min.js', dirname(__FILE__) . '/lib/js/1/'));
    wp_enqueue_script('table');
}
function my_settings_sanitize($input)
{
    $replace = new ReplaceFunction();
    $input = $replace->netgsm_spaceTrim($input);
    return $input;
}

add_action('admin_init', 'netgsm_options');
function netgsm_options()
{
    register_setting('netgsmoptions', 'netgsm_user', 'my_settings_sanitize');
    register_setting('netgsmoptions', 'netgsm_pass', 'netgsm_sanitize_pass');
    register_setting('netgsmoptions', 'netgsm_input_smstitle');

    register_setting('netgsmoptions', 'netgsm_newuser_to_admin_control');
    register_setting('netgsmoptions', 'netgsm_newuser_to_admin_no');
    register_setting('netgsmoptions', 'netgsm_newuser_to_admin_text');
    register_setting('netgsmoptions', 'netgsm_newuser_to_customer_control');
    register_setting('netgsmoptions', 'netgsm_newuser_to_customer_text');

    register_setting('netgsmoptions', 'netgsm_neworder_to_admin_control');
    register_setting('netgsmoptions', 'netgsm_neworder_to_admin_no');
    register_setting('netgsmoptions', 'netgsm_neworder_to_admin_text');
    register_setting('netgsmoptions', 'netgsm_neworder_to_customer_control');
    register_setting('netgsmoptions', 'netgsm_neworder_to_customer_text');

    register_setting('netgsmoptions', 'netgsm_newnote1_to_customer_control');
    register_setting('netgsmoptions', 'netgsm_newnote1_to_customer_text');

    register_setting('netgsmoptions', 'netgsm_newnote2_to_customer_control');
    register_setting('netgsmoptions', 'netgsm_newnote2_to_customer_text');

    register_setting('netgsmoptions', 'netgsm_order_refund_to_admin_control');
    register_setting('netgsmoptions', 'netgsm_order_refund_to_admin_no');
    register_setting('netgsmoptions', 'netgsm_order_refund_to_admin_text');

    register_setting('netgsmoptions', 'netgsm_abandoned_card_sms_admin_control');
    register_setting('netgsmoptions', 'netgsm_abandoned_cart_periyod');
    register_setting('netgsmoptions', 'netgsm_abandoned_cart_smslimit');
    register_setting('netgsmoptions', 'netgsm_abandoned_cart_to_admin_text');
    register_setting('netgsmoptions', 'netgsm_abandoned_cart_to_admin_json');


    register_setting('netgsmoptions', 'netgsm_product_waitlist1_control');
    register_setting('netgsmoptions', 'netgsm_product_waitlist1_text');



    register_setting('netgsmoptions', 'netgsm_orderstatus_change_customer_control');

    register_setting('netgsmoptions', 'netgsm_status');
    register_setting('netgsmoptions', 'netgsm_trChar');
    register_setting('netgsmoptions', 'netgsm_iys_control');

    register_setting('netgsmoptions', 'netgsm_order_status_query_control');
    register_setting('netgsmoptions', 'netgsm_order_status_query_prefix');
    register_setting('netgsmoptions', 'netgsm_order_status_query_text');
    register_setting('netgsmoptions', 'netgsm_order_status_query_error_text');
    register_setting('netgsmoptions', 'netgsm_order_status_query_token');
    register_setting('netgsmoptions', 'netgsm_order_status_query_link');

    //JSON settings
    register_setting('netgsmoptions', 'netgsm_newuser_to_admin_json');
    register_setting('netgsmoptions', 'netgsm_newuser_to_customer_json');
    register_setting('netgsmoptions', 'netgsm_newnote1_to_customer_json');
    register_setting('netgsmoptions', 'netgsm_newnote2_to_customer_json');
    register_setting('netgsmoptions', 'netgsm_neworder_to_admin_json');
    register_setting('netgsmoptions', 'netgsm_neworder_to_customer_json');
    register_setting('netgsmoptions', 'netgsm_order_refund_to_admin_json');
    register_setting('netgsmoptions', 'netgsm_product_waitlist1_json');

    //OTP SMS
    register_setting('netgsmoptions', 'netgsm_tf2_auth_register_control');
    register_setting('netgsmoptions', 'netgsm_tf2_auth_register_text');
    register_setting('netgsmoptions', 'netgsm_tf2_auth_register_diff');

    register_setting('netgsmoptions', 'netgsm_tf2_cash_on_delivery_control');
    register_setting('netgsmoptions', 'netgsm_tf2_cash_on_delivery_text');
    register_setting('netgsmoptions', 'netgsm_tf2_cash_on_delivery_diff');

    //Cloudflare Turnstile (istege bagli bot korumasi) — bkz includes/turnstile.php
    register_setting('netgsmoptions', 'netgsm_turnstile_control', 'netgsm_turnstile_sanitize_control');
    register_setting('netgsmoptions', 'netgsm_turnstile_site_key', 'netgsm_turnstile_sanitize_site_key');
    register_setting('netgsmoptions', 'netgsm_turnstile_secret_key', 'netgsm_turnstile_sanitize_secret');

    //otp duplicate control
    register_setting('netgsmoptions', 'netgsm_tf2_auth_register_phone_control');
    register_setting('netgsmoptions', 'netgsm_tf2_auth_register_phone_warning_text');

    //otp ad/soyad zorunlulugu (1 = ad/soyad isteme, sadece numara ile devam et)
    register_setting('netgsmoptions', 'netgsm_tf2_name_optional');

    //üye girişinde (login) OTP SMS ile 2FA — sadece customer rolü, bkz includes/login-otp.php
    register_setting('netgsmoptions', 'netgsm_login_otp_control');
    register_setting('netgsmoptions', 'netgsm_login_otp_text');
    register_setting('netgsmoptions', 'netgsm_login_otp_diff');
    register_setting('netgsmoptions', 'netgsm_login_otp_fail_mode', 'netgsm_sanitize_login_otp_fail_mode');

    //contacts meta
    register_setting('netgsmoptions', 'netgsm_contact_meta_key');

    //roles
    register_setting('netgsmoptions', 'netgsm_auth_roles');
    register_setting('netgsmoptions', 'netgsm_auth_users');
    register_setting('netgsmoptions', 'netgsm_auth_roles_control');
    register_setting('netgsmoptions', 'netgsm_auth_users_control');

    register_setting('netgsmoptions', 'netgsm_phonenumber_zero1');
    register_setting('netgsmoptions', 'netgsm_licence_key_to_meta');

    //ÇIKIŞ
    register_setting('netgsmoptionslogout', 'netgsm_user');
    register_setting('netgsmoptionslogout', 'netgsm_pass');

    //İYS
    register_setting('netgsmoptions', 'netgsm_iys_check_text');
    register_setting('netgsmoptions', 'netgsm_iys_check_control');

    register_setting('netgsmoptions', 'netgsm_iys_checkout_control');
    register_setting('netgsmoptions', 'netgsm_iys_checkout_text');

    register_setting('netgsmoptions', 'netgsm_brandcode_control');
    register_setting('netgsmoptions', 'netgsm_brandcode_text');
    register_setting('netgsmoptions', 'netgsm_recipient_type');

    register_setting('netgsmoptions', 'netgsm_message');
    register_setting('netgsmoptions', 'netgsm_call');
    register_setting('netgsmoptions', 'netgsm_email');

    register_setting('netgsmoptions', 'netgsm_iys_meta_key');


    //ASİSTAN

    register_setting('netgsmoptions', 'netgsm_asistan');

    register_setting('netgsmoptions', 'netgsm_asistan_message');
    register_setting('netgsmoptions', 'netgsm_asistan_messagenumber');

    register_setting('netgsmoptions', 'netgsm_asistan_call');
    register_setting('netgsmoptions', 'netgsm_asistan_callnumber');

    register_setting('netgsmoptions', 'netgsm_asistan_email');
    register_setting('netgsmoptions', 'netgsm_asistan_emailaddress');

    register_setting('netgsmoptions', 'netgsm_asistan_whatsapp');
    register_setting('netgsmoptions', 'netgsm_asistan_whatsappnumber');


    register_setting('netgsmoptions', 'netgsm_asistan_netasistan');
    register_setting('netgsmoptions', 'netgsm_netasistan_appkey');
    register_setting('netgsmoptions', 'netgsm_netasistan_userkey');
    register_setting('netgsmoptions', 'netgsm_netasistan_etiket');


    register_setting('netgsmoptions', 'netgsm_netasistan_token');
    register_setting('netgsmoptions', 'netgsm_netasistan_tokendate');



    if (function_exists('wc_get_order_statuses')) {
        $order_statuses = wc_get_order_statuses();
        $arraykeys = array_keys($order_statuses);
        foreach ($arraykeys as $arraykey) {
            register_setting('netgsmoptions', 'netgsm_order_status_text_' . $arraykey);
            register_setting('netgsmoptions', 'netgsm_order_status_text_' . $arraykey . '_json');
        }
    }

    register_setting('netgsmoptions', 'netgsm_cf7_success_customer_control');
    register_setting('netgsmoptions', 'netgsm_cf7_success_admin_control');
    register_setting('netgsmoptions', 'netgsm_cf7_contact_control');

    register_setting('netgsmoptions', 'netgsm_cf7_to_admin_no');
    $cf7_list = apply_filters('netgsm_contact_form_7_list', '');
    foreach ($cf7_list as $item) {
        register_setting('netgsmoptions', 'netgsm_cf7_list_text_success_customer_' . $item->ID);
        register_setting('netgsmoptions', 'netgsm_cf7_list_text_success_admin_' . $item->ID);
        register_setting('netgsmoptions', 'netgsm_cf7_list_contact_' . $item->ID);
        register_setting('netgsmoptions', 'netgsm_cf7_list_contact_firstname_' . $item->ID);
        register_setting('netgsmoptions', 'netgsm_cf7_list_contact_lastname_' . $item->ID);
        register_setting('netgsmoptions', 'netgsm_cf7_list_contact_other_' . $item->ID);
        register_setting('netgsmoptions', 'netgsm_cf7_list_text_error_' . $item->ID);
    }
}


// Giriş ekranı "Hesabımı Doğrula" — sayfa yenilemeden hesap doğrulama (2026-09 redesign).
// Girilen kullanıcı adı/şifreyi kaydeder ve netgsm_GirisSorgula ile aynı canlı sorguyu
// yapıp JSON döner; istemci tarafı topbar/bağlantı şeridini bunun üzerinden günceller.
add_action('wp_ajax_netgsm_verify_account', 'netgsm_ajax_verify_account');
function netgsm_ajax_verify_account()
{
    if (!netgsm_current_user_can_manage() || !check_ajax_referer('netgsm_verify_account', '_wpnonce', false)) {
        wp_send_json_error(['mesaj' => 'Yetkiniz yok.'], 403);
    }

    $user = isset($_POST['netgsm_user']) ? sanitize_text_field(wp_unslash($_POST['netgsm_user'])) : '';
    $pass = isset($_POST['netgsm_pass']) ? sanitize_text_field(wp_unslash($_POST['netgsm_pass'])) : '';
    $user = trim($user);
    $pass = netgsm_resolve_password($user, trim($pass));

    update_option('netgsm_user', $user);
    update_option('netgsm_pass', $pass);

    $netgsm_verify = new Netgsmsms($user, $pass, get_option('netgsm_input_smstitle'));
    $cevap = json_decode($netgsm_verify->netgsm_GirisSorgula($user, $pass));

    wp_send_json_success($cevap);
}

// Giriş ekranı "SMS Ayarlarını Kaydet" — sayfa yenilemeden kaydetme (2026-09 redesign).
add_action('wp_ajax_netgsm_save_sms_settings', 'netgsm_ajax_save_sms_settings');
function netgsm_ajax_save_sms_settings()
{
    if (!netgsm_current_user_can_manage() || !check_ajax_referer('netgsm_save_sms_settings', '_wpnonce', false)) {
        wp_send_json_error(['mesaj' => 'Yetkiniz yok.'], 403);
    }

    $fields = ['netgsm_input_smstitle', 'netgsm_trChar', 'netgsm_iys_control', 'netgsm_status'];
    foreach ($fields as $field) {
        $value = isset($_POST[$field]) ? sanitize_text_field(wp_unslash($_POST[$field])) : '';
        update_option($field, $value);
    }

    wp_send_json_success(['mesaj' => 'SMS ayarları kaydedildi.']);
}

// Toplu SMS ekranı "Telefon Meta Anahtarı" — sayfa yenilemeden kaydetme (2026-09 redesign).
add_action('wp_ajax_netgsm_save_contact_meta_key', 'netgsm_ajax_save_contact_meta_key');
function netgsm_ajax_save_contact_meta_key()
{
    if (!netgsm_current_user_can_manage() || !check_ajax_referer('netgsm_save_contact_meta_key', '_wpnonce', false)) {
        wp_send_json_error(['mesaj' => 'Yetkiniz yok.'], 403);
    }

    $value = isset($_POST['netgsm_contact_meta_key']) ? sanitize_text_field(wp_unslash($_POST['netgsm_contact_meta_key'])) : '';
    update_option('netgsm_contact_meta_key', trim($value));

    wp_send_json_success(['mesaj' => 'Telefon meta anahtarı kaydedildi.']);
}

function netgsm_getCustomSetting($key, $search)
{
    $settings  = esc_html(get_option($key));
    if ($settings != '') {
        $jsonData = stripslashes(html_entity_decode($settings));
        $object = json_decode($jsonData, true);
        if (isset($object[$search])) {
            return $object[$search];
        } else {
            return '';
        }
    }
    return $settings;
}

add_action('admin_footer', 'netgsm_ajaxRequest');

// Classic checkout (shortcode tabanlı)
add_action('woocommerce_review_order_before_submit', function () {
    $netgsm_status = get_option('netgsm_status');
    $iys_checkout_control = get_option('netgsm_iys_checkout_control');
    if ($netgsm_status != 1 || $iys_checkout_control != 1) {
        return;
    }
    $iys_text = esc_html(get_option('netgsm_iys_checkout_text'));
    $types = type_array();
    $requires_phone = (in_array('MESAJ', $types) || in_array('ARAMA', $types)) ? 'true' : 'false';
    $requires_email = in_array('EPOSTA', $types) ? 'true' : 'false';
    ?>
    <div id="netgsm-iys-checkout" style="margin-bottom: 15px;">
        <p class="form-row">
            <label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
                <input type="checkbox" name="netgsm_iys_checkout" id="netgsm_iys_checkout" value="1" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" />
                <span><?php echo $iys_text; ?></span>
            </label>
        </p>
    </div>
    <script>
    (function () {
        var requiresPhone = <?php echo $requires_phone; ?>;
        var requiresEmail = <?php echo $requires_email; ?>;

        function setFieldRequired(fieldId, checked) {
            var field = document.getElementById(fieldId);
            if (!field) return;
            field.required = checked;

            // Label içindeki .optional span ve .required abbr'yi güncelle
            var wrap = field.closest('.form-row') || field.parentElement;
            if (!wrap) return;
            var label = wrap.querySelector('label');
            if (!label) return;

            var optionalSpan = label.querySelector('.optional');
            var requiredAbbr = label.querySelector('abbr.required');

            if (checked) {
                if (optionalSpan) optionalSpan.style.display = 'none';
                if (!requiredAbbr) {
                    var abbr = document.createElement('abbr');
                    abbr.className = 'required';
                    abbr.title = 'required';
                    abbr.setAttribute('aria-required', 'true');
                    abbr.textContent = '\u00a0*';
                    abbr.setAttribute('data-netgsm-iys', '1');
                    label.appendChild(abbr);
                }
            } else {
                if (optionalSpan) optionalSpan.style.display = '';
                if (requiredAbbr && requiredAbbr.getAttribute('data-netgsm-iys')) {
                    requiredAbbr.remove();
                }
            }
        }

        function applyIysRequired(checked) {
            if (requiresPhone) setFieldRequired('billing_phone', checked);
            if (requiresEmail) setFieldRequired('billing_email', checked);
        }

        function bindCheckbox() {
            var cb = document.getElementById('netgsm_iys_checkout');
            if (!cb) return;
            cb.addEventListener('change', function () {
                applyIysRequired(this.checked);
            });
            applyIysRequired(cb.checked);
        }

        // İlk yükleme ve WooCommerce updated_checkout sonrası
        document.addEventListener('DOMContentLoaded', bindCheckbox);
        if (typeof jQuery !== 'undefined') {
            jQuery(document.body).on('updated_checkout', bindCheckbox);
        }
    })();
    </script>
    <?php
}, 5);

// Classic checkout - sipariş meta kayıt
add_action('woocommerce_checkout_update_order_meta', function ($order_id) {
    $netgsm_status = get_option('netgsm_status');
    $iys_checkout_control = get_option('netgsm_iys_checkout_control');
    if ($netgsm_status != 1 || $iys_checkout_control != 1) {
        return;
    }
    $iys_value = isset($_POST['netgsm_iys_checkout']) ? '1' : '0';
    update_post_meta($order_id, '_netgsm_iys_checkout', $iys_value);
    if ($iys_value === '1') {
        $order = wc_get_order($order_id);
        $customer_id = $order ? $order->get_customer_id() : 0;
        if ($customer_id > 0) {
            update_user_meta($customer_id, 'netgsm_kvkk_check', '1');
        }
        netgsm_iys_register_from_order($order);
    }
});

// Block checkout - alan kaydı
add_action('woocommerce_blocks_loaded', function () {
    if (!function_exists('woocommerce_register_additional_checkout_field')) {
        return;
    }
    $netgsm_status = get_option('netgsm_status');
    $iys_checkout_control = get_option('netgsm_iys_checkout_control');
    if ($netgsm_status != 1 || $iys_checkout_control != 1) {
        return;
    }
    $iys_text = get_option('netgsm_iys_checkout_text', '');
    woocommerce_register_additional_checkout_field([
        'id'       => 'netgsm/iys_consent',
        'label'    => $iys_text,
        'location' => 'order',
        'type'     => 'checkbox',
        'required' => false,
    ]);
});

// Block checkout - sipariş meta kayıt
add_action('woocommerce_store_api_checkout_update_order_from_request', function ($order, $request) {
    $netgsm_status = get_option('netgsm_status');
    $iys_checkout_control = get_option('netgsm_iys_checkout_control');
    if ($netgsm_status != 1 || $iys_checkout_control != 1) {
        return;
    }
    $additional_fields = $request->get_param('additional_fields') ?? [];
    $iys_value = !empty($additional_fields['netgsm/iys_consent']) ? '1' : '0';
    $order->update_meta_data('_netgsm_iys_checkout', $iys_value);
    if ($iys_value === '1') {
        $customer_id = $order->get_customer_id();
        if ($customer_id > 0) {
            update_user_meta($customer_id, 'netgsm_kvkk_check', '1');
        }
        netgsm_iys_register_from_order($order);
    }
}, 10, 2);

// Classic checkout - IYS alan doğrulama (tema bağımsız, sunucu taraflı)
add_action('woocommerce_checkout_process', function () {
    $netgsm_status = get_option('netgsm_status');
    $iys_checkout_control = get_option('netgsm_iys_checkout_control');
    if ($netgsm_status != 1 || $iys_checkout_control != 1) {
        return;
    }
    if (empty($_POST['netgsm_iys_checkout']) || $_POST['netgsm_iys_checkout'] != '1') {
        return;
    }
    $types = type_array();
    if ((in_array('MESAJ', $types) || in_array('ARAMA', $types)) && empty(trim($_POST['billing_phone'] ?? ''))) {
        wc_add_notice('IYS izni için telefon numarası zorunludur.', 'error');
    }
    if (in_array('EPOSTA', $types) && empty(trim($_POST['billing_email'] ?? ''))) {
        wc_add_notice('IYS izni için e-posta adresi zorunludur.', 'error');
    }
});

// Block checkout - IYS alan doğrulama (tema bağımsız, sunucu taraflı)
add_action('woocommerce_store_api_checkout_update_order_from_request', function ($order, $request) {
    $netgsm_status = get_option('netgsm_status');
    $iys_checkout_control = get_option('netgsm_iys_checkout_control');
    if ($netgsm_status != 1 || $iys_checkout_control != 1) {
        return;
    }
    $additional_fields = $request->get_param('additional_fields') ?? [];
    if (empty($additional_fields['netgsm/iys_consent'])) {
        return;
    }
    $billing = $request->get_param('billing_address') ?? [];
    $types = type_array();
    $errors = [];
    if ((in_array('MESAJ', $types) || in_array('ARAMA', $types)) && empty(trim($billing['phone'] ?? ''))) {
        $errors[] = 'IYS izni için telefon numarası zorunludur.';
    }
    if (in_array('EPOSTA', $types) && empty(trim($billing['email'] ?? ''))) {
        $errors[] = 'IYS izni için e-posta adresi zorunludur.';
    }
    if (!empty($errors)) {
        throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
            'netgsm_iys_validation',
            implode(' ', $errors),
            400
        );
    }
}, 5, 2);

// Ortak IYS kayıt fonksiyonu
function netgsm_iys_register_from_order($order) {
    if (!$order) return;
    if (get_option('netgsm_brandcode_control') != '1' || get_option('netgsm_brandcode_text') == '') {
        return;
    }
    $billing_phone = $order->get_billing_phone();
    $billing_email = $order->get_billing_email();
    if (empty($billing_phone) || empty(type_array())) {
        return;
    }
    $netgsm = new Netgsmsms(
        sanitize_text_field(get_option('netgsm_user')),
        sanitize_text_field(get_option('netgsm_pass'))
    );
    date_default_timezone_set('Europe/Istanbul');
    $brand_code = sanitize_text_field(get_option('netgsm_brandcode_text'));
    $recipient_type_option = sanitize_text_field(get_option('netgsm_recipient_type'));
    $recipient_type = ($recipient_type_option == '2') ? 'TACIR' : 'BIREYSEL';
    $netgsm->iysadd(iys_phonecontrol($billing_phone), $billing_email, date('Y-m-d H:i:s'), $brand_code, $recipient_type, type_array());
}
function netgsm_ajaxRequest()
{
    // SMS gonderim anahtarlari (nonce) sadece Netgsm eklenti sayfasinda ve yetkili kullaniciya basilir (guvenlik raporu Bulgu 3)
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || $screen->id !== 'toplevel_page_netgsm-wp-plugin' || !netgsm_current_user_can_manage()) {
        return;
    }
    ?>
    <script type="text/javascript">
        function privatesmsSend(number = "") {
            var phone = document.getElementById('private_phone').value;
            var message = document.getElementById('private_text').value;
            var content_type = document.getElementById('netgsm_content_type').value;
            var filter = content_type;

            if (phone == "" || message == "" || content_type == "") {
                swal('Mesaj göndermek için lütfen gerekli alanları doldurun.');
                return;
            }
            document.getElementById('sendSMS').disabled = true;
            var data = {
                'action': 'netgsm_sendsms',
                'phone': phone,
                'message': message,
                'filter': filter,
                '_wpnonce': "<?php echo esc_attr( wp_create_nonce( 'netgsm_sendsms' ) ); ?>"
            };

            jQuery.post(ajaxurl, data, function(response) {


                var obje = JSON.parse(response);
                if (obje.durum == 1) {
                    document.getElementById('private_phone').value = "";
                    document.getElementById('private_text').value = "";
                    swal({
                        title: "BAŞARILI!",
                        html: obje.mesaj + '<br><br><b>' + phone + '</b> numarasına ' + '"<b>' + sanitizeTextField(message) + '</b>" gönderildi.',
                        type: 'success'
                    });
                } else {
                    swal({
                        title: "HATA! Kod : " + obje.kod,
                        text: obje.mesaj,
                        type: 'error'
                    });
                }
                document.getElementById('sendSMS').disabled = false;
            });
        }
        
        function sanitizeTextField(str) {
            // 1. Backslash temizle
            str = str.replace(/\\/g, '');
            // 2. HTML tag'lerini sil
            str = str.replace(/<[^>]*>?/gm, '');
            // 3. Trim (baş ve sondaki boşluklar)
            str = str.trim();
            return str;
        }
        function netgsm_sendSMS_bulkTab(id = "",$phone=0) {
            var bulkBtn = document.getElementById('bulkSMSbtn');
            if (bulkBtn) bulkBtn.disabled = true;
            var users = [];
            var numberstext;
            if (id != "") {
                users = id;
                numberstext = "numarasına";
            } else {
                var table = jQuery('#table');
                var sonuc = table.bootstrapTable('getAllSelections');
                for (var i = 0; i < sonuc.length; i++) {
                    users += sonuc[i].userid + ",";
                }
                numberstext = "numaralarına";
            }
            if($phone!=0 && $phone != "" ){
                numberstext=$phone
            }
            var mark = '<mark class="bulkmark" onclick="varfill2(this.innerHTML);">';
            var variables = mark + '[uye_adi]</mark> &nbsp' + mark + '[uye_soyadi]</mark> &nbsp' + mark + '[uye_telefonu]</mark> &nbsp' + mark + '[uye_epostasi]</mark> &nbsp' + mark + '[kullanici_adi]</mark>&nbsp' + mark + '[tarih]</mark>&nbsp' + mark + '[saat]</mark>';
            if (users != "") {

                swal({
                    title: "Mesaj",
                    input: 'textarea',
                    inputPlaceholder: 'Mesaj İçeriğini buraya giriniz.',
                    html: '<select id="swal-input2" name="swal-input2" class="swal2-select" style="border-color: #d9d9d9 " >' +
                        '<option style="color: #2c3338" value=""> Mesaj içerik türü seçiniz</option>' +
                        '<option style="color: #2c3338" value="11"> Kampanya, tanıtım, kutlama vb. (İYS\'ye bireysel kayıtlı alıcılarınıza gönderilir.) </option>' +
                        '<option style="color: #2c3338" value="12"> Kampanya, tanıtım, kutlama vb. (İYS\'ye tacir kayıtlı alıcılarınıza gönderilir.) </option>' +
                        '<option style="color: #2c3338" value="0"> Bilgilendirme, kargo, şifre vb. (İYS\'den sorgulanmaz.)</option>' +
                        '</select>' +
                        '<i style="font-size: small; color: #555">*Tanımlı marka kodunuz bulunmuyorsa Bilgilendirme, kargo, şifre vb. (İYS\'den sorgulanmaz.) seçilmelidir.</i>',
                    confirmButtonText: 'Gönder',
                    cancelButtonText: 'İptal',
                    width: 650,
                    showCancelButton: true,
                    showLoaderOnConfirm: true,
                    footer: '<i class="fa fa-angle-double-right"></i> Kullanabileceğiniz Değişkenler : ' + variables,
                    preConfirm: function(text) {
                        return new Promise(function(resolve, reject) {
                            if (text) {
                                var message = text;
                                var content_type = document.getElementById('swal-input2').value;
                                var filter = content_type;
                                if (content_type == '') {
                                    resolve();
                                    swal({
                                        title: "Mesaj içerik türü seçilmedi.",
                                        text: "Lütfen sms göndermek için mesaj içerik türü seçiniz.",
                                        type: 'error',
                                    });
                                } else {
                                    var data = {
                                        'action': 'netgsm_sendSMS_bulkTab',
                                        'users': users,
                                        'message': message,
                                        'sendPhone' : numberstext,
                                        'filter': filter,
                                        '_wpnonce': "<?php echo esc_attr( wp_create_nonce( 'netgsm_sendSMS_bulkTab' ) ); ?>"
                                    };
                                    jQuery.post(ajaxurl, data, function(response) {
                                        var obje = JSON.parse(response);
                                        resolve();
                                        if (obje.durum == 1) {
                                            swal({
                                                title: "BAŞARILI!",
                                                html: obje.mesaj + '<br><br><b>' + obje.phones + '</b> ' + numberstext + ' "<b>' + sanitizeTextField(message) + '</b>" gönderildi.',
                                                type: 'success'
                                            });
                                        } else {
                                            swal({
                                                title: "HATA! Kod : " + obje.kod,
                                                text: obje.mesaj,
                                                type: 'error'
                                            });
                                        }
                                        if (bulkBtn) bulkBtn.disabled = false;
                                    });
                                }
                            } else {
                                resolve();
                                swal({
                                    title: "Mesaj içeriğini boş bıraktınız.",
                                    text: "Lütfen sms göndermek için birşeyler yazın.",
                                    type: 'error',
                                });
                                if (bulkBtn) bulkBtn.disabled = false;
                            }
                            document.getElementById('bulkSMSbtn').disabled = false;
                        })
                    }
                }).then(function() {
                    if (bulkBtn) bulkBtn.disabled = false;
                });
            } else {
                if (bulkBtn) bulkBtn.disabled = false;
                swal('Mesaj göndermek için müşteri seçmelisiniz.');
                return;
            }
        }

        function sendSMSglobal(phone) {
            if (!jQuery.isNumeric(phone)) {
                swal({
                    title: "Uyarı!",
                    text: 'Sadece telefon numaralarına SMS gönderilebilir.',
                    type: 'error'
                });
                return false;

            }
            if (phone != "") {
                swal({
                    title: "Mesaj",
                    input: 'textarea',
                    inputPlaceholder: 'Mesaj İçeriğini buraya giriniz.',
                    confirmButtonText: 'Gönder',
                    cancelButtonText: 'İptal',
                    width: 650,
                    showCancelButton: true,
                    showLoaderOnConfirm: true,
                    footer: 'Kayıtlı olmayan bir numaraya sms atıyorsunuz.',
                    preConfirm: function(text) {
                        return new Promise(function(resolve, reject) {
                            if (text) {
                                var message = text;
                                var data = {
                                    'action': 'netgsm_sendsms',
                                    'phone': phone,
                                    'message': message,
                                    '_wpnonce': "<?php echo esc_attr( wp_create_nonce( 'netgsm_sendsms' ) ); ?>"
                                };
                                jQuery.post(ajaxurl, data, function(response) {
                                    var obje = JSON.parse(response);
                                    resolve();
                                    if (obje.durum == 1) {
                                        swal({
                                            title: "BAŞARILI!",
                                            html: obje.mesaj + '<br><br><b>' + phone + '</b> numarasına ' + '"<b>' + sanitizeTextField(message) + '</b>" gönderildi.',
                                            type: 'success'
                                        });
                                    } else {
                                        swal({
                                            title: "HATA! Kod : " + obje.kod,
                                            text: obje.mesaj,
                                            type: 'error'
                                        });
                                    }
                                });
                            } else {
                                resolve();
                                swal({
                                    title: "Mesaj içeriğini boş bıraktınız.",
                                    text: "Lütfen sms göndermek için birşeyler yazın.",
                                    type: 'error',
                                });
                            }
                        })
                    }
                })
            } else {
                swal('Mesaj göndermek için müşteri seçmelisiniz.');
                return;
            }
        }

        function varfill2(degisken) {
            var textarea = document.getElementsByClassName('swal2-textarea')[0];
            var start = textarea.selectionStart;
            var end = textarea.selectionEnd;
            var finText = textarea.value.substring(0, start) + degisken + textarea.value.substring(end);
            textarea.value = finText;
            textarea.focus();
            textarea.selectionEnd = end + (degisken.length);
        }



        var xhr = '';
        var m = 0;
        var errorControl = 0;
        jQuery('a[data-toggle="tab"]').on('shown.bs.tab', function(e) {
            var target = jQuery(e.target).attr("href") // activated tab
            if (target == '#voip') {
                var type = 'netsantral';
                var date = new Date();
                if (m == 0 || date.getMinutes() - m > 2) {
                    showLoadingMessage('Görüşme kayıtları getiriliyor...');
                    var data = {
                        'action': 'netgsm_getNetsantral_Report',
                        'type': type,
                        '_wpnonce': "<?php echo esc_attr( wp_create_nonce( 'netgsm_getNetsantral_Report' ) ); ?>"
                    };
                    xhr = jQuery.post(ajaxurl, data, function(response) {
                        var response = JSON.parse(response);
                        if (response["status"] == 'success') {
                            jQuery('#santralTable').html(response["message"]);
                            jQuery('#santralTab').html(response["type"]);
                            jQuery('#santralInfo').html(response["info"] + ' <i class="fa fa-info-circle" data-toggle="tooltip" data-placement="left" title="Maximum 250 kayıt gösterilir. Daha fazla görüntülemek için Netgsm Webportal\'ı ziyaret edin."></i>');
                            m = date.getMinutes();
                        } else {
                            m = 0;
                            swal({
                                title: "Başarısız",
                                text: response['info'],
                                type: 'error'
                            });
                            jQuery('#santralInfo').html(response["info"] + ' Lütfen daha sonra tekrar deneyin.');
                        }
                        jQuery('[data-toggle="tooltip"]').tooltip();
                        hideLoadingMessage();
                    });
                }
            }
        });

        jQuery(document).keyup(function(e) {
            if (e.keyCode == 27) {
                hideLoadingMessage();
                errorControl = 1;
                xhr.abort();
            }
        });
    </script>
    <?php
        }

            add_action('woocommerce_single_product_summary', 'stokta_yoksa_sms_formu_goster', 20);
            function stokta_yoksa_sms_formu_goster() {
                global $product;
                if (!$product->is_in_stock() && get_option('netgsm_product_waitlist1_control') == 1) {
                    $current_user = wp_get_current_user();
                    $showPhoneInput=true;
                    if($current_user && $current_user->id != 0){
                        $billing_phone = get_user_meta($current_user->id, 'billing_phone', true);
                        if($billing_phone){
                            $showPhoneInput=false;
                        }
                    }  
                     
                    // Başarı/başarısız mesaj
                    if (isset($_GET['sms_status'])) {
                        if ($_GET['sms_status'] === 'ok') {
                            echo '<div style="color: green;">Kayıt başarılı! Teşekkürler.</div>';
                        } elseif ($_GET['sms_status'] === 'exists') {
                            echo '<div style="color: orange;">Bu telefon numarası ile zaten kayıt yapılmış.</div>';
                        } elseif ($_GET['sms_status'] === 'fail') {
                            echo '<div style="color: red;">Bir hata oluştu. Lütfen tekrar deneyin.</div>';
                        } elseif ($_GET['sms_status'] === 'limit') {
                            echo '<div style="color: red;">Çok fazla kayıt denemesi yapıldı. Lütfen daha sonra tekrar deneyin.</div>';
                        }
                    }
                    ?>
                        <div id="stok_sms_form" style="max-width: 400px; font-family: Arial, sans-serif;">
                            <h4 style="text-align: center; margin-bottom: 20px;">Stok geldiğinde haber ver!</h4>
                            <form method="post">
                                <input
                                    type="text"
                                    name="sms_name"
                                    placeholder="Adınız"
                                    required
                                    style="width: 100%; padding: 8px 10px; margin-bottom: 12px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;"
                                />
                                <input
                                    type="email"
                                    name="sms_email"
                                    placeholder="E-posta"
                                    required
                                    style="width: 100%; padding: 8px 10px; margin-bottom: 12px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;"
                                />
                                <?php if ( $showPhoneInput ) : ?>
                                <input
                                    type="tel"
                                    name="sms_phone"
                                    placeholder="Telefon (5xx...)"
                                    required
                                    style="width: 100%; padding: 8px 10px; margin-bottom: 15px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box;"
                                />
                                <?php endif; ?>
                                <input type="hidden" name="product_id" value="<?php echo $product->get_id(); ?>" />
                                <input type="text" name="sms_website" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute; left:-9999px; width:1px; height:1px; overflow:hidden;" />
                                <button
                                    type="submit"
                                    name="sms_notify_submit"
                                    style="width: 100%; padding: 10px; background-color: #0073aa; color: white; border: none; border-radius: 4px; font-size: 16px; cursor: pointer;"
                                >
                                    Kaydet
                                </button>
                            </form>
                        </div>


                    <?php
                }
            }
            // stok yok ise bu arayuzde acılan formdan gelen bilgiler db ye kaydediliyor ve sms stok geldiginde sms gonderecez
            add_action('init', 'save_stock_sms_form_data');                    
            function save_stock_sms_form_data() {
                if (isset($_POST['sms_notify_submit'])) {
                    global $wpdb;
                    $current_user_id = get_current_user_id(); // 0 ise giriş yapılmamış demektir
                    $name = isset($_POST['sms_name']) ? sanitize_text_field(wp_unslash($_POST['sms_name'])) : '';
                    $email = isset($_POST['sms_email']) ? sanitize_email(wp_unslash($_POST['sms_email'])) : '';
                    $phone = isset($_POST['sms_phone']) ? sanitize_text_field(wp_unslash($_POST['sms_phone'])) : '';
                    $product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;

                    // Bota tuzak alan: insan gormez; doluysa kayit yapilmadan "basarili" donulur (guvenlik raporu Bulgu 5)
                    if (!empty($_POST['sms_website'])) {
                        wp_safe_redirect(add_query_arg('sms_status', 'ok', get_permalink($product_id) ?: home_url('/')));
                        exit;
                    }
                    // Gercek ve stokta olmayan bir urun olmali (product_id=0 gibi kayitlar reddedilir)
                    $netgsm_stock_product = function_exists('wc_get_product') ? wc_get_product($product_id) : null;
                    if (!$netgsm_stock_product || $netgsm_stock_product->is_in_stock()) {
                        wp_safe_redirect(add_query_arg('sms_status', 'fail', $netgsm_stock_product ? get_permalink($product_id) : home_url('/')));
                        exit;
                    }
                    // Ayni IP'den saatlik kayit siniri
                    if (netgsm_rate_limited('stock_form', (int) apply_filters('netgsm_stock_form_ip_hourly_limit', 10))) {
                        wp_safe_redirect(add_query_arg('sms_status', 'limit', get_permalink($product_id)));
                        exit;
                    }
                
                    $table_name = $wpdb->prefix . 'sms_notifications';
                       // Daha önce kayıt var mı kontrolü
                    $exists = $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(*) FROM $table_name WHERE phone = %s AND product_id = %d AND notified = 0",
                        $phone,
                        $product_id
                    ));
                    $product_url = get_permalink($product_id);
                    if ($exists > 0) {
                        wp_redirect( add_query_arg('sms_status', 'exists', $product_url) );
                        exit;
                    }
                
                    $result = $wpdb->insert($table_name, [
                        'user_name' => $name,
                        'email' => $email,
                        'phone' => $phone,
                        'product_id' => $product_id,
                        'customer_id' => $current_user_id,
                        'notified' => 0,
                    ]);
                    if ($result === false) {
                        error_log('Netgsm: stok bildirim kaydi eklenemedi (urun ' . $product_id . ')'); // KVKK: e-posta/telefon kayda yazilmaz (guvenlik raporu Bulgu 14d)
                    }                    

                    if ($result !== false) {
                        netgsm_rate_hit('stock_form', HOUR_IN_SECONDS);
                        wp_redirect(add_query_arg('sms_status', 'ok', $product_url));
                    } else {
                        wp_redirect(add_query_arg('sms_status', 'fail', $product_url));
                    }
                    exit;
                }

            }

            
            // stoga urunlere geldi ise urun geldiginde haber ver diyen kullancılara sms gonderiyouz
            add_action('woocommerce_product_set_stock_status', 'send_sms_when_back_in_stock', 10, 3);
            function send_sms_when_back_in_stock($product_id, $stock_status, $product) {
                // Güvenlik kontrolü: ürün nesnesi geçerli mi?
                if (!$product instanceof WC_Product) {
                    return;
                }
                // Yeni stok durumu "instock" VE daha önceki durum "outofstock" ise SMS gönder
                if ($stock_status === 'instock') { 
                 
                    $control         = esc_html(get_option("netgsm_product_waitlist1_control"));
                    $message         = trim(esc_html(get_option("netgsm_product_waitlist1_text")));
                    $netgsm_status   = esc_html(get_option("netgsm_status"));

                   if (!empty($netgsm_status) && $netgsm_status == 1 && !empty($control) && $control == 1 && !empty($message)) {
                   
                       global $wpdb;
                       $table = $wpdb->prefix . 'sms_notifications';
                       // Urun basina tek seferde en fazla N kisiye gonderilir; kalanlar sonraki stok girisinde (guvenlik raporu Bulgu 5)
                       $netgsm_stock_max = max(1, (int) apply_filters('netgsm_stock_notify_max_per_product', 500));
                       $customerNotifications = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE product_id = %d AND notified = 0 ORDER BY id ASC LIMIT %d", $product_id, $netgsm_stock_max));
                       $netgsm_stock_sent_ids = array();
                       $tarih = date('d.m.Y'); 
                       $saat = date('H:i:s');  
                       $bulkBody   = "";
                       $product_link = get_permalink($product_id);
                       $message         = sanitize_textarea_field(wp_unslash($message));
                       $message         = strip_tags($message);
                       foreach ($customerNotifications as $customerNotification) {
                          
                            if($customerNotification->customer_id){
                               $customer = new WC_Customer($customerNotification->customer_id);
                            }
          
                            $data  = array(
                                   'first_name' => $customerNotification->user_name,
                                   'last_name' => "",
                                   'phone' => $customerNotification->phone,
                                   'user_email' => $customerNotification->email,                               
                                   'kullanici_adi' => $customerNotification->user_name,
                                   'urun_adi' => $product->get_name(),
                                   'tarih' => $tarih,
                                   'saat' => $saat,
                                   'urun_bilgileri' => $product_link,
                                   'message' => $message
                            );
           
                            if($customer){
                                 $data['first_name']= $customer->get_first_name();
                                 $data['last_name']= $customer->get_last_name();
                                 $data['phone']= $customer->get_billing_phone() =="" ? $customerNotification->phone : $customer->get_billing_phone();
                                 $data['user_email']= $customer->get_email();
                                 $data['kullanici_adi']= $customer->get_username();
                                 $data['urun_kodu']= $customer->sku;
                                 $data['stok_miktari']= $customer->stock_quantity;
                            }
                             $replace    = new ReplaceFunction();    
                             $messageText = $replace->netgsm_replace_stock_bulksms($data);
                             $bulkBody  .= '<mp><msg><![CDATA[' . netgsm_cdata($messageText) . ']]></msg><no>' . $data['phone'] . '</no></mp>';
                             $netgsm_stock_sent_ids[] = (int) $customerNotification->id;
                             $customer=null;  
                        }

                        if ($bulkBody =="") {
                             return;
                        }
                        $netgsm = new Netgsmsms(sanitize_text_field(get_option("netgsm_user")), sanitize_text_field(get_option("netgsm_pass")), sanitize_text_field(get_option('netgsm_input_smstitle')), sanitize_text_field(get_option("netgsm_trChar")));
                        $json = $netgsm->sendBulkSMS($bulkBody);
                        if (array_key_exists('gorevid', $json)) {
                            // sms gonderildi olarak guncelle
                            // Sadece bu turda gonderilenler isaretlenir
                            $wpdb->query("UPDATE $table SET notified = 1 WHERE id IN (" . implode(',', array_map('intval', $netgsm_stock_sent_ids)) . ")");

                        } 

                    }
                }
            }


            // Gelen Çağrılar sekmesi admin panel redesign kapsamında menüden kaldırıldı (2026-09).
            // AJAX handler'ı kayıttan kaldırıldı, fonksiyon tanımı ileride geri eklenebilmesi için kalıyor.
            // add_action('wp_ajax_netgsm_getNetsantral_Report', 'netgsm_getNetsantral_Report');
            function netgsm_getNetsantral_Report()
            {
                if ( ! wp_verify_nonce( $_POST['_wpnonce'], 'netgsm_getNetsantral_Report' ) ) {
                    wp_die();
                }
                $json   = array();
                $netgsm = new Netgsmsms(sanitize_text_field(get_option("netgsm_user")), sanitize_text_field(get_option("netgsm_pass")), sanitize_text_field(get_option('netgsm_input_smstitle')), sanitize_text_field(get_option("netgsm_trChar")));
                $json = $netgsm->getVoipReport();
                $type = 'NETSANTRAL';
                $info = '';
                $table = '<table data-pagination="true" id="table_voip" name="table_voip" class="table table-bordered table-striped dataTable no-footer"
                      data-search="true" data-search-align="left"
                      data-pagination-v-align="bottom"
                      data-click-to-select="true"
                      data-toggle="table"
                      data-page-list="[10, 25, 50, 100, 150, 200]"> <thead><th>#</th><th>Tarih</th><th>Arayan</th><th>Aranan</th><th>Süre</th><th>Yön</th><th>İşlemler</th></thead><tbody>';

                $object = json_decode($json);
                if (is_object($object) && isset($object->success)) {
                    // Tüm kullanıcıları belleğe almak yerine yalnızca rapordaki
                    // numaraları tek sorguda kullanıcılara eşle.
                    $phoneMap = $netgsm->phonesToUserMap(wp_list_pluck($object->data, 'caller_number'));
                    foreach ($object->data as $key => $data) {
                        if ($key >= 250) {
                            break;
                        }
                        $table .= '<tr>';
                        $table .= '<td><a href="https://www.netgsm.com.tr/webportal/netsantral/cdr/gorusme_detayi/' . $data->call_id . '" target="_blank">' . $data->call_id . '</a></td>';
                        $table .= '<td>' . $data->date . '</td>';

                        $customer = $phoneMap[ltrim($data->caller_number, '0')] ?? null;
                        //echo json_encode(['status'=>'success', 'message'=>$customer, 'type'=>$type, 'info'=>$info]);
                        //wp_die();
                        $c_id = 0;
                        $c_name = '';
                        if ($customer != null) {
                            $c_id = $customer->ID;
                            if (isset($customer->first_name) && $customer->first_name != '') {
                                $c_name = $customer->first_name . ' ' . $customer->last_name;
                            } else {
                                $c_name = $customer->user_login;
                            }
                        }

                        if ($c_name == ' ' || $c_name == '') {
                            $table .= '<td class="username column-username has-row-actions column-primary" data-colname="Kullanıcı adı">
                            <img alt="" src="http://1.gravatar.com/avatar/af6a28e91103e7157c9451d7b754efd2?s=32&amp;d=mm&amp;r=g" srcset="http://1.gravatar.com/avatar/af6a28e91103e7157c9451d7b754efd2?s=64&amp;d=mm&amp;r=g 2x" class="avatar avatar-32 photo" height="32" width="32" data-toggle="tooltip" data-placement="top" title="Kayıtlı değil"><span data-toggle="tooltip" data-placement="top" title="Kayıtlı değil">' . $data->caller_number . '</span></td>';
                        } else {
                            $table .= '<td class="username column-username has-row-actions column-primary" data-colname="Kullanıcı adı">
                            <img alt="" src="http://1.gravatar.com/avatar/af6a28e91103e7157c9451d7b754efd2?s=32&amp;d=mm&amp;r=g" srcset="http://1.gravatar.com/avatar/af6a28e91103e7157c9451d7b754efd2?s=64&amp;d=mm&amp;r=g 2x" class="avatar avatar-32 photo" height="32" width="32" data-toggle="tooltip" data-placement="top" title="' . $c_name . '">
                            <a href="user-edit.php?user_id=' . $c_id . '" target="_blank" data-toggle="tooltip" data-placement="top" title="' . $data->caller_number . '">' . $c_name . '</a></td>';
                        }

                        $table .= '<td>' . $data->dial_number . '</td>';
                        $table .= '<td>' . $netgsm->timeconvert($data->time) . '</td>';

                        $direction = '';
                        switch ($data->direction) {
                            case 0: //giden
                                $direction = '<i class="fa fa-arrow-circle-o-up" style="color: #3498DB;"></i> Giden';
                                break;
                            case 1:
                                $direction = '<i class="fa fa-arrow-circle-down" style="color: #2ECC71;"></i> Gelen';
                                break;
                            case 2:
                                $direction = '<i class="fa fa-arrow-circle-down" style="color: #E74C3C;"></i> Gelen Cevapsız';
                                break;
                            case 3:
                                $direction = '<i class="fa fa-arrow-circle-up" style="color: #E74C3C;"></i> Giden Cevapsız';
                                break;
                            case 4:
                                break;
                                $direction = '<i class="fa fa-arrow-circle-left" style="color: #2C3E50;"></i> <i class="fa fa-arrow-circle-right" style="color: #2C3E50;"></i> İç Arama';
                            case 5:
                                break;
                                $direction = '<i class="fa fa-arrow-circle-left" style="color: #E74C3C;"></i> <i class="fa fa-arrow-circle-right" style="color: #E74C3C;"></i> İç Cevapsız Arama';
                            default:
                                $direction = 'Bilinmiyor';
                                break;
                        }
                        $table .= '<td>' . $direction . '</td>';
                        if (strlen($data->caller_number) == 11) {
                            if ($c_id != '') {
                                $table .= '<td><a href="javascript:void(0);" class="btn btn-info btn-sm" onclick="netgsm_sendSMS_bulkTab(\'' . $c_id . '\',\'' . $data->caller_number . '\'); ">Arayana SMS Gönder</a></td>';
                            } else {
                                $table .= '<td><a href="javascript:void(0);" class="btn btn-info btn-sm" onclick="sendSMSglobal(\'' . $data->caller_number . '\'); ">Arayana SMS Gönder</a></td>';
                            }
                        } else {
                            $table .= '<td></td>';
                        }
                        $table .= '</tr>';
                    }
                    $table .= '</tbody></table>';
                    $message = $table;
                    $status = 'success';
                    $type = 'NETSANTRAL';
                    $info = $object->success->message;
                } else {
                    if (is_object($object) && isset($object->error)) {
                        if (in_array($object->error->code, [30, 80])) {
                            $json = $netgsm->getPhoneReport();

                            $table = '<table  data-pagination="true" id="table" name="table" class="table table-bordered table-striped dataTable no-footer"
                         data-search="true" data-search-align="left"
                         data-pagination-v-align="bottom"
                         data-click-to-select="true"
                         data-toggle="table"
                         data-page-list="[10, 25, 50, 100, 150, 200]"><thead><th>#</th><th>Tarih</th><th>Arayan</th><th>Süre</th><th>Yön</th><th>İşlemler</th></thead><tbody>';
                            $object = json_decode($json);
                            if (is_object($object) && isset($object->success)) {
                                $phoneMap = $netgsm->phonesToUserMap(wp_list_pluck($object->data, 'caller_number'));
                                foreach ($object->data as $key => $data) {
                                    if ($key >= 250) {
                                        break;
                                    }
                                    $table .= '<tr>';
                                    $table .= '<td>#</td>';
                                    $table .= '<td>' . $data->date . '</td>';

                                    $customer = $phoneMap[ltrim($data->caller_number, '0')] ?? null;
                                    $c_id = 0;
                                    $c_name = '';
                                    if ($customer != null) {
                                        $c_id = $customer->ID;
                                        if (isset($customer->first_name) && $customer->first_name != '') {
                                            $c_name = $customer->first_name . ' ' . $customer->last_name;
                                        } else {
                                            $c_name = $customer->user_login;
                                        }
                                    }

                                    if ($c_name == ' ' || $c_name == '') {
                                        $table .= '<td class="username column-username has-row-actions column-primary" data-colname="Kullanıcı adı">
                                            <img alt="" src="https://1.gravatar.com/avatar/af6a28e91103e7157c9451d7b754efd2?s=32&amp;d=mm&amp;r=g" srcset="https://1.gravatar.com/avatar/af6a28e91103e7157c9451d7b754efd2?s=64&amp;d=mm&amp;r=g 2x" class="avatar avatar-32 photo" height="32" width="32" data-toggle="tooltip" data-placement="top" title="Kayıtlı değil"><span data-toggle="tooltip" data-placement="top" title="Kayıtlı değil">' . $data->caller_number . '</span></td>';
                                                                                } else {
                                                                                    $table .= '<td class="username column-username has-row-actions column-primary" data-colname="Kullanıcı adı">
                                            <img alt="" src="https://1.gravatar.com/avatar/af6a28e91103e7157c9451d7b754efd2?s=32&amp;d=mm&amp;r=g" srcset="https://1.gravatar.com/avatar/af6a28e91103e7157c9451d7b754efd2?s=64&amp;d=mm&amp;r=g 2x" class="avatar avatar-32 photo" height="32" width="32" data-toggle="tooltip" data-placement="top" title="' . $c_name . '">
                                            <a href="user-edit.php?user_id=' . $c_id . '" target="_blank" data-toggle="tooltip" data-placement="top" title="' . $data->caller_number . '">' . $c_name . '</a></td>';
                                    }

                                    $table .= '<td>' . $netgsm->timeconvert($data->time) . '</td>';

                                    $direction = '';
                                    switch ($data->direction) {
                                        case 1:
                                            $direction = '<i class="fa fa-arrow-circle-down" style="color: #2ECC71;"></i> Gelen';
                                            break;
                                        case 2: //giden
                                            $direction = '<i class="fa fa-arrow-circle-o-up" style="color: #3498DB;"></i> Giden';
                                            break;
                                        case 3:
                                            $direction = '<i class="fa fa-arrow-circle-down" style="color: #E74C3C;"></i> Cevapsız';
                                            break;
                                        default:
                                            $direction = 'Bilinmiyor';
                                            break;
                                    }
                                    $table .= '<td>' . $direction . '</td>';
                                    if (in_array(strlen($data->caller_number), [10, 11])) {
                                        if ($c_id != '') {
                                            $table .= '<td><a href="javascript:void(0);" class="btn btn-info btn-sm" onclick="netgsm_sendSMS_bulkTab(\'' . $c_id . '\',\'' . $data->caller_number . '\'); ">Arayana SMS Gönder</a></td>';
                                        } else {
                                            $table .= '<td><a href="javascript:void(0);" class="btn btn-info btn-sm" onclick="sendSMSglobal(\'' . $data->caller_number . '\'); ">Arayana SMS Gönder</a></td>';
                                        }
                                    } else {
                                        $table .= '<td></td>';
                                    }
                                    $table .= '</tr>';
                                }
                                $table .= '</tbody></table>';
                                $message = $table;
                                $status = 'success';
                                $type = 'SES';
                                $info = $object->success->message;
                            } else {
                                if (is_object($object) && isset($object->error)) {
                                    $status = 'error';
                                    $message = $object->error->message;
                                    $info = $object->error->message;
                                } else {
                                    $message = 'Bilinmeyen Hata oluştu.';
                                    $info = 'Bilinmeyen Hata oluştu.';
                                    $status = 'error';
                                }
                            }
                        } else {
                            $status = 'error';
                            $message = $object->error->message;
                            $info = $object->error->message;
                        }
                    } else {
                        $message = 'Bilinmeyen Hata oluştu.';
                        $info = 'Bilinmeyen Hata oluştu.';
                        $status = 'error';
                    }
                }
                echo json_encode(['status' => $status, 'message' => $message, 'type' => $type, 'info' => $info]);
                wp_die();
            }
         
            // Interval ekle
            add_filter('cron_schedules', function($schedules) {
                if (!isset($schedules['every_hour'])) {
                    $schedules['every_hour'] = [
                        'interval' => 3600, // saniye cinsinden 1 saat
                        'display'  => __('Every Hour')
                    ];
                }
                return $schedules;
            });



            // 1 saat ebir cron casısacak sekiide yapılandırdık
            // Aktifleşince cron kur
            register_activation_hook(__FILE__, function() {
                if (!wp_next_scheduled('send_abandoned_cart_sms')) {
                    wp_schedule_event(time(), 'every_hour', 'send_abandoned_cart_sms');
                }
            });

            // Pasifleştirilince cron kaldır
            register_deactivation_hook(__FILE__, function() {
                $timestamp = wp_next_scheduled('send_abandoned_cart_sms');
                if ($timestamp) {
                    wp_unschedule_event($timestamp, 'send_abandoned_cart_sms');
                }
            });

            // Cron event fonksiyonu
            add_action('send_abandoned_cart_sms', 'send_sms_for_abandoned_carts');
            function send_sms_for_abandoned_carts() {
                $logger = wc_get_logger();
              
                $bulkBody ="";
                $control         = get_option("netgsm_abandoned_card_sms_admin_control");
                $netgsm_status   = get_option("netgsm_status");
                if(!$netgsm_status || !$control){
                    return;
                }
                $message         = trim((get_option("netgsm_abandoned_cart_to_admin_text")));
                $durationHours   = (int) (get_option("netgsm_abandoned_cart_periyod") ?? 24);
                $durationSecond  =  ($durationHours) * 60  * 60;   
             
               
                // Tüm kullanıcıları taramak yerine yalnızca sepet meta'sına sahip
                // kullanıcıları getir (meta anahtarı: "{user_id}_last_cart_update").
                global $wpdb;
                $cart_user_ids = $wpdb->get_col(
                    "SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key LIKE '%\\_last\\_cart\\_update'"
                );
                foreach ($cart_user_ids as $user_id) {
                    $user = get_userdata($user_id);
                    if (!$user) continue;
                    $last_update_key = $user_id . '_last_cart_update';
                    $last_cart_update = get_user_meta($user_id, $last_update_key, true);
                    if (!$last_cart_update) continue;

                    $now = time();
                    $last_cart_update_arr  = json_decode($last_cart_update,true);
                    // Suan ile sepete son işlem yapılan sure farkı alındı timestamp olarak
                    $cart_duration = $now - intval($last_cart_update_arr['last_updated']);
                    $remaining_sms = intval($last_cart_update_arr['remaining_sms']);
                    if ($remaining_sms == 0) continue;
                   
                    if ($cart_duration >= $durationSecond ) {
                        
                        if( $netgsm_status ){
                            $phone = get_user_meta($user_id, 'billing_phone', true);
                            if( $phone && $message !=""){
                                $data['first_name']= get_user_meta($user->ID, 'first_name', true);
                                $data['last_name']=  get_user_meta($user->ID, 'last_name', true);
                                $data['phone']= $phone;
                                $data['user_email']= $user->user_email;
                                $data['user_login']= $user->user_login;   
                                $message         = sanitize_textarea_field(wp_unslash($message));
                                $message         = strip_tags($message); 
                                $data['message']= $message;    
                               
                                $replace    = new ReplaceFunction();  
                                $message = $replace->netgsm_replace_bulksms($data);
                                $bulkBody  .= '<mp><msg><![CDATA[' . netgsm_cdata($message) . ']]></msg><no>' . $phone . '</no></mp>';
                                $last_update_key = $user_id . '_last_cart_update';
                                $last_cart_update_arr['remaining_sms'] = $last_cart_update_arr['remaining_sms']-1;
                                $last_cart_update_arr['last_updated'] = time();
                                update_user_meta($user_id, $last_update_key, json_encode($last_cart_update_arr));
                            }
                          
                        }                    
                    }
                }
                // sms gonder
                if($bulkBody != ""){
                    $netgsm = new Netgsmsms(sanitize_text_field(get_option("netgsm_user")), sanitize_text_field(get_option("netgsm_pass")), sanitize_text_field(get_option('netgsm_input_smstitle')), sanitize_text_field(get_option("netgsm_trChar")));
                    $json = $netgsm->sendBulkSMS($bulkBody);
                }
            }

        
            add_action('woocommerce_cart_item_removed', 'update_last_cart_timestamp');
            add_action('woocommerce_after_cart_item_quantity_update', 'update_last_cart_timestamp');
            add_action('woocommerce_add_to_cart', 'update_last_cart_timestamp');
            function update_last_cart_timestamp() {
                // urun eklendiginde veya last_updated ve remaining_sms guncelliyoruz. Musteri sepette urun unutur ise belirtilen aralıklar ile musteriye sms gonderiyoruz
                if (is_user_logged_in()) {
                    $user_id = get_current_user_id();
                    $meta_key = $user_id.'_last_cart_update';
                    // Sepet boş mu kontrol et
                    $cart_contents = WC()->cart->get_cart_contents_count();
                    $existing = get_user_meta($user_id, $meta_key, true);
                    $smslimit   = (int) (get_option("netgsm_abandoned_cart_smslimit") ?? 1);
                    if ($cart_contents === 0) {
                        delete_user_meta($user_id, $meta_key);
                    }else{
                       if (empty($existing)) {
                            // Meta verisi yoksa: yeni JSON verisi oluştur
                            $abandonedSetting = [
                                'last_updated' => time(),
                                'remaining_sms' => $smslimit,
                            ];
                            add_user_meta($user_id, $meta_key, json_encode($abandonedSetting));
                        } else {
                            // Meta verisi varsa: güncelle
                            $abandonedSetting = json_decode($existing, true);
                            if (!is_array($abandonedSetting)) {
                                $abandonedSetting = [
                                    'last_updated' => time(),
                                    'remaining_sms' => $smslimit,
                                ];
                            }

                            // JSON içeriğini güncelle
                            $abandonedSetting['last_updated'] = time();

                            update_user_meta($user_id, $meta_key, json_encode($abandonedSetting));
                        }
                    }
                }
            }

            
            add_filter('netgsm_contact_form_7_list', 'netgsm_wpcf7_form_list');
            function netgsm_wpcf7_form_list($arg = '')
            {
                $list = get_posts(array(
                    'post_type'     => 'wpcf7_contact_form',
                    'numberposts'   => -1
                ));

                return  $list;
            }

            // Toplu SMS sekmesindeki kullanıcı tablosu için sunucu taraflı sayfalama.
            // bootstrap-table (data-side-pagination="server") limit/offset/search gönderir;
            // tüm kullanıcıları belleğe almadan sayfa sayfa döner.
            add_action('wp_ajax_netgsm_users_datatable', 'netgsm_users_datatable');
            function netgsm_users_datatable()
            {
                if ( ! isset($_POST['_wpnonce']) || ! wp_verify_nonce( $_POST['_wpnonce'], 'netgsm_users_datatable' ) ) {
                    wp_die();
                }
                if ( ! netgsm_current_user_can_manage() ) {
                    wp_die();
                }

                $phone_meta = sanitize_text_field(get_option("netgsm_contact_meta_key"));
                if (empty($phone_meta)) {
                    $phone_meta = 'billing_phone';
                }

                $limit  = isset($_POST['limit'])  ? (int) $_POST['limit']  : 25;
                $offset = isset($_POST['offset']) ? (int) $_POST['offset'] : 0;
                $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';
                if ($limit <= 0)  { $limit = 25; }
                if ($offset < 0)  { $offset = 0; }

                // Yalnızca telefonu (contact meta) dolu kullanıcılar listelenir.
                $args = array(
                    'number'      => $limit,
                    'offset'      => $offset,
                    'orderby'     => 'ID',
                    'order'       => 'ASC',
                    'count_total' => true,
                    'fields'      => 'all',
                    'meta_query'  => array(
                        array('key' => $phone_meta, 'value' => '', 'compare' => '!='),
                    ),
                );

                if ($search !== '') {
                    if (preg_match('/^\+?[0-9\s]+$/', $search)) {
                        // Numara araması: telefon meta'sında ara
                        $args['meta_query'] = array(
                            'relation' => 'AND',
                            array('key' => $phone_meta, 'value' => '', 'compare' => '!='),
                            array('key' => $phone_meta, 'value' => preg_replace('/\s+/', '', $search), 'compare' => 'LIKE'),
                        );
                    } else {
                        // Metin araması: kullanıcı adı / e-posta / görünen ad
                        $args['search']         = '*' . $search . '*';
                        $args['search_columns'] = array('user_login', 'user_email', 'display_name', 'user_nicename');
                    }
                }

                $query = new WP_User_Query($args);
                $rows  = array();
                foreach ($query->get_results() as $user) {
                    $first = get_user_meta($user->ID, 'first_name', true);
                    $last  = get_user_meta($user->ID, 'last_name', true);
                    $name  = trim($first . ' ' . $last);
                    $rows[] = array(
                        'userid'   => (int) $user->ID,
                        'username' => $user->display_name,
                        'name'     => $name !== '' ? $name : '—',
                        'email'    => $user->user_email,
                        'phone'    => get_user_meta($user->ID, $phone_meta, true),
                    );
                }

                wp_send_json(array(
                    'total'            => (int) $query->get_total(),
                    'totalNotFiltered' => (int) $query->get_total(),
                    'rows'             => $rows,
                ));
            }

            add_action('wp_ajax_netgsm_sendSMS_bulkTab', 'netgsm_sendSMS_bulkTab');
            function netgsm_sendSMS_bulkTab()
            {

                if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( $_POST['_wpnonce'], 'netgsm_sendSMS_bulkTab' ) ) {
                    wp_die();
                }
                // Paneldeki yetki kurali burada da gecerli (guvenlik raporu Bulgu 3, 12)
                if ( ! netgsm_current_user_can_manage() ) {
                    echo json_encode(['durum' => '0', 'mesaj' => 'Bu işlem için yetkiniz yok.']);
                    wp_die();
                }
                
                $phones = "";
                $json   = array();
                $phone_meta = 'billing_phone'; // Varsayılan değer

                $contact_meta_key = sanitize_text_field(get_option("netgsm_contact_meta_key"));

                // Check if the option is not empty
                if (!empty($contact_meta_key)) {
                    $phone_meta = $contact_meta_key;
                }
                if (isset($_POST['users']) && isset($_POST['message'])) {
                    // Users input'unu temizle
                    $users_raw = sanitize_text_field($_POST['users']);
                    $users = array_map('sanitize_text_field', explode(',', rtrim($users_raw, ',')));
    
                    $bulkBody   = "";
                    $messageContent = sanitize_textarea_field(wp_unslash($_POST['message']));
                    $messageContent = strip_tags($messageContent); 
                    $filter = sanitize_text_field(wp_unslash($_POST['filter']));
                    $replace    = new ReplaceFunction();
                    foreach ($users as $userID) {
                        $phones    .= $replace->netgsm_spaceTrim(get_user_meta($userID, $phone_meta, true)) . ",";
                        $sendedPhone = get_user_meta($userID, $phone_meta, true);
                        $sendPhone = isset($_POST['sendPhone']) ? $_POST['sendPhone'] : 0;
                        if($userID==0 && $sendPhone !=0){
                            $sendedPhone = sanitize_text_field($sendPhone);
                        }
                        $userinfo   = get_userdata($userID);
                        $data       = array(
                            'first_name' => $userinfo->first_name ??"",
                            'last_name' => $userinfo->last_name??"",
                            'user_login' => $userinfo->user_login??"",
                            'phone' => $sendedPhone,
                            'user_email' => $userinfo->user_email??"",
                            'message' => $messageContent,
                            'filter' => $filter
                        );
                        $message = $replace->netgsm_replace_bulksms($data);
                        $message = $replace->netgsm_replace_date($message);
                      
                        $bulkBody  .= '<mp><msg><![CDATA[' . netgsm_cdata($message) . ']]></msg><no>' . $data['phone'] . '</no></mp>';
                    }
                    $phones = rtrim($phones, ',');
                    $netgsm = new Netgsmsms(sanitize_text_field(get_option("netgsm_user")), sanitize_text_field(get_option("netgsm_pass")), sanitize_text_field(get_option('netgsm_input_smstitle')), sanitize_text_field(get_option("netgsm_trChar")));
                    $json = $netgsm->sendBulkSMS($bulkBody, $_POST['filter']);
                    $json['phones'] = $sendedPhone;
                } else {
                    $json['durum'] = '0';
                    $json['mesaj'] = 'Sms gönderimi başarısız.';
                }
                echo json_encode($json);
                wp_die();
            }

            add_action('wp_ajax_netgsm_sendsms', 'netgsm_sendsms');
            function netgsm_sendsms()
            {

                if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( $_POST['_wpnonce'], 'netgsm_sendsms' ) ) {
                    wp_die();
                }
                // Paneldeki yetki kurali burada da gecerli (guvenlik raporu Bulgu 3, 12)
                if ( ! netgsm_current_user_can_manage() ) {
                    echo json_encode(['durum' => '0', 'mesaj' => 'Bu işlem için yetkiniz yok.']);
                    wp_die();
                }

                $json = array();
                $replace = new ReplaceFunction();
                if (isset($_POST['phone']) && isset($_POST['message'])) {
                  $message = sanitize_textarea_field(wp_unslash($_POST['message']));
                  $message = strip_tags($message);
                    $netgsm = new Netgsmsms(sanitize_text_field(get_option("netgsm_user")), sanitize_text_field(get_option("netgsm_pass")), sanitize_text_field(get_option('netgsm_input_smstitle')), sanitize_text_field(get_option("netgsm_trChar")));
                    $json = $netgsm->sendSMS(sanitize_text_field($replace->netgsm_spaceTrim($_POST['phone'])), $message, sanitize_text_field($_POST['filter']));
                    //netgsm_setData($_POST['phone'], get_option('netgsm_input_smstitle'), get_option("netgsm_trChar"), $_POST['message'], 'ÖzelSMS', date('Y-m-d H:i:s'), $json['gorevid'], 0 );
                } else {
                    $json['durum'] = '0';
                    $json['mesaj'] = 'Sms gönderimi başarısız.';
                }
                echo json_encode($json);
                wp_die();
            }
            // Netasistan sekmesi admin panel redesign kapsamında menüden kaldırıldı (2026-09).
            // AJAX handler'ları kayıttan kaldırıldı, fonksiyon tanımı ileride geri eklenebilmesi için kalıyor.
            // add_action('wp_ajax_nopriv_netgsm_netasistanticket', 'netgsm_netasistanticket');
            // add_action('wp_ajax_netgsm_netasistanticket', 'netgsm_netasistanticket');
            function netgsm_netasistanticket()
            {
                $json = array();
                $replace = new ReplaceFunction();
                date_default_timezone_set('Europe/Istanbul');
                if (isset($_POST['netasistan_name']) && isset($_POST['netasistan_lastname']) && isset($_POST['netasistan_number']) && isset($_POST['netasistan_header']) && isset($_POST['netasistan_content']) && isset($_POST['netasistan_email'])) {
                    if (sanitize_text_field(get_option('netgsm_netasistan_appkey')) != "" && sanitize_text_field(get_option('netgsm_netasistan_etiket')) != "" && sanitize_text_field(get_option('netgsm_netasistan_userkey')) != "") {
                        $netgsm = new Netgsmsms(sanitize_text_field(get_option("netgsm_user")), sanitize_text_field(get_option("netgsm_pass")), sanitize_text_field(get_option('netgsm_input_smstitle')), sanitize_text_field(get_option("netgsm_trChar")));
                        if (sanitize_text_field(get_option('netgsm_netasistan_token')) != "" && sanitize_text_field(get_option('netgsm_netasistan_tokendate')) != "") {
                            if (strtotime(get_option('netgsm_netasistan_tokendate')) > strtotime(date('d-m-Y H:i:s'))) {
                                $tokenvalue = sanitize_text_field(get_option('netgsm_netasistan_token'));
                            } else {
                                $netasistan_token = $netgsm->netasistan_yenitoken(sanitize_text_field(get_option('netgsm_netasistan_appkey')), sanitize_text_field(get_option('netgsm_netasistan_userkey')));
                                $token = json_decode($netasistan_token['body'], true);
                                update_option('netgsm_netasistan_token', $token['data']['access_token'], false);
                                update_option('netgsm_netasistan_tokendate', $token['data']['expired_at'], false);
                                $tokenvalue = $token['data']['access_token'];
                            }
                        } else {
                            $netasistan_token = $netgsm->netasistan_yenitoken(sanitize_text_field(get_option('netgsm_netasistan_appkey')), sanitize_text_field(get_option('netgsm_netasistan_userkey')));
                            $token = json_decode($netasistan_token['body'], true);
                            update_option('netgsm_netasistan_token', $token['data']['access_token']);
                            update_option('netgsm_netasistan_tokendate', $token['data']['expired_at']);
                            $tokenvalue = $token['data']['access_token'];
                        }
                        if (isset($tokenvalue)) {
                            $netasistan_etiketler = sanitize_text_field(get_option('netgsm_netasistan_etiket'));
                            $netasistan_etiketler = explode(",", $netasistan_etiketler);
                            $netgsm = new Netgsmsms(sanitize_text_field(get_option("netgsm_user")), sanitize_text_field(get_option("netgsm_pass")), sanitize_text_field(get_option('netgsm_input_smstitle')), sanitize_text_field(get_option("netgsm_trChar")));
                            $json = $netgsm->netasistan_ticket(sanitize_text_field($_POST['netasistan_name']), sanitize_text_field($_POST['netasistan_lastname']), sanitize_text_field($replace->netgsm_spaceTrim(netasistan_phonecontrol($_POST['netasistan_number']))), sanitize_text_field($_POST['netasistan_email']), wp_unslash($_POST['netasistan_header']), wp_unslash(sanitize_text_field($_POST['netasistan_content'])), $netasistan_etiketler, $tokenvalue);
                            echo esc_html($json['body']);
                        } else {
                            $json = array(
                                'code' => '0',
                                'mesaj' => 'Kayıt oluşturulamadı.'
                            );
                            echo json_encode($json);
                        }
                    } else {
                        $json = array(
                            'code' => '0',
                            'mesaj' => 'Kayıt oluşturulamadı.'
                        );
                        echo json_encode($json);
                    }
                } else {
                    $json = array(
                        'code' => '0',
                        'mesaj' => 'Kayıt oluşturulamadı.'
                    );
                    echo json_encode($json);
                }
                wp_die();
            }

            function netgsm_newcustomer_control()
            {
                $newuser1       = esc_html(get_option("netgsm_newuser_to_admin_control"));
                $newuser2       = esc_html(get_option("netgsm_newuser_to_customer_control"));
                $newuser3       = esc_html(get_option("netgsm_rehber_control"));
                $newuser4       = esc_html(get_option("netgsm_tf2_auth_register_control"));
                $newuser5       = esc_html(get_option("netgsm_iys_check_control"));
                $control        = 0;
                if (isset($newuser1) && !empty($newuser1) && $newuser1 == 1) {
                    $control = 1;
                } elseif (isset($newuser2) && !empty($newuser2) && $newuser2 == 1) {
                    $control = 2;
                } elseif (isset($newuser3) && !empty($newuser3) && $newuser3 == 1) {
                    $control = 3;
                } elseif (isset($newuser4) && !empty($newuser4) && $newuser4 == 1) {
                    $control = 4;
                } elseif (isset($newuser5) && !empty($newuser5) && $newuser5 == 1) {
                    $control = 5;
                }
                return $control;
            }

            add_action('woocommerce_register_form', 'netgsm_custom_register_form');
            function netgsm_custom_register_form()
            {
                $netgsm_status  = esc_html(get_option("netgsm_status"));
                $netgsm_phonenumber_zero  = esc_html(get_option("netgsm_phonenumber_zero1"));
                $control        = netgsm_newcustomer_control();
                $otpregister_control = esc_html(get_option("netgsm_tf2_auth_register_control"));
                if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1 && ($control != 0 || $otpregister_control == 1)) {
                ?>
                <?php
                    // Ayar acikken (sadece telefon iste) ad/soyad alanlari hic gosterilmez
                    $name_optional = esc_html(get_option('netgsm_tf2_name_optional'));
                    if ($name_optional != 1) {
                ?>
                <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
                <label for="first_name"><?php esc_html_e('Adınız', 'mydomain') ?><span
                    class="required">*</span><br />
                <input type="text" name="first_name" id="first_name" class="input-text form-control"
                    value="<?php echo esc_html_e(@$_POST['first_name']) ?>" required /></label>
                </p>
                <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
                 <label for="last_name"><?php esc_html_e('Soyadınız', 'mydomain') ?><span
                    class="required">*</span><br />
                <input type="text" name="last_name" id="last_name" class="input-text form-control"
                    value="<?php echo esc_html_e(@$_POST['last_name']) ?>" required /></label>
                </p>
                <?php } ?>
                <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
                <label for="billing_phone"><?php esc_html_e('Cep Telefonu', 'mydomain') ?><span
                    class="required">*</span><br />
                <input type="tel" name="billing_phone" id="billing_phone" class="input-text form-control"
                    value="<?php if ($netgsm_phonenumber_zero == 1) {
                                echo '0';
                            } ?><?php echo esc_html_e(@$_POST['billing_phone']) ?>" required />
                <?php
                    $netgsm_status  = esc_html(get_option("netgsm_status"));
                    if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1) {

                        if ($otpregister_control == 1) {
                ?>
                        <?php netgsm_turnstile_widget('netgsm-ts-register'); ?>
                        <input type="button" name="sendCode" id="sendCode" class="input-text" onclick="sendtf2Code(jQuery('#billing_phone').val());"
                            value="Doğrulama kodu gönder" />
                <?php
                        }
                    }
                ?>

                </label>
                </p>
                <?php
                    $netgsm_status  = esc_html(get_option("netgsm_status"));
                    if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1) {
                        $otpregister_control = esc_html(get_option("netgsm_tf2_auth_register_control"));
                        if ($otpregister_control == 1) {
                ?>
                <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
                    <label for="tf2Code"><?php esc_html_e('Doğrulama Kodu:', 'mydomain') ?><span
                            class="required">*</span><br />
                        <input type="text" name="tf2Code" id="tf2Code" class="input-text form-control"
                            value="" required />
                        <label for=""><i><small id="tf2Codealert"></small></i></label>
                    </label>

                </p>
                <?php
                        }

                        $iys_status = esc_html(get_option("netgsm_iys_check_control"));
                        if ($iys_status == 1) {
                ?>
                <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
                    <input type="checkbox" name="netgsm_iys" id="netgsm_iys" value="1" /> <?php echo esc_html(get_option("netgsm_iys_check_text")); ?>

                </p>
                <?php
                        }
                    }
                }
            }

            add_action('woocommerce_register_form', 'netgsm_ajaxRegister');
            function netgsm_ajaxRegister()
            {
                $netgsm_phonenumber_zero  = esc_html(get_option("netgsm_phonenumber_zero1"));
    ?>
    <script type="text/javascript">
        function sendtf2Code(phone) {
            var firstname = jQuery('#first_name').val();
            var lastname = jQuery('#last_name').val();
            var email = jQuery("input[name*='email']").val();

            var error = '';
            <?php if (esc_html(get_option('netgsm_tf2_name_optional')) != 1) { ?>
            if (firstname == '') {
                error += '> İsim girilmedi.\n';
            }
            if (lastname == '') {
                error += '> Soyisim girilmedi.\n';
            }
            if (email == '') {
                error += '> E-mail adresi girilmedi.\n';
            }
            <?php } ?>
            if (phone == '') {
                error += '> Telefon numarası girilmedi.\n';
            }

            <?php
                if ($netgsm_phonenumber_zero == 1) {
            ?>
                if (phone.slice(0, 1) != '0') {
                    error += '> Telefon numarası 0 ile başlamalıdır.\n';
                }
            <?php
                }
            ?>

            if (error != '') {
                alert('Aşağıdaki hatalar alındı : \n\n' + error);
                return false;
            }

            // Cloudflare Turnstile (istege bagli): acik degilse netgsmTurnstile tanimli olmaz
            var tsToken = '';
            if (window.netgsmTurnstile) {
                tsToken = netgsmTurnstile.check('netgsm-ts-register');
                if (tsToken === false) {
                    return false;
                }
            }

            var data = {
                'action': 'netgsm_sendtf2SMS',
                '_wpnonce': '<?php echo esc_js(wp_create_nonce('netgsm_sendtf2SMS')); ?>',
                'cf-turnstile-response': tsToken,
                'phone': phone,
                'first_name': firstname,
                'last_name': lastname,
                'email': email
            };

            jQuery.post(ajaxurl, data, function(response) {
                // Turnstile token'i tek kullanimlik; her yanittan sonra yenilenmeli
                if (window.netgsmTurnstile) {
                    netgsmTurnstile.reset('netgsm-ts-register');
                }
                var endChar = response.substring(response.length - 1);
                if (endChar == '0') {
                    response = response.substring(0, (response.length - 1));
                }
                var obje = JSON.parse(response);
                if (obje.status == 'success') {
                    alert('Lütfen ' + obje.phone + ' numaralı telefonunuza gelen güvenlik kodunu giriniz.');
                    jQuery('#tf2Codealert').html('*Lütfen ' + obje.phone + ' numaralı telefonunuza gelen ' + obje.refno + ' referans numaralı güvenlik kodunu giriniz.');
                    document.getElementById("tf2Code").focus();
                    jQuery('#sendCode').prop('disabled', true);
                } else {
                    if (obje.status == 'error' && obje.state == 1) {
                        alert(obje.data + ' Lütfen site yöneticisi ile iletişime geçin.');
                    } else if (obje.status == 'error' && obje.state == 2) {
                        alert(obje.data);
                    } else if (obje.status == 'error' && obje.state == 4) {
                        alert(obje.data);
                    } else if (obje.status == 'error' && obje.state == 5) {
                        alert(obje.data);
                    } else if (obje.status == 'error' && obje.state == 6) {
                        alert(obje.data);
                    } else {
                        alert('Bilinmeyen bir hata oluştu. GSM numarası girdiğinize emin olun. Sorunun devam etmesi halinde lütfen site yöneticisi ile iletişime geçin.');
                    }
                }
            });
        }
    </script>
    <?php
            }

            add_action('wp_ajax_netgsm_sendtf2SMS', 'netgsm_sendtf2SMS');
            function netgsm_sendtf2SMS()
            {
                // Istek kayit/odeme formundan gelmiyorsa reddet (guvenlik raporu Bulgu 1)
                if (!check_ajax_referer('netgsm_sendtf2SMS', '_wpnonce', false)) {
                    echo json_encode(['status' => 'error', 'state' => '6', 'data' => 'Oturum süresi doldu. Lütfen sayfayı yenileyip tekrar deneyin.']);
                    die;
                }

                // Baska bir captcha kullanan siteler kendi kontrollerini baglayabilir:
                // add_filter('netgsm_otp_send_allowed', function ($allowed) { return $allowed && benim_captcha_gecti(); });
                if (!apply_filters('netgsm_otp_send_allowed', true)) {
                    echo json_encode(['status' => 'error', 'state' => '6', 'data' => 'Güvenlik doğrulaması başarısız oldu. Lütfen doğrulamayı tamamlayıp tekrar deneyin.']);
                    die;
                }

                // Cloudflare Turnstile (istege bagli): aciksa SMS gondermeden once bot dogrulamasi
                if (netgsm_turnstile_enabled()) {
                    $turnstile_token = isset($_POST['cf-turnstile-response']) ? sanitize_text_field(wp_unslash($_POST['cf-turnstile-response'])) : '';
                    if (!netgsm_turnstile_verify($turnstile_token)) {
                        echo json_encode(['status' => 'error', 'state' => '6', 'data' => 'Güvenlik doğrulaması başarısız oldu. Lütfen doğrulamayı tamamlayıp tekrar deneyin.']);
                        die;
                    }
                }

                // 6 haneli, kriptografik olarak guvenli kod (guvenlik raporu Bulgu 4)
                $authKey = random_int(100000, 999999);
                $refno = substr(md5(uniqid()), 0, 5);
                $phone = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
                $replace = new ReplaceFunction();
                // Kapıda ödeme ise is_cod true yap. Register işleminde false olacak
                $is_cod = isset($_POST['type']) && sanitize_text_field($_POST['type']) == 'cod' ? true : false;

                // "Kayitli numara" kontrolu kayit dogrulamasina tasindi (netgsm_custom_registration_errors):
                // kod gonderilmeden yapilinca numaranin sitede kayitli olup olmadigi herkese sizdiriliyordu (guvenlik raporu Bulgu 7).

                $netgsm_status  = esc_html(get_option("netgsm_status"));
                if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1) {
                    if ($phone != '' && in_array(strlen($phone), [10, 11])) {
                        if ($is_cod) {
                            $otpregister_control = esc_html(get_option('netgsm_tf2_cash_on_delivery_control'));
                        } else {
                            $otpregister_control = esc_html(get_option("netgsm_tf2_auth_register_control"));
                        }
                        if ($otpregister_control == 1) {
                            // IP basina ve site geneli gunluk OTP siniri (guvenlik raporu Bulgu 1)
                            $limit_error = netgsm_otp_rate_limit_error();
                            if ($limit_error !== '') {
                                echo json_encode(['status' => 'error', 'state' => '6', 'data' => $limit_error]);
                                die;
                            }
                            // Bu alanlar SMS metnine girer: temizlenir ve uzunlugu sinirlanir (guvenlik raporu Bulgu 10)
                            $first_name = netgsm_post_text('first_name', 30);
                            $last_name = netgsm_post_text('last_name', 30);
                            $email = netgsm_post_text('email', 60);

                            $code = get_post_meta(1, $phone . '_2fa', true);

                            date_default_timezone_set('Europe/Istanbul');
                            if ($code != '') {
                                $sendTime = get_post_meta(1, $phone . '_2fa_time', true);
                                $sendTime = strtotime($sendTime);
                                $now =  time();
                                $diff = $now - $sendTime;

                                if ($is_cod) {
                                    $savedDiff  = esc_html(get_option("netgsm_tf2_cash_on_delivery_diff"));
                                } else {
                                    $savedDiff  = esc_html(get_option("netgsm_tf2_auth_register_diff"));;
                                }
                                if ($savedDiff == '' || !is_numeric($savedDiff)) {
                                    $savedDiff = 180;
                                }

                                if ($diff > $savedDiff) {
                                    update_post_meta(1, $phone . '_2fa', $authKey);
                                    update_post_meta(1, $phone . '_2fa_time',  date('Y-m-d H:i:s', time()));
                                    update_post_meta(1, $phone . '_2fa_ref',  $refno);
                                    netgsm_otp_reset_attempts($phone);
                                } else {
                                    $savedRefNo = get_post_meta(1, $phone . '_2fa_ref', true);
                                    echo json_encode(['status' => 'error', 'state' => 4, 'data' => 'Daha önce ' . $phone . ' numarasına ' . $savedRefNo . ' referans numaralı doğrulama kodu gönderilmiş. Lütfen gönderilmiş güvenlik kodunu girininiz.Yeni dogrulama kodu icin  Gönderme zamanından : ' . date('d.m.Y H:i', $sendTime) . "   $savedDiff sn bekleyiniz ", 'phone' => $phone]);
                                    die;
                                }
                            } else {
                                add_post_meta(1, $phone . '_2fa', $authKey, '');
                                add_post_meta(1, $phone . '_2fa_time', date('Y-m-d H:i:s', time()));
                                add_post_meta(1, $phone . '_2fa_ref', $refno);
                                netgsm_otp_reset_attempts($phone);
                            }
                            if ($is_cod) {
                                $messageContent  = sanitize_textarea_field(wp_unslash(get_option("netgsm_tf2_cash_on_delivery_text")));
                            } else {
                                $messageContent  = sanitize_textarea_field(wp_unslash(get_option("netgsm_tf2_auth_register_text")));;
                            }
                            $messageContent = strip_tags($messageContent);
                            $data  = array(
                                'first_name' => $first_name,
                                'last_name' => $last_name,
                                'phone' => $phone,
                                'user_email' => $email,
                                'otpcode' => $authKey,
                                'refno' => $refno,
                                'message' =>  $messageContent
                            );
                            $message = $replace->netgsm_replace_twofactorauth_text($data);
                            $message = $replace->netgsm_replace_date($message);

                            $netgsm = $netgsm = new Netgsmsms(sanitize_text_field(get_option("netgsm_user")), sanitize_text_field(get_option("netgsm_pass")), sanitize_text_field(get_option('netgsm_input_smstitle')), sanitize_text_field(get_option("netgsm_trChar")));

                            $result = $netgsm->sendOTPSMS($phone, $message);

                            if ($result['kod'] == '00') {
                                netgsm_otp_rate_limit_record();
                                echo json_encode(['status' => 'success', 'data' => 'Doğrulama gönderildi.', 'phone' => $phone, 'refno' => $refno]);
                            } else {
                                update_post_meta(1, $phone . '_2fa_time',  '1970-01-01 12:12:12');
                                echo json_encode(['status' => 'error', 'state' => '1', 'data' => 'Doğrulama kodu gönderilemedi. ' . $result['mesaj'] ?? '']);
                            }
                        } else {
                            echo json_encode(['status' => 'error', 'state' => '3', 'data' => 'OTP kontrol açık değil.']);
                        }
                    } else {
                        echo json_encode(['status' => 'error', 'state' => '2', 'data' => 'Telefon numarası hatalı']);
                    }
                }
            }

            add_action('wp_enqueue_scripts', 'netgsm_admin_scripts');
            add_action('wp_ajax_nopriv_netgsm_sendtf2SMS', 'netgsm_sendtf2SMS');
            function netgsm_admin_scripts()
            {
                $netgsm_status = esc_html(get_option("netgsm_status"));
                if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1) {
                    $otpregister_control = esc_html(get_option("netgsm_tf2_auth_register_control"));
                    if ($otpregister_control == 1 || get_option('netgsm_asistan') == '1') {
                        // JavaScript dosyasını yükle
                        wp_enqueue_script('script', plugins_url('ajax.js', dirname(__FILE__) . '/lib/js/1/'), array('jquery'), '1.0', true);

                        // `ajaxurl` değişkenini tanımla
                        $inline_script = 'const ajaxurl = ' . json_encode(admin_url('admin-ajax.php')) . ';';
                        wp_add_inline_script('script', $inline_script, 'before');
                    }
                }
            }

            add_filter('woocommerce_process_registration_errors', 'netgsm_custom_registration_errors', 10, 1); //telefon numarası girilmemişse
            function netgsm_custom_registration_errors($validation_error)
            {
                if (isset($_POST['fname']) && isset($_POST['lname'])) {
                    return $validation_error;
                }

                $netgsm_status  = esc_html(get_option("netgsm_status"));
                $billing_phone = isset($_POST['billing_phone']) ? sanitize_text_field($_POST['billing_phone']) : '0';


                $first_name     =  !empty($_POST['first_name']) ? sanitize_text_field($_POST['first_name']) : '0';
                $last_name      = !empty($_POST['last_name']) ? sanitize_text_field($_POST['last_name']) : '0';
                $control        = netgsm_newcustomer_control();

                $netgsm_status  = esc_html(get_option("netgsm_status"));
                $otpstatus = false;
                if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1) {
                    $otpregister_control = esc_html(get_option("netgsm_tf2_auth_register_control"));
                    if ($otpregister_control == 1) {
                        $otpstatus = true;
                    }
                }

                // Ortak kurallarla dogrulama: bos/istenmemis/suresi dolmus kod reddi, 5 yanlista iptal (guvenlik raporu Bulgu 4); bkz includes/otp-verify.php
                $tf2Code    = '';
                $otp_result = 'ok';
                if ($otpstatus) {
                    $tf2Code    = isset($_POST['tf2Code']) ? sanitize_text_field(wp_unslash($_POST['tf2Code'])) : '';
                    $otp_result = netgsm_otp_check($billing_phone, $tf2Code, 'netgsm_tf2_auth_register_diff');
                }
                $netgsm_phonenumber_zero  = esc_html(get_option("netgsm_phonenumber_zero1"));
                $delete = true;
                if ($otp_result !== 'ok') {
                    $validation_error->add('tf2Code_error', '<strong></strong>' . netgsm_otp_error_message($otp_result));
                    $delete = false;
                } else {
                    if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1 && $control != 0 && $otpstatus ) {
                        // Ayar acikken (sadece telefon iste) ad/soyad sunucu tarafinda da zorunlu degildir
                        if (esc_html(get_option('netgsm_tf2_name_optional')) != 1) {
                            if (isset($first_name) && empty($first_name) || trim($first_name) == '') {
                                $validation_error->add('first_name_error', __('<strong></strong>Adınızı giriniz.', 'mydomain'));
                                $delete = false;
                            }
                            if (isset($last_name) && empty($last_name) || trim($last_name) == '') {
                                $validation_error->add('last_name_error', __('<strong></strong>Soyadınızı giriniz.', 'mydomain'));
                                $delete = false;
                            }
                        }
                        if (isset($billing_phone) && empty($billing_phone) || trim($billing_phone) == '') {
                            $validation_error->add('billing_phone_error', __('<strong></strong>Telefon numaranızı giriniz.', 'mydomain'));
                            $delete = false;
                        }
                        if ($netgsm_phonenumber_zero == 1) {
                            if (substr($billing_phone, 0, 1) != 0) {
                                $validation_error->add('billing_phone_error', __('<strong></strong>Telefon numaranızın başında sıfır olmalıdır.', 'mydomain'));
                                $delete = false;
                            }
                        }

                        // Kodun suresi artik netgsm_otp_check() icinde kontrol ediliyor
                    }
                    // Kayitli numara kontrolu kod dogrulandiktan sonra: mesaji sadece numaranin sahibi gorur (guvenlik raporu Bulgu 7)
                    if ($otpstatus && sanitize_text_field(get_option('netgsm_tf2_auth_register_phone_control')) == 1 && netgsm_phone_is_registered($billing_phone)) {
                        $replace = new ReplaceFunction();
                        $phone_warning_text = $replace->netgsm_replace_array(
                            array('[telefon_no]', '[ad]', '[soyad]', '[mail]'),
                            array(
                                'telefon_no' => $billing_phone,
                                'ad'         => netgsm_post_text('first_name', 30),
                                'soyad'      => netgsm_post_text('last_name', 30),
                                'mail'       => netgsm_post_text('email', 60),
                            ),
                            sanitize_text_field(get_option('netgsm_tf2_auth_register_phone_warning_text'))
                        );
                        if (trim((string) $phone_warning_text) === '') {
                            $phone_warning_text = 'Bu telefon numarası ile daha önce kayıt olunmuş.';
                        }
                        $validation_error->add('billing_phone_error', '<strong></strong>' . $phone_warning_text);
                        $delete = false;
                    }
                }
                if ($delete == true) {
                    netgsm_otp_invalidate($billing_phone);
                }

                return $validation_error;
            }

            add_action('woocommerce_created_customer', 'netgsm_newcustomer', 10, 3);
            function netgsm_newcustomer($customer_id)
            {

                $newuser1       = esc_html(get_option("netgsm_newuser_to_admin_control"));
                $newuser2       = esc_html(get_option("netgsm_newuser_to_customer_control"));
                $newuser3       = esc_html(get_option("netgsm_rehber_control"));
                $control        = netgsm_newcustomer_control();
                $billing_phone  = "";
                $billing_phone  = !empty($_POST['billing_phone']) ? sanitize_text_field($_POST['billing_phone']) : '0';
                $email = !empty($_POST['email']) ? sanitize_text_field($_POST['email']) : '-';


                if (isset($_POST['first_name'])) {
                    $first_name = !empty($_POST['first_name']) ? sanitize_text_field($_POST['first_name']) : '-';
                } else {
                    $first_name = !empty($_POST['billing_first_name']) ? sanitize_text_field($_POST['billing_first_name']) : '-';
                }

                if (isset($_POST['last_name'])) {
                    $last_name      = !empty($_POST['last_name']) ? sanitize_text_field($_POST['last_name']) : '-';
                } else {
                    $last_name      = !empty($_POST['billing_last_name']) ? sanitize_text_field($_POST['billing_last_name']) : '-';
                }

                $netgsm_status  = esc_html(get_option("netgsm_status"));
                $replace        = new ReplaceFunction();


                if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1 && $control != 0) {
                    update_user_meta($customer_id, 'billing_phone', $billing_phone);
                    update_user_meta($customer_id, 'first_name', $first_name);
                    update_user_meta($customer_id, 'last_name', $last_name);



                    if (get_option("netgsm_iys_check_control") == '1') {
                        add_user_meta($customer_id, 'netgsm_kvkk_check', sanitize_text_field($_POST['netgsm_iys']));

                        if (substr($billing_phone, 0, 1) == "0") {
                            $phone = "+9" . $billing_phone;
                        } else if (substr($billing_phone, 0, 2) == "90") {
                            $phone = "+" . $billing_phone;
                        } else if (substr($billing_phone, 0, 3) == "+90") {
                            $phone = $billing_phone;
                        } else {
                            $phone = "+90" . $billing_phone;
                        }

                        if ($_POST['netgsm_iys'] == 1 && (get_option('netgsm_brandcode_control')) == 1 && (get_option('netgsm_brandcode_text')) != '') {
                            $netgsm = new Netgsmsms(sanitize_text_field(get_option("netgsm_user")), sanitize_text_field(get_option("netgsm_pass")));
                            $recipient_type = sanitize_text_field(get_option('netgsm_recipient_type'));
                            date_default_timezone_set('Europe/Istanbul');

                            if (!empty(type_array())) {

                                if (sanitize_text_field(get_option('netgsm_recipient_type')) == "1") {
                                    $recipient_type = "BIREYSEL";
                                    $response = $response = $netgsm->iysadd(iys_phonecontrol($billing_phone), $email,  date('Y-m-d H:i:s'), sanitize_text_field(get_option('netgsm_brandcode_text')), $recipient_type, type_array());
                                } else if (sanitize_text_field(get_option('netgsm_recipient_type')) == "2") {
                                    $recipient_type = "TACIR";
                                    $response = $response = $netgsm->iysadd(iys_phonecontrol($billing_phone), $email, date('Y-m-d H:i:s'), sanitize_text_field(get_option('netgsm_brandcode_text')), $recipient_type, type_array());
                                } else {
                                    return;
                                }
                            }
                        }
                    }

                    $custom_settings_admin = netgsm_getCustomSetting('netgsm_newuser_to_admin_json', '_timecondition');
                    $custom_settings_customer = netgsm_getCustomSetting('netgsm_newuser_to_customer_json', '_timecondition');

                    /*if(empty($first_name)){
                update_user_meta($customer_id, 'first_name', sanitize_text_field($_POST['billing_first_name']), '');
                 }
                if (empty($last_name)){
                    update_user_meta($customer_id, 'last_name', sanitize_text_field($_POST['billing_last_name']), '');
                }*/
                    $userinfo       = get_userdata($customer_id);
                    if (isset($newuser1) && !empty($newuser1) && $newuser1 == 1) {   //admine mesaj
                        $phone      = esc_html(get_option('netgsm_newuser_to_admin_no'));
                        $messageContent         = sanitize_textarea_field(wp_unslash(get_option('netgsm_newuser_to_admin_text')));
                        $messageContent         = strip_tags($messageContent);
                        $data       = array(
                            'first_name' => $first_name,
                            'last_name' => $last_name,
                            'user_login' => $userinfo->user_login,
                            'phone' => $billing_phone,
                            'user_email' => $userinfo->user_email,
                            'message' => $messageContent
                        );
                        $message    = $replace->netgsm_replace_newuser_to_text($data);
                        $message = $replace->netgsm_replace_date($message);

                        netgsm_sendSMS_oneToMany($phone, $message, ['startDate' => $custom_settings_admin]);
                    }
                    if (isset($newuser2) && !empty($newuser2) && $newuser2 == 1) {   //müşteriye mesaj
                        $messageContent         = sanitize_textarea_field(wp_unslash(get_option('netgsm_newuser_to_customer_text')));
                        $messageContent         = strip_tags($messageContent);
                        $data       = array(
                            'first_name' => $first_name,
                            'last_name' => $last_name,
                            'user_login' => $userinfo->user_login,
                            'phone' => $billing_phone,
                            'user_email' => $userinfo->user_email,
                            'message' => $messageContent 
                        );
                        $message    = $replace->netgsm_replace_newuser_to_text($data);
                        $message = $replace->netgsm_replace_date($message);
                        netgsm_sendSMS_oneToMany($billing_phone, $message, ['startDate' => $custom_settings_customer]);
                    }
                }
            }

            add_action('lmfwc_event_post_order_license_keys', 'netgsm_new_licance', 10, 1);
            function netgsm_new_licance($id)
            {
                $netgsm_status = esc_html(get_option("netgsm_status"));
                $netgsm_licence_key_to_meta  = esc_html(get_option("netgsm_licence_key_to_meta"));
                if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1 && $netgsm_licence_key_to_meta == 1) {
                    $licences = [];
                    foreach ($id['licenses'] as $item) {
                        $licence = apply_filters('lmfwc_decrypt', $item->getLicenseKey());
                        array_push($licences, $licence);
                    }
                    $keys = implode(' , ', $licences);

                    add_post_meta($id['orderId'], '_licence_keys', $keys, '');
                }
            }

            //payment_complete ve thankyou kancalarının çalışmaması durumlarında özel kanca çalıştır(ayarlanmalı.)
            $netgsm_new_order_custom_action = netgsm_getCustomSetting('netgsm_neworder_to_admin_json', '_otherAction');

            if ($netgsm_new_order_custom_action != '') {
                add_action($netgsm_new_order_custom_action, 'netgsm_new_order_custom_action', 10, 3);
            } else {
                add_action('woocommerce_payment_complete', 'netgsm_new_order_send_sms', 10, 1);   //yeni siparişte sms gönder
                add_action('woocommerce_thankyou', 'netgsm_new_order_send_sms', 10, 1);   //yeni siparişte sms gönder
            }
            function netgsm_new_order_custom_action($order_id, $data, $order)
            {
                netgsm_new_order_send_sms($order_id);
            }

            add_action('wp_insert_post', 'netgsm_new_order_admin_panel', 10, 1);
            function netgsm_new_order_admin_panel($post_id)
            {
                if (function_exists('wc_get_order')) {
                    $order = wc_get_order($post_id);
                    if (method_exists((object)$order, 'get_billing_phone') && $order->get_billing_phone() != '') {
                        $custom_settings_admin = netgsm_getCustomSetting('netgsm_neworder_to_admin_json', '_addOrderAdminPanel');
                        $custom_settings_customer = netgsm_getCustomSetting('netgsm_neworder_to_customer_json', '_addOrderAdminPanel');
                        if ($custom_settings_admin == 1) {
                            netgsm_new_order_send_sms($post_id, 1);
                        }
                        if ($custom_settings_customer == 1) {
                            netgsm_new_order_send_sms($post_id, 2);
                        }
                    }
                }
            }

            function netgsm_new_order_send_sms($order_id, $adminpanel = 0)
            {
                if (get_post_meta($order_id, '_new_order_netgsm', true) && $adminpanel == 0) {   // eğer daha önce bu sipariş zaten oluşmuşsa bu fonksiyon dursun
                    return; // sipariş zaten alınmış.
                }
                add_post_meta($order_id, '_new_order_netgsm', 'yes', '');


                if (function_exists('wc_get_order')) {
                    $order2 = wc_get_order($order_id);
                    $items = $order2->get_items();

                    $products_info = "";
                    $products_info_kdv = "";
                    $prouducts_name = "";
                    foreach ($items as $item) {
                        $products_info .= $item->get_name() . "(" . $item->get_subtotal() . 'TLx' . $item->get_quantity() . "), ";
                    }
                    foreach ($items as $item) {
                        if ($item->get_subtotal_tax() == "0") {
                            $products_info_kdv .= $item->get_name() . "(" . $item->get_subtotal() . 'TLx' . $item->get_quantity() . "), ";
                        } else {
                            $products_info_kdv .= $item->get_name() . "(" . $item->get_subtotal() . 'TL+KDV x' . $item->get_quantity() . "), ";
                        }
                    }
                    foreach ($items as $item) {
                        $prouducts_name .= $item->get_name();
                    }
                    $products_info = rtrim($products_info, ' ,');
                    $products_info_kdv = rtrim($products_info_kdv, ' ,');
                    $prouducts_name = rtrim($prouducts_name, ' ,');
                } else {
                    $products_info = "";
                    $prouducts_name = "";
                    $products_info_kdv = "";
                }

                $neworder1       = esc_html(get_option("netgsm_neworder_to_admin_control"));
                $neworder2       = esc_html(get_option("netgsm_neworder_to_customer_control"));
                $control         = netgsm_neworder_control();
                $netgsm_status   = esc_html(get_option("netgsm_status"));
                $order           = new WC_Order($order_id);
                $order = wc_get_order($order_id);

                if (class_exists('WooCommerce')) {
                    global $woocommerce;
                    $wc_version = isset($woocommerce->version) ? $woocommerce->version : null;
                } else {
                    $wc_version = null;
                }

                if ($wc_version && version_compare($wc_version, '3.0', '>=')) {
                    $user_id = $order ? $order->get_customer_id() : null; // WooCommerce 3.0 ve sonrası
                } else {
                    $user_id = $order && property_exists($order, 'customer_id') ? $order->customer_id : null; // WooCommerce 2.x ve öncesi
                }
                $userinfo = $user_id ? get_userdata($user_id) : false;

                if ($userinfo) {
                    $user_login = $userinfo->user_login;
                } else {
                    $user_login = ''; // Hata olmaması için varsayılan değer atanıyor
                }
                $userinfo        = get_userdata($user_id);
                $replace         = new ReplaceFunction();
                $custom_settings_admin = netgsm_getCustomSetting('netgsm_neworder_to_admin_json', '_timecondition');
                $custom_settings_customer = netgsm_getCustomSetting('netgsm_neworder_to_customer_json', '_timecondition');
                $custom_settings_customer_private_phone_key = netgsm_getCustomSetting('netgsm_neworder_to_customer_json', '_custom_phone_key');



                if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1 && $control != 0) {
                    if (isset($neworder1) && !empty($neworder1) && $neworder1 == 1 && (in_array($adminpanel, [0, 1]))) {   //admine mesaj
                        $phone      = esc_html(get_option('netgsm_neworder_to_admin_no'));
                        $username = explode('@', $order->billing_email);
                        $messageContent         = sanitize_textarea_field(wp_unslash(get_option('netgsm_neworder_to_admin_text')));
                        $messageContent         = strip_tags($messageContent);

                        $data   = array(
                            'order_id' => $order_id,
                            'total' => $order->total,
                            'first_name' => $order->billing_first_name,
                            'last_name' => $order->billing_last_name,
                            'user_login' => $user_login,
                            'phone' => $order->billing_phone,
                            'user_email' => $order->billing_email,
                            'items' => $products_info,
                            'items_kdv' => $products_info_kdv,
                            'items_name' => $prouducts_name,
                            'message' => $messageContent,
                        );
                        $message = $replace->netgsm_replace_neworder_to_text($data);
                        $message = $replace->netgsm_replace_order_meta_datas($order, $message);
                        $metadatas = get_post_meta($order_id);
                        $message = $replace->netgsm_replace_order_meta_datas2($metadatas, $message);
                        $message = $replace->netgsm_replace_order_add_datas($order, $message, 'data', '[data:');
                        $message = $replace->netgsm_replace_date($message);
                        netgsm_sendSMS_oneToMany($phone, $message, ['startDate' => $custom_settings_admin]);
                    }

                    if (isset($neworder2) && !empty($neworder2) && $neworder2 == 1  && (in_array($adminpanel, [0, 2]))) {   //müşteriye mesaj
                        $order = wc_get_order($order_id);



                        $phone_key = 'billing_phone';
                        if ($custom_settings_customer_private_phone_key != '') {
                            $phone_key = $custom_settings_customer_private_phone_key;
                        }
                        $sendsmsphone = '';
                        if (isset($order->{$phone_key})) {
                            $sendsmsphone = $order->{$phone_key};
                        }
                        if ($sendsmsphone == '' || !is_numeric($sendsmsphone)) {
                            $sendsmsphone = $order->billing_phone;
                        }
                        $messageContent         = sanitize_textarea_field(wp_unslash(get_option('netgsm_neworder_to_customer_text')));
                        $messageContent         = strip_tags($messageContent);
                        $data   = array(
                            'order_id' => $order_id,
                            'total' => $order->total,
                            'first_name' => $order->billing_first_name,
                            'last_name' => $order->billing_last_name,
                            'user_login' => $userinfo->user_login,
                            'phone' => $sendsmsphone,
                            'user_email' => $order->billing_email,
                            'items' => $products_info,
                            'items_kdv' => $products_info_kdv,
                            'items_name' => $prouducts_name,
                            'message' =>  $messageContent
                        );
                        $message    = $replace->netgsm_replace_neworder_to_text($data);
                        $message = $replace->netgsm_replace_order_meta_datas($order, $message);
                        $metadatas = get_post_meta($order_id);
                        $message = $replace->netgsm_replace_order_meta_datas2($metadatas, $message);
                        $message = $replace->netgsm_replace_order_add_datas($order, $message, 'data', '[data:');
                        $message = $replace->netgsm_replace_date($message);
                        netgsm_sendSMS_oneToMany($sendsmsphone, $message, ['startDate' => $custom_settings_customer]);
                    }
                }
            }

            //120---            cancelled---            completed
            function netgsm_order_status_changed($this_get_id, $this_status_transition_from, $this_status_transition_to, $instance)
            {
                netgsm_order_status_changed_sendSMS($this_get_id, 'netgsm_order_status_text_wc-' . $this_status_transition_to, $this_status_transition_to);
            };
            add_action('woocommerce_order_status_changed', 'netgsm_order_status_changed', 10, 4);

            add_action('woocommerce_order_status_cancelled', 'netgsm_order_status_cancelled');
            function netgsm_order_status_cancelled($order_id)
            {
                $control         = esc_html(get_option("netgsm_order_refund_to_admin_control"));
                $message         = sanitize_textarea_field(wp_unslash(get_option('netgsm_order_refund_to_admin_text')));
                $message         = strip_tags($message);
                $phones          = esc_html(get_option("netgsm_order_refund_to_admin_no"));
                $netgsm_status   = esc_html(get_option("netgsm_status"));
                $replace         = new ReplaceFunction();
                if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1) {
                    if (isset($control) && !empty($control) && $control == 1) {
                        if (isset($message) && !empty($message)) {
                            $custom_settings_cancelled_timecondition = netgsm_getCustomSetting('netgsm_order_refund_to_admin_json', '_timecondition');

                            $order           = new WC_Order($order_id);
                            $userinfo        = get_userdata($order->customer_id);
                            $data       = array(
                                'order_id' => $order_id,
                                'first_name' => $userinfo->first_name,
                                'last_name' => $userinfo->last_name,
                                'user_login' => $userinfo->user_login,
                                'phone' => $order->billing_phone,
                                'user_email' => $userinfo->user_email,
                                'message' => $message,
                                'siparis_tutar' => $order->get_total(),
                                'trackingCompany' => '',
                                'trackingCode' => ''
                            );
                            $message    = $replace->netgsm_replace_order_status_changes($data);
                            $message = $replace->netgsm_replace_order_meta_datas($order, $message);
                            $metadatas = get_post_meta($order_id);
                            $message = $replace->netgsm_replace_order_meta_datas2($metadatas, $message);
                            $message = $replace->netgsm_replace_date($message);
                            netgsm_sendSMS_oneToMany($phones, $message, ['startDate' => $custom_settings_cancelled_timecondition]);
                        }
                    }
                }
                // netgsm_order_status_changed_sendSMS($order_id, 'netgsm_order_status_text_wc-cancelled');
            }


            function netgsm_sendSMS_oneToMany($phone, $message, $settings = [])
            {
                $replace = new ReplaceFunction();
                $json = array();
                if (isset($phone) && isset($message) && !empty($phone) && !empty($message)) {
                    $netgsm = $netgsm = new Netgsmsms(sanitize_text_field(get_option("netgsm_user")), sanitize_text_field(get_option("netgsm_pass")), sanitize_text_field(get_option('netgsm_input_smstitle')), sanitize_text_field(get_option("netgsm_trChar")));
                    if (isset($settings['startDate']) && $settings['startDate'] != '' && is_numeric(intval($settings['startDate']))) {
                        $netgsm->setStartDate(date('Y-m-d H:i', current_time('timestamp') + ($settings['startDate'] * 60)));
                    }
                    $json = $netgsm->sendSMS($replace->netgsm_spaceTrim($phone), $message);
                } else {
                    $json['durum'] = '0';
                    $json['mesaj'] = 'Sms gönderimi başarısız.';
                }
                return json_encode($json);
            }

            function netgsm_neworder_control()
            {
                $neworder1       = esc_html(get_option("netgsm_neworder_to_admin_control"));
                $neworder2       = esc_html(get_option("netgsm_neworder_to_customer_control"));
                $control         = 0;
                if (isset($neworder1) && !empty($neworder1) && $neworder1 == 1) {
                    $control = 1;
                } elseif (isset($neworder2) && !empty($neworder2) && $neworder2 == 1) {
                    $control = 2;
                }
                return $control;
            }



            function netgsm_order_status_changed_sendSMS($order_id, $text, $this_status_transition_to)
            {
                $control         = esc_html(get_option("netgsm_orderstatus_change_customer_control"));
                $message         = sanitize_textarea_field(wp_unslash(get_option($text)));
                $message         = strip_tags($message);
                $netgsm_status   = esc_html(get_option("netgsm_status"));
                $replace         = new ReplaceFunction();


                if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1) {
                    if (isset($control) && !empty($control) && $control == 1) {
                        if (isset($message) && !empty($message)) {
                            $order           = new WC_Order($order_id);
                            $orderPrice = $order->get_total();
                            $userinfo        = get_userdata($order->customer_id);
                            $trackingInfo    = $replace->netgsm_get_tracking_info($order);
                            $trackingCompany = $trackingInfo['company'];
                            $trackingCode    = $trackingInfo['code'];
                            if ((isset($userinfo->user_login) && $userinfo->user_login != '')) {
                                $user_login = $userinfo->user_login;
                            } else if(!empty($order->shipping_first_name)) {
                                $user_login = $order->shipping_first_name . ' '. $order->shipping_last_name;
                            } else {
                                $user_login = $order->billing_first_name . ' ' . $order->billing_last_name;
                            }


                            $custom_settings_changed_timecondition = netgsm_getCustomSetting('netgsm_order_status_text_wc-' . $this_status_transition_to . '_json', '_timecondition');
                            $custom_settings_customer_private_phone_key = netgsm_getCustomSetting('netgsm_order_status_text_wc-' . $this_status_transition_to . '_json', '_custom_phone_key');

                            $phone_key = 'billing_phone';
                            if ($custom_settings_customer_private_phone_key != '') {
                                $phone_key = $custom_settings_customer_private_phone_key;
                            }
                            $sendsmsphone = '';
                            if (isset($order->{$phone_key})) {
                                $sendsmsphone = $order->{$phone_key};
                            }
                            if ($sendsmsphone == '' || !is_numeric($sendsmsphone)) {
                                $sendsmsphone = $order->billing_phone;
                            }

                            $data       = array(
                                'order_id' => $order_id,
                                
                                'first_name' => !empty($order->shipping_first_name) ? $order->shipping_first_name : $order->billing_first_name,
                                'last_name' => !empty($order->shipping_last_name) ? $order->shipping_last_name : $order->billing_last_name,
                                'user_login' => $user_login,
                                'phone' => $sendsmsphone,
                                'user_email' => $order->billing_email,
                                'message' => $message,
                                'siparis_tutar' => $orderPrice,
                                'trackingCompany' => $replace->netgsm_replace_shipping_company($trackingCompany),
                                'trackingCode' => $trackingCode
                            );
                            $message    = $replace->netgsm_replace_order_status_changes($data);
                            $message = $replace->netgsm_replace_order_meta_datas($order, $message);
                            $metadatas = get_post_meta($order_id);
                            $message = $replace->netgsm_replace_order_meta_datas2($metadatas, $message);
                            $message = $replace->netgsm_replace_order_add_datas($order, $message, 'data', '[data:');
                            $message = $replace->netgsm_replace_date($message);
                            netgsm_sendSMS_oneToMany($sendsmsphone, $message, ['startDate' => $custom_settings_changed_timecondition]);
                        }
                    }
                }
            }

            add_action('woocommerce_new_order_note_data', 'netgsm_new_order_note_data', 10, 2);
            function netgsm_new_order_note_data($args, $args2)
            {
                //type 0  == note1 = Özel Not -- netgsm_newnote1_to_customer_control -- netgsm_newnote1_to_customer_text
                //type  1 == note2 = Müşteriye not --

                $order_id = $args['comment_post_ID'];
                $type = $args2['is_customer_note'];

                $note = $args['comment_content'];

                $status_note1 = esc_html(get_option("netgsm_newnote1_to_customer_control"));
                $status_note2 = esc_html(get_option("netgsm_newnote2_to_customer_control"));

                if (!empty($status_note1) && $status_note1 == 1 && $type == 0) {   //özel sms
                    $customermessage = esc_html(get_option("netgsm_newnote1_to_customer_text"));
                    $options = 'netgsm_newnote1_to_customer_json';
                    netgsm_new_order_note_sendSMS($order_id, $type, $note, $customermessage, $options);
                }

                if (!empty($status_note2) && $status_note2 == 1 && $type == 1) { //müşteriye sms
                    $customermessage = esc_html(get_option("netgsm_newnote2_to_customer_text"));
                    $options = 'netgsm_newnote2_to_customer_json';
                    netgsm_new_order_note_sendSMS($order_id, $type, $note, $customermessage, $options);
                }
                return $args;
            }


            function netgsm_new_order_note_sendSMS($order_id, $note_type, $note, $customermessage, $optionskey)
            {
                $netgsm_status   = esc_html(get_option("netgsm_status"));
                $replace         = new ReplaceFunction();
                if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1) {
                    if (isset($customermessage) && !empty($customermessage)) {
                        $customermessage = sanitize_textarea_field(wp_unslash($customermessage));
                        $customermessage = strip_tags($customermessage);
                        $order           = new WC_Order($order_id);
                        $userinfo        = get_userdata($order->customer_id);

                        if ((isset($userinfo->user_login) && $userinfo->user_login != '')) {
                            $user_login = $userinfo->user_login;
                        } else {
                            $user_login = $order->shipping_first_name . $order->shipping_last_name;
                        }

                        $custom_settings_changed_timecondition = netgsm_getCustomSetting($optionskey, '_timecondition');
                        $custom_settings_customer_private_phone_key = netgsm_getCustomSetting($optionskey, '_custom_phone_key');

                        $phone_key = 'billing_phone';
                        if ($custom_settings_customer_private_phone_key != '') {
                            $phone_key = $custom_settings_customer_private_phone_key;
                        }
                        $sendsmsphone = '';
                        if (isset($order->{$phone_key})) {
                            $sendsmsphone = $order->{$phone_key};
                        }
                        if ($sendsmsphone == '' || !is_numeric($sendsmsphone)) {
                            $sendsmsphone = $order->billing_phone;
                        }

                        $data       = array(
                            'order_id' => $order_id,
                            'first_name' => $order->billing_first_name,
                            'last_name' => $order->billing_last_name,
                            'user_login' => $user_login,
                            'phone' => $sendsmsphone,
                            'user_email' => $order->billing_email,
                            'note' => $note,
                            'message' => $customermessage,
                            'total' => $order->total
                        );
                        $message    = $replace->netgsm_replace_add_note($data);
                        $message = $replace->netgsm_replace_date($message);
                        netgsm_sendSMS_oneToMany($sendsmsphone, $message, ['startDate' => $custom_settings_changed_timecondition]);
                    }
                }
            }



        /*
             
            // WAITLIST STOK İŞLEMLERİ START
            
         
            // Normal ürünlerin stok değişimini dinleyerek stoğa girmesi durumunda waitlist listesine SMS gönderir.
          
            function netgsm_product_set_stock($product)
            {
                netgsm_set_stock_trigger($product);
            };
            add_action('woocommerce_product_set_stock', 'netgsm_product_set_stock', 10, 1);

       
           // Varyasyonlu ürünlerin stok değişimini dinleyerek stoğa girmesi durumunda waitlist listesine SMS gönderir.
  
            function netgsm_product_set_stock_variation($product)
            {
                netgsm_set_stock_trigger($product);
            }
            add_action('woocommerce_variation_set_stock', 'netgsm_product_set_stock_variation', 10, 1);

   
           // Stok değişikliğini dinleyerek bekleme listesine sms gönderimini tetikleyecek fonksiyon
    
            function netgsm_set_stock_trigger($product)
            {
                $productId  = $product->get_data()['id'];
                // $limit = wc_get_low_stock_amount( $product );
                // $new_stock = $product->get_changes()['stock_quantity'];
                // $old_stock = $product->get_data()['stock_quantity'];

                if (isset($product->get_changes()['stock_status']) && $product->get_changes()['stock_status'] == 'instock') {
                    if (class_exists('Pie_WCWL_Waitlist')) {
                        $waitlist = new Pie_WCWL_Waitlist($product);
                        $users = $waitlist->waitlist;
                        foreach ($users as $customerId => $date) {
                            netgsm_waitlist_send_sms($customerId, $productId);
                        }
                    }
                }
            }

     
            // waitlist listesine mail gönderildiğinde SMS de gönderir.
   
            function netgsm_waitlist_push($customerId, $productId)
            {
                netgsm_waitlist_send_sms($customerId, $productId);
            }
            add_action('wcwl_mailout_send_email', 'netgsm_waitlist_push', 10, 2);

       
            // Bekleme listelerine SMS gönderimi sağlayan fonksiyondur.
 
            function netgsm_waitlist_send_sms($customerId, $productId)
            {
                $control         = esc_html(get_option("netgsm_product_waitlist1_control"));
                $message         = esc_html(get_option("netgsm_product_waitlist1_text"));;
                $netgsm_status   = esc_html(get_option("netgsm_status"));
                $replace         = new ReplaceFunction();
                $product =  wc_get_product($productId);
                if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1) {
                    if (isset($control) && !empty($control) && $control == 1) {
                        if (isset($message) && !empty($message)) {
                            $customer = new WC_Customer($customerId);
                            $product =  wc_get_product($productId);


                            $custom_settings_changed_timecondition = netgsm_getCustomSetting('netgsm_product_waitlist1_json', '_timecondition');
                            $custom_settings_customer_private_phone_key = netgsm_getCustomSetting('netgsm_product_waitlist1_json', '_custom_phone_key');

                            $phone_key = 'billing_phone';
                            if ($custom_settings_customer_private_phone_key != '') {
                                $phone_key = $custom_settings_customer_private_phone_key;
                            }

                            $sendsmsphone = '';
                            if ($customer->{$phone_key} != '') {
                                $sendsmsphone = $customer->{$phone_key};
                            }

                            if ($sendsmsphone == '' || !is_numeric($sendsmsphone)) {
                                $sendsmsphone = $customer->billing_phone;
                            }

                            $newVar = [];
                            $oldVar = [];
                            array_push($oldVar, '[uye_adi]');
                            array_push($oldVar, '[uye_soyadi]');
                            array_push($oldVar, '[uye_telefonu]');
                            array_push($oldVar, '[uye_epostasi]');
                            array_push($oldVar, '[kullanici_adi]');
                            array_push($oldVar, '[urun_kodu]');
                            array_push($oldVar, '[urun_adi]');
                            array_push($oldVar, '[stok_miktari]');

                            $newVar['uye_adi'] = sanitize_text_field($customer->first_name);
                            $newVar['uye_soyadi'] = sanitize_text_field($customer->last_name);
                            $newVar['uye_telefonu'] = sanitize_text_field($customer->billing_phone);
                            $newVar['uye_epostasi'] = sanitize_text_field($customer->email);
                            $newVar['kullanici_adi'] = sanitize_text_field($customer->display_name);
                            $newVar['urun_kodu'] = sanitize_text_field($product->sku);
                            $newVar['urun_adi'] = sanitize_text_field($product->name);
                            $newVar['stok_miktari'] = sanitize_text_field($product->stock);

                            $message = $replace->netgsm_replace_array($oldVar, $newVar, $message);

                            $message = $replace->netgsm_meta_data_replace($customer->data, $message, '[meta_user:');
                            $message = $replace->netgsm_meta_data_replace($product->get_data(), $message, '[meta_product:');
                            $message = $replace->netgsm_replace_date($message);
                            netgsm_sendSMS_oneToMany($sendsmsphone, $message, ['startDate' => $custom_settings_changed_timecondition]);
                        }
                    }
                }
            }

   
           // WAITLIST STOK İŞLEMLERİ END

        */
            //contact form 7 açık seçeneklerin smsleri gönderilir. sadece başarılı yanıt aldığında gönderiyor.
            add_action('wpcf7_mail_sent', 'netgsm_cf7_form_submit', 10, 1);
            function netgsm_cf7_form_submit($contact_form)
            {
                $title = $contact_form->title;
                $submission = WPCF7_Submission::get_instance();
                $phone_customer = '';
                $phone_admin = esc_html(get_option('netgsm_cf7_to_admin_no'));

                if ($submission) {
                    $posted_data = $submission->get_posted_data();
                }
                $form_id = 0;
                if (isset($posted_data['_wpcf7']) && $posted_data['_wpcf7'] > 0) {
                    $form_id = $posted_data['_wpcf7'];
                } else {
                    $form_id = $contact_form->id;
                }

                $netgsm_status   = esc_html(get_option("netgsm_status"));
                if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1) {
                    if (isset($posted_data)) {
                        $customer_control = esc_html(get_option('netgsm_cf7_success_customer_control'));
                        if (isset($customer_control) && !empty($customer_control) && $customer_control == 1) {
                            $customer_message = (sanitize_text_field(get_option('netgsm_cf7_list_text_success_customer_' . $form_id)));
                            // Musteri numarasi tek ve gecerli bir TR cep numarasi olmali; virgulle coklu numara reddedilir (guvenlik raporu Bulgu 9)
                            $phone_customer = netgsm_single_gsm(isset($posted_data['telephone']) ? $posted_data['telephone'] : '');
                            if ($phone_customer != '') {
                                if ($customer_message != '') {
                                    $replace = new ReplaceFunction();
                                    $message = $replace->netgsm_cf7_replace_all_var($posted_data, $customer_message);
                                    $message = $replace->netgsm_replace_date($message);
                                    $message = sanitize_textarea_field(wp_unslash($message));
                                    $message = strip_tags($message);
                                    netgsm_sendSMS_oneToMany($phone_customer, $message);
                                }
                            }
                        }
                        $admin_control = esc_html(get_option('netgsm_cf7_success_admin_control'));
                        if (isset($admin_control) && !empty($admin_control) && $admin_control == 1) {
                            $admin_message = sanitize_text_field(get_option('netgsm_cf7_list_text_success_admin_' . $form_id));
                            if ($admin_message != '') {
                                $replace = new ReplaceFunction();
                                $message = $replace->netgsm_cf7_replace_all_var($posted_data, $admin_message);
                                $message = $replace->netgsm_replace_date($message);
                                $message = sanitize_textarea_field(wp_unslash($message));
                                $message = strip_tags($message);
                                netgsm_sendSMS_oneToMany($phone_admin, $message);
                            }
                        }
                    }
                }
                //  die;
                return $posted_data;
            }

            /*
     * WC API için gerekli işlemler
     */
            add_filter('woocommerce_rest_api_get_rest_namespaces', 'woo_custom_api');
            function woo_custom_api($controllers)
            {
                $controllers['wc/v3']['custom'] = 'WC_REST_Custom_Controller';
                $controllers['wc/v3']['test'] = 'WC_REST_Custom_Controller';

                return $controllers;
            }


            function type_array()
            {

                $iys_type = array();
                if (esc_html(get_option('netgsm_message')) == 1) {
                    array_push($iys_type, "MESAJ");
                }
                if (sanitize_text_field(get_option('netgsm_call')) == '1') {
                    array_push($iys_type, "ARAMA");
                }
                if (sanitize_text_field(get_option('netgsm_email')) == '1') {
                    array_push($iys_type, "EPOSTA");
                }
                return $iys_type;
            }

            function iys_phonecontrol($phone)
            {
                if (substr($phone, 0, 1) == "0") {
                    $phone_edit = "+9" . $phone;
                } else if (substr($phone, 0, 2) == "90") {
                    $phone_edit = "+" . $phone;
                } else if (substr($phone, 0, 3) == "+90") {
                    $phone_edit = $phone;
                } else {
                    $phone_edit = "+90" . $phone;
                }
                return $phone_edit;
            }

            add_action('wp_footer', 'netgsm_connection_button');
            function netgsm_connection_button()
            {
                if (sanitize_text_field(get_option('netgsm_tf2_cash_on_delivery_control')) == '1') {
                    // Block checkout tespiti: checkout sayfasındaki blok türüne bak
                    $checkout_page_id   = wc_get_page_id('checkout');
                    $checkout_post      = get_post($checkout_page_id);
                    $is_block_checkout  = $checkout_post && has_block('woocommerce/checkout', $checkout_post);
                    if ($is_block_checkout) {
                        // Block checkout için #cod-otp-area ve sendtf2CodeCod burada render edilir
                        ?>
                        <div id="cod-otp-area" style="display:none; margin-top:15px;">
                            <?php if (function_exists('is_checkout') && is_checkout()) { netgsm_turnstile_widget('netgsm-ts-cod-block'); } ?>
                            <p>
                                <input type="button" class="input-text button wc-block-components-button" value="OTP Gönder" style="width:100%;" onclick="sendtf2CodeCod()"/>
                            </p>
                            <p>
                                <input type="text" name="cod_otp" id="cod_otp" placeholder="OTP Kodunu Giriniz" class="input-text" style="width:100%;"/>
                            </p>
                        </div>
                        <script>
                        if (typeof sendtf2CodeCod === 'undefined') {
                            function sendtf2CodeCod() {
                                var firstname = jQuery('#billing_first_name, #billing-first_name').first().val() || '';
                                var lastname  = jQuery('#billing_last_name, #billing-last_name').first().val()   || '';
                                var phone     = jQuery('#billing_phone, #billing-phone').first().val()           || '';
                                var email     = jQuery("input[name*='billing_email'], #billing-email").first().val() || '';

                                var error = '';
                                if (!firstname) error += '> İsim girilmedi.\n';
                                if (!lastname)  error += '> Soyisim girilmedi.\n';
                                if (!email)     error += '> E-mail adresi girilmedi.\n';
                                if (!phone)     error += '> Telefon numarası girilmedi.\n';
                                <?php if (sanitize_text_field(get_option('netgsm_tf2_cash_on_delivery_control')) == '1'): ?>
                                if (phone && phone.slice(0, 1) !== '0') error += '> Telefon numarası 0 ile başlamalıdır.\n';
                                <?php endif; ?>
                                if (error) { alert('Aşağıdaki hatalar alındı : \n\n' + error); return false; }

                                // Cloudflare Turnstile (istege bagli): acik degilse netgsmTurnstile tanimli olmaz
                                var tsToken = '';
                                if (window.netgsmTurnstile) {
                                    tsToken = netgsmTurnstile.check('netgsm-ts-cod-block');
                                    if (tsToken === false) return false;
                                }

                                jQuery.post(<?php echo json_encode(admin_url('admin-ajax.php')); ?>, {
                                    action: 'netgsm_sendtf2SMS', type: 'cod',
                                    _wpnonce: '<?php echo esc_js(wp_create_nonce('netgsm_sendtf2SMS')); ?>',
                                    'cf-turnstile-response': tsToken,
                                    phone: phone, first_name: firstname, last_name: lastname, email: email
                                }, function (response) {
                                    // Turnstile token'i tek kullanimlik; her yanittan sonra yenilenmeli
                                    if (window.netgsmTurnstile) netgsmTurnstile.reset('netgsm-ts-cod-block');
                                    var endChar = response.substring(response.length - 1);
                                    if (endChar === '0') response = response.substring(0, response.length - 1);
                                    var obje = JSON.parse(response);
                                    if (obje.status === 'success') {
                                        alert('Lütfen ' + obje.phone + ' numaralı telefonunuza gelen güvenlik kodunu giriniz.');
                                    } else {
                                        alert(obje.data || 'Bilinmeyen bir hata oluştu. GSM numarası girdiğinize emin olun.');
                                    }
                                });
                            }
                        }

                        // Block checkout: cod_otp input değerini registered field ile senkronize et
                        jQuery(document).on('input', '#cod_otp', function () {
                            var val = jQuery(this).val();
                            jQuery('input[id*="cod_otp"][id*="netgsm"], input[name*="netgsm/cod_otp"]').val(val);
                        });
                        </script>
                        <?php
                    }
                    ?>
                    <script>
                    jQuery(function ($) {
                        var isBlockCheckout = !!document.querySelector('.wp-block-woocommerce-checkout, [data-block-name="woocommerce/checkout"]');

                        function getActivePaymentMethod() {
                            // 1. Classic Checkout
                            var classic = document.querySelector('input[name="payment_method"]:checked');
                            if (classic) return classic.value;

                            // 2. Block Checkout: wp.data store (en güvenilir yöntem)
                            if (typeof wp !== 'undefined' && wp.data) {
                                try {
                                    var store = wp.data.select('wc/store/payment');
                                    if (store && store.getActivePaymentMethod) return store.getActivePaymentMethod();
                                } catch (e) {}
                            }

                            // 3. Block Checkout: DOM fallback
                            var blockRadio = document.querySelector(
                                '.wc-block-components-radio-control__option input[type="radio"]:checked,' +
                                '.wc-block-components-payment-method-options input[type="radio"]:checked'
                            );
                            if (blockRadio) return blockRadio.value;

                            return null;
                        }

                        function positionOtpAreaForBlocks() {
                            var area = document.getElementById('cod-otp-area');
                            if (!area) return;
                            var placeOrder = document.querySelector(
                                '.wc-block-components-checkout-place-order-button,' +
                                '.wp-block-woocommerce-checkout-actions-block,' +
                                '.wc-block-checkout__actions_row'
                            );
                            if (placeOrder && placeOrder.parentNode && !placeOrder.parentNode.contains(area)) {
                                placeOrder.parentNode.insertBefore(area, placeOrder);
                            }
                            injectBlockOtpButton();
                        }

                        function injectBlockOtpButton() {
                            // Registered netgsm/cod_otp field'ının yanına "OTP Gönder" butonu ekle
                            var otpInput = document.querySelector('input[id*="cod_otp"][id*="netgsm"], input[name="netgsm/cod_otp"]');
                            if (!otpInput || otpInput.getAttribute('data-netgsm-btn')) return;
                            otpInput.setAttribute('data-netgsm-btn', '1');
                            var wrapper = otpInput.closest('.wc-block-components-text-input, .wc-block-additional-field, p');
                            if (wrapper && wrapper.parentNode) {
                                var btn = document.createElement('p');
                                btn.style.marginBottom = '10px';
                                btn.innerHTML = '<input type="button" class="input-text button" value="OTP Gönder" style="width:100%;" onclick="sendtf2CodeCod()"/>';
                                wrapper.parentNode.insertBefore(btn, wrapper);
                            }
                        }

                        function toggleOtpArea() {
                            var method = getActivePaymentMethod();
                            var area   = document.getElementById('cod-otp-area');
                            if (!area) return;

                            if (method === 'cod') {
                                if (isBlockCheckout) positionOtpAreaForBlocks();
                                $(area).slideDown();
                            } else {
                                $(area).slideUp();
                                var inp = document.getElementById('cod_otp');
                                if (inp) inp.value = '';
                            }
                        }

                        // Classic Checkout events
                        $(document.body).on('updated_checkout', toggleOtpArea);
                        $(document).on('change', 'input[name="payment_method"]', toggleOtpArea);

                        // Block Checkout: wp.data store subscription
                        if (typeof wp !== 'undefined' && wp.data) {
                            try { wp.data.subscribe(function () { toggleOtpArea(); }); } catch (e) {}
                        }

                        // Block Checkout: DOM radio change fallback
                        $(document).on('change', '.wc-block-components-radio-control__option input[type="radio"]', toggleOtpArea);

                        // MutationObserver: custom classic checkout temaları için
                        if (!isBlockCheckout) {
                            var paymentEl = document.querySelector('#payment') || document.body;
                            new MutationObserver(function () { toggleOtpArea(); }).observe(paymentEl, {
                                childList: true, subtree: true, attributes: true,
                                attributeFilter: ['checked', 'class']
                            });
                        }

                        // Fallback timeout'ları (yavaş tema/AJAX içerikleri için)
                        [500, 1500, 3000].forEach(function (ms) { setTimeout(toggleOtpArea, ms); });
                    });
                    </script>
                    <?php
                }
                // Netasistan widget'ı admin panel redesign kapsamında devre dışı bırakıldı (2026-09).
                // Zaten aktif etmiş siteler için de front-end'e enjekte edilmeyi durdurur; option/kod silinmedi.
                if (false && get_option('netgsm_asistan') == '1') {
                    $plugin_url = plugin_dir_url(__FILE__);
                    wp_enqueue_style('style1', $plugin_url . 'lib/css/style.css');
                    wp_enqueue_style('font-awesome', $plugin_url . 'lib/fonts/css/font-awesome.min.css');
                    wp_enqueue_style('all', $plugin_url . 'lib/fonts/fonts/all.css');

                    if (sanitize_text_field(get_option('netgsm_asistan_netasistan')) == '1') {

                        echo '<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet"> 
      <label for="connect-menu" class="netasistan-logo"><img id="netasistan-altlogo" src="' . esc_url(plugins_url("netgsm/lib/image/netasistan-alt-logo.svg", dirname(__FILE__))) . '">
      </label><input type="checkbox" id="connect-menu" checked="false"/>';
                    }
                    echo '
            <div id="connection-form">
            <div class="portal-table">	   
                <div class="netasistan-header" align="left">
                    <img class="netasistan-headerlogo" src="<?php echo esc_url(plugins_url("netgsm/lib/image/netasistan-header-logo.svg", dirname(__FILE__))); ?>">				
                    <p class="netasistan-headertype">Yardım merkezine hoşgeldiniz.</p>
                    <i class="fa fa-times closeicon" id="connect-close"></i>
                </div>
            </div>
        </div>
        
                    
                <div class="netasistan_itemContent" id="netasistan-buttons">';

                    if (sanitize_text_field(get_option('netgsm_asistan_message')) == '1') {
                        echo '<div class="btnItem" onclick="location.href=\'sms:' . esc_attr(get_option("netgsm_asistan_messagenumber")) . '\'">
                            <h6><i class="far fa-comment-alt squareIcon mesajBg"></i>Mesaj gönderin</h6>
                          </div>';
                    }
                    if (sanitize_text_field(get_option('netgsm_asistan_call')) == '1') {
                        echo '<div class="btnItem" onclick="location.href=\'tel:' . esc_attr(get_option("netgsm_asistan_callnumber")) . '\'">
                            <h6><i class="fas fa-mobile-alt squareIcon aramaBg"></i> Çağrı merkezimizi arayın</h6>
                          </div>';
                    }
                    if (sanitize_text_field(get_option('netgsm_asistan_email')) == '1') {
                        echo '<div class="btnItem" onclick="location.href=\'mailto:' . esc_attr(get_option('netgsm_asistan_emailaddress')) . '\'">						
                            <h6><i class="far fa-envelope-open squareIcon epostaBg"></i> E-posta gönderin </h6>
                          </div>';
                    }
                    if (sanitize_text_field(get_option('netgsm_asistan_whatsapp')) == '1') {
                        echo '<div class="btnItem" onclick="location.href=\'https://wa.me/' . esc_attr(get_option("netgsm_asistan_whatsappnumber")) . '\'">						
                            <h6><i class="fab fa-whatsapp squareIcon whatsappBg"></i> WhatsApp</h6>
                          </div>';
                    }

                    if (sanitize_text_field(get_option('netgsm_asistan_netasistan')) == '1') {
                        $customer = WC()->session->get('customer');
                        $customerx = new WC_Customer($customer['id']);
                        $phone = netasistan_phonecontrol($customerx->billing['phone']);


                        echo '<div class="btnItem" onclick="netasistanform_open()">						
                        <h6><i class="fas fa-phone-alt squareIcon siziarayalımBg" ></i> Sizi Arayalım</h6>
                    </div>';
                    }
                    echo '
			</div>
			
			<div class="netasistan_itemContent-input" id="netasistan-form">
			<form method="post">
            <h5 class="baslikinput">Sizi Arayalım</h5>
            <div class="netasistan-input-group">
                <input type="text" class="netasistan-form-element" placeholder="Ad" name="netasistan_name" id="netasistan_name" value="<?php echo esc_attr($customerx->first_name); ?>" maxlength="50" required>
            </div>
            <div class="netasistan-input-group">
                <input type="text" class="netasistan-form-element" placeholder="Soyad" name="netasistan_lastname" id="netasistan_lastname" value="<?php echo esc_attr($customerx->last_name); ?>" maxlength="50" required>
            </div>
            <div class="netasistan-input-group">						  
                <input type="number" class="netasistan-form-element" placeholder="Telefon" name="netasistan_number" id="netasistan_number" value="<?php echo esc_attr($phone); ?>" min="0" max="9"  maxlength="13" required>
            </div>
            <div class="netasistan-input-group">						  
                <input type="email" class="netasistan-form-element" placeholder="E-posta" name="netasistan_email" id="netasistan_email" value="<?php echo esc_attr($customerx->email); ?>" required>
            </div>
            <div class="netasistan-input-group">
                <input type="text" class="netasistan-form-element" placeholder="Konu" name="netasistan_header" id="netasistan_header" maxlength="70" required>
            </div>
            <div class="netasistan-input-group">
                <textarea class="netasistan-form-element" placeholder="Açıklama" name="netasistan_content" id="netasistan_content" rows="4" maxlength="500" required></textarea>
            </div>
            
            <div align="right">
                <button type="button" class="form-btn  btnIptal" id="back_button" name="back_button" onclick="back()">İptal</button>
                <button type="button" class="form-btn btnGonder" id="send_button" name="send_button" onclick="netasistanform_send()">Gönder</button>
            </div>
				
				</form>
				<label name="send_response" id="send_response" style="font-size: x-small; color: #545ea5"></label>
			</div>		
		</div>';
                    echo '</div>';; ?>
        <script type="text/javascript">
            function netasistanform_open() {
                var formobj = document.getElementById("netasistan-form");
                var buttonsobj = document.getElementById("netasistan-buttons");
                if (formobj.style.display === "blok") {
                    formobj.style.display = "none";
                    buttonsobj.style.display = "block";

                } else {
                    formobj.style.display = "block";
                    buttonsobj.style.display = "none";
                }
            }

            function back() {
                var formobj = document.getElementById("netasistan-form");
                var buttonsobj = document.getElementById("netasistan-buttons");
                document.getElementById('send_response').innerHTML = formobj.style.display;
                if (formobj.style.display === "block") {
                    formobj.style.display = "none";
                    buttonsobj.style.display = "block"
                    document.getElementById('send_response').innerHTML = "";

                } else {
                    formobj.style.display = "block";
                    buttonsobj.style.display = "none";
                }
            }

            document.addEventListener('mouseup', function(e) {
                var connectionform = document.getElementById('connection-form');
                var connectmenu = document.getElementById('netasistan-altlogo');
                var connectmenucheck = document.getElementById('connect-menu');
                var connectclose = document.getElementById('connect-close');
                var formobj = document.getElementById("netasistan-form");
                var buttonsobj = document.getElementById("netasistan-buttons");


                if (!connectionform.contains(e.target) && !connectmenu.contains(e.target)) {
                    connectionform.style.display = 'none';
                    connectmenucheck.checked = 'false';
                    formobj.style.display = 'none'
                    document.getElementById('send_response').innerHTML = "";
                    buttonsobj.style.display = 'block'

                }
                if (connectmenu.contains(e.target)) {
                    if (connectmenucheck.checked == false) {
                        connectionform.style.display = 'none';
                        formobj.style.display = 'none'
                        buttonsobj.style.display = 'block'
                        document.getElementById('send_response').innerHTML = "";
                    } else {
                        connectionform.style.display = 'block';
                    }
                }
                if (connectclose.contains(e.target)) {
                    connectionform.style.display = 'none';
                    connectmenucheck.checked = 'false';
                    formobj.style.display = 'none'
                    document.getElementById('send_response').innerHTML = "";
                    buttonsobj.style.display = 'block'
                }
            });

            function netasistanform_send() {
                var netasistan_name = document.getElementById('netasistan_name').value;
                var netasistan_lastname = document.getElementById('netasistan_lastname').value;
                var netasistan_number = document.getElementById('netasistan_number').value;
                var netasistan_email = document.getElementById('netasistan_email').value;
                var netasistan_header = document.getElementById('netasistan_header').value;
                var netasistan_content = document.getElementById('netasistan_content').value;

                if (netasistan_name == "" || netasistan_lastname == "" || netasistan_number == "" || netasistan_email == "" || netasistan_header == "" || netasistan_content == "") {
                    document.getElementById('send_response').innerHTML = "Tüm alanlar dolu olmalıdır!";
                } else {
                    var data = {
                        'action': 'netgsm_netasistanticket',
                        'netasistan_name': netasistan_name,
                        'netasistan_lastname': netasistan_lastname,
                        'netasistan_number': netasistan_number,
                        'netasistan_email': netasistan_email,
                        'netasistan_header': netasistan_header,
                        'netasistan_content': netasistan_content,
                    };

                    jQuery.post(ajaxurl, data, function(response) {
                        var obje = JSON.parse(response);
                        if (obje) {
                            if (obje.code == "1000") {
                                document.getElementById('netasistan_name').value = "";
                                document.getElementById('netasistan_lastname').value = "";
                                document.getElementById('netasistan_number').value = "";
                                document.getElementById('netasistan_email').value = "";
                                document.getElementById('netasistan_header').value = "";
                                document.getElementById('netasistan_content').value = "";
                                document.getElementById('send_response').innerHTML = "Kaydınız oluşturuldu.";
                            } else if (obje.code == "1101") {
                                document.getElementById('send_response').innerHTML = "Telefon numaranızı kontrol ediniz. (5XXXXXXXXX)";
                            } else if (obje.code == "1105") {
                                document.getElementById('send_response').innerHTML = "E-mail adresinizi kontrol ediniz. (test@test.com)";
                            } else if (obje.code == "0") {
                                document.getElementById('send_response').innerHTML = obje.mesaj;
                            } else {
                                document.getElementById('send_response').innerHTML = obje.mesaj;
                            }
                        } else {
                            document.getElementById('send_response').innerHTML = "Kayıt oluşturulamadı!";
                        }

                        document.getElementById('send_button').disabled = false;
                        document.getElementById('send_response').disabled = false;

                    });
                }
            }
        </script>
<?php

                }
            }

            function netasistan_phonecontrol($phone)
            {
                if ($phone != "") {
                    if (substr($phone, 0, 1) == "0") {
                        $phone_new = substr($phone, 1, 10);
                    } else if (substr($phone, 0, 2) == "90") {
                        $phone_new = substr($phone, 2, 10);
                    } else if (substr($phone, 0, 3) == "+90") {
                        $phone_new = substr($phone, 3, 10);
                    } else {
                        $phone_new = $phone;
                    }
                    return $phone_new;
                }
            }
            require_once 'wc-netgsm-api.php';

            register_activation_hook(__FILE__, 'create_sms_tracking_table');
            function create_sms_tracking_table() {
                global $wpdb;
            
                $table_name = $wpdb->prefix . 'sms_notifications';
                $charset_collate = $wpdb->get_charset_collate();
            
               $sql = "CREATE TABLE $table_name (
                    id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                    product_id BIGINT(20) NOT NULL,
                    customer_id BIGINT(20) DEFAULT NULL,   -- nullable customer_id
                    user_name VARCHAR(100) NOT NULL,
                    email VARCHAR(100) NOT NULL,
                    phone VARCHAR(20) NOT NULL,
                    notified TINYINT(1) DEFAULT 0,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id)
                    ) $charset_collate;";


                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
                dbDelta($sql);
            }

            add_action('woocommerce_review_order_before_submit', function () {
                ?>
                <div id="cod-otp-area" style="display:none; margin-top:15px;">
                    <?php netgsm_turnstile_widget('netgsm-ts-cod'); ?>
                    <p>
                        <input type="button" class="input-text button"  value="OTP Gönder" style="width:100%;" onclick="sendtf2CodeCod()"/>
                    </p>
            
                    <p>
                        <input type="text"
                               name="cod_otp"
                               id="cod_otp"
                               placeholder="OTP Kodunu Giriniz"
                               class="input-text"
                               style="width:100%;"/>
                    </p>
                </div>
                <script>
                    function sendtf2CodeCod() {
                        // Classic checkout (underscore) ve Block checkout (hyphen) alan seçicileri
                        var firstname = jQuery('#billing_first_name, #billing-first_name').first().val() || '';
                        var lastname  = jQuery('#billing_last_name, #billing-last_name').first().val()   || '';
                        var phone     = jQuery('#billing_phone, #billing-phone').first().val()           || '';
                        var email     = jQuery("input[name*='billing_email'], #billing-email").first().val() || '';
            
                        var error = '';
                        if (firstname == '') {
                            error += '> İsim girilmedi.\n';
                        }
                        if (lastname == '') {
                            error += '> Soyisim girilmedi.\n';
                        }
                        if (email == '') {
                            error += '> E-mail adresi girilmedi.\n';
                        }
                        if (phone == '') {
                            error += '> Telefon numarası girilmedi.\n';
                        }
            
                        <?php
                        if (sanitize_text_field(get_option('netgsm_tf2_cash_on_delivery_control')) == '1') {
                        ?>
                        if (phone.slice(0, 1) != '0') {
                            error += '> Telefon numarası 0 ile başlamalıdır.\n';
                        }
                        <?php
                        }
                        ?>
            
                        if (error != '') {
                            alert('Aşağıdaki hatalar alındı : \n\n' + error);
                            return false;
                        }
            
                        // Cloudflare Turnstile (istege bagli): acik degilse netgsmTurnstile tanimli olmaz
                        var tsToken = '';
                        if (window.netgsmTurnstile) {
                            tsToken = netgsmTurnstile.check('netgsm-ts-cod');
                            if (tsToken === false) {
                                return false;
                            }
                        }

                        var data = {
                            'action': 'netgsm_sendtf2SMS',
                            '_wpnonce': '<?php echo esc_js(wp_create_nonce('netgsm_sendtf2SMS')); ?>',
                            'cf-turnstile-response': tsToken,
                            'type': 'cod',
                            'phone': phone,
                            'first_name': firstname,
                            'last_name': lastname,
                            'email': email
                        };
            
                        jQuery.post(<?php echo json_encode(admin_url('admin-ajax.php')); ?>, data, function (response) {
                            // Turnstile token'i tek kullanimlik; her yanittan sonra yenilenmeli
                            if (window.netgsmTurnstile) {
                                netgsmTurnstile.reset('netgsm-ts-cod');
                            }
                            var endChar = response.substring(response.length - 1);
                            if (endChar == '0') {
                                response = response.substring(0, (response.length - 1));
                            }
            
                            var obje = JSON.parse(response);
                            if (obje.status == 'success') {
                                alert('Lütfen ' + obje.phone + ' numaralı telefonunuza gelen güvenlik kodunu giriniz.');
                                jQuery('#tf2Codealert').html('*Lütfen ' + obje.phone + ' numaralı telefonunuza gelen ' + obje.refno + ' referans numaralı güvenlik kodunu giriniz.');
                                document.getElementById("tf2Code").focus();
                                jQuery('#sendCode').prop('disabled', true);
                            } else {
                                if (obje.status == 'error' && obje.state == 1) {
                                    alert(obje.data + ' Lütfen site yöneticisi ile iletişime geçin.');
                                } else if (obje.status == 'error' && obje.state == 2) {
                                    alert(obje.data);
                                } else if (obje.status == 'error' && obje.state == 4) {
                                    alert(obje.data);
                                } else if (obje.status == 'error' && obje.state == 5) {
                                    alert(obje.data);
                                } else if (obje.status == 'error' && obje.state == 6) {
                                    alert(obje.data);
                                } else {
                                    alert('Bilinmeyen bir hata oluştu. GSM numarası girdiğinize emin olun. Sorunun devam etmesi halinde lütfen site yöneticisi ile iletişime geçin.');
                                }
                            }
                        });
                    }
                </script>
                <?php
            });
            add_action('woocommerce_checkout_process', function () {

                if (isset($_POST['payment_method']) && $_POST['payment_method'] === 'cod') {

                    $netgsm_status = esc_html(get_option("netgsm_status"));
                    $netgsm_otp_cod = esc_html(get_option("netgsm_tf2_cash_on_delivery_control"));
                    if (isset($netgsm_status) && !empty($netgsm_status) && $netgsm_status == 1 &&
                        isset($netgsm_otp_cod) && !empty($netgsm_otp_cod) && $netgsm_otp_cod == 1) {

                        // Bos/istenmemis/suresi dolmus kod ve 5 yanlis deneme reddedilir; bkz includes/otp-verify.php
                        $billing_phone = isset($_POST['billing_phone']) ? sanitize_text_field(wp_unslash($_POST['billing_phone'])) : '';
                        $code          = isset($_POST['cod_otp']) ? sanitize_text_field(wp_unslash($_POST['cod_otp'])) : '';
                        $otp_result    = netgsm_otp_check($billing_phone, $code, 'netgsm_tf2_cash_on_delivery_diff');
                        if ($otp_result === 'ok') {
                            netgsm_otp_mark_used($billing_phone);
                        } else {
                            wc_add_notice(netgsm_otp_error_message($otp_result), 'error');
                        }
                    }
                }
            });

            // Block Checkout - COD OTP alan kaydı
            add_action('woocommerce_blocks_loaded', function () {
                if (!function_exists('woocommerce_register_additional_checkout_field')) return;
                $netgsm_status  = get_option('netgsm_status');
                $netgsm_otp_cod = get_option('netgsm_tf2_cash_on_delivery_control');
                if ($netgsm_status != 1 || $netgsm_otp_cod != 1) return;
                woocommerce_register_additional_checkout_field([
                    'id'       => 'netgsm/cod_otp',
                    'label'    => 'Kapıda Ödeme OTP Kodu',
                    'location' => 'order',
                    'type'     => 'text',
                    'required' => false,
                ]);
            });

            // Block Checkout - COD OTP sunucu taraflı doğrulama
            add_action('woocommerce_store_api_checkout_update_order_from_request', function ($order, $request) {
                $netgsm_status  = get_option('netgsm_status');
                $netgsm_otp_cod = get_option('netgsm_tf2_cash_on_delivery_control');
                if ($netgsm_status != 1 || $netgsm_otp_cod != 1) return;
                if ($order->get_payment_method() !== 'cod') return;

                $additional_fields = $request->get_param('additional_fields') ?? [];
                $cod_otp           = trim($additional_fields['netgsm/cod_otp'] ?? '');
                $billing           = $request->get_param('billing_address') ?? [];
                $billing_phone     = trim($billing['phone'] ?? $order->get_billing_phone());
                $otp_result        = netgsm_otp_check($billing_phone, $cod_otp, 'netgsm_tf2_cash_on_delivery_diff');

                if ($otp_result !== 'ok') {
                    throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                        'netgsm_cod_otp_invalid',
                        netgsm_otp_error_message($otp_result),
                        400
                    );
                }
                netgsm_otp_mark_used($billing_phone);
            }, 8, 2);
            add_action('woocommerce_admin_order_data_after_billing_address', function ($order) {
                $iys_checkout_control = esc_html(get_option('netgsm_iys_checkout_control'));
                if ($iys_checkout_control == 1) {
                    $iys_value = get_post_meta($order->get_id(), '_netgsm_iys_checkout', true);
                    $status_text = ($iys_value == '1') ? 'Evet' : 'Hayır';
                    $status_color = ($iys_value == '1') ? '#28a745' : '#dc3545';
                    echo '<p><strong>Netgsm SMS İzni:</strong> <span style="color: ' . $status_color . ';">' . esc_html($status_text) . '</span></p>';
                }
            });
/*
    global $jal_db_version;
    $jal_db_version = '4.1';

    function jal_install() {
        global $wpdb;
        global $jal_db_version;
        $installed_ver = get_option( "jal_db_version" );

        if ( $installed_ver != $jal_db_version ) {

            $table_name = $wpdb->prefix . 'netgsmsmsreports';

            $charset_collate = $wpdb->get_charset_collate();

            $sql = "CREATE TABLE $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            phone tinytext NOT NULL,
            trchar int,
            jobid int,
            errorcode int,
            time datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
            title tinytext NOT NULL,
            properties tinytext NOT NULL,
            text text NOT NULL,
            PRIMARY KEY  (id)
        ) $charset_collate;";

            require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
            dbDelta( $sql );

            update_option( "jal_db_version", $jal_db_version );
        }
    }
    register_activation_hook( __FILE__, 'jal_install' );

    function netgsm_setData($phone, $title, $trChar, $text, $properties, $time, $jobid=0, $errorcode=0){
        global $wpdb;
        $table_name = $wpdb->prefix . 'netgsmsmsreports';

        $wpdb->insert(
            $table_name,
            array(
                'phone' => $phone,
                'title' => $title,
                'text' => $text,
                'properties' => $properties,
                'time' => $time,
                'jobid' => $jobid,
                'errorcode' => $errorcode,
                'trchar' => $trChar,
            )
        );
    }




    function netgsm_update_db_check() {
        global $jal_db_version;
        if ( get_site_option( 'jal_db_version' ) != $jal_db_version ) {
            jal_install();
        }
    }
    add_action( 'plugins_loaded', 'netgsm_update_db_check' );
*/


