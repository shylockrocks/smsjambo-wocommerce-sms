<?php
/**
 * A tiny stand-in for WordPress and WooCommerce, enough to run the plugin's
 * own code without a site. It records options, queued jobs and order notes.
 */

define( 'ABSPATH', __DIR__ );
define( 'SMSJAMBO_WC_FILE', dirname( __DIR__ ) . '/smsjambo-sms-for-woocommerce.php' );
define( 'SMSJAMBO_WC_VERSION', 'test' );

$GLOBALS['t_options'] = array();
$GLOBALS['t_jobs']    = array();
$GLOBALS['t_orders']  = array();
$GLOBALS['t_logs']    = array();

function __( $t, $d = null ) { return $t; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $t, $d = null ) { return esc_html( $t ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function get_option( $k, $default = false ) { return array_key_exists( $k, $GLOBALS['t_options'] ) ? $GLOBALS['t_options'][ $k ] : $default; }
function update_option( $k, $v ) { $GLOBALS['t_options'][ $k ] = $v; }
function add_action() {}
function add_filter() {}
function wp_generate_uuid4() { return sprintf( '%08x-0000-4000-8000-%012x', random_int( 0, 0xffffffff ), random_int( 0, 0xffffffffffff ) ); }
function as_enqueue_async_action( $hook, $args, $group ) { $GLOBALS['t_jobs'][] = array( $hook, $args, $group ); }
function wc_get_order( $id ) { return isset( $GLOBALS['t_orders'][ $id ] ) ? $GLOBALS['t_orders'][ $id ] : false; }
function wc_get_price_decimals() { return 0; }
function wc_get_order_statuses() { return array( 'wc-pending' => 'Pending payment', 'wc-processing' => 'Processing', 'wc-on-hold' => 'On hold', 'wc-completed' => 'Completed', 'wc-cancelled' => 'Cancelled', 'wc-shipped' => 'Shipped', 'wc-checkout-draft' => 'Draft' ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( $n, $d ); }
function get_bloginfo( $k ) { return 'Kampala Shoes &amp; Bags'; }
function wp_specialchars_decode( $s, $q = null ) { return html_entity_decode( $s, ENT_QUOTES ); }
function wc_get_logger() { return new class() { public function log( $level, $msg, $ctx ) { $GLOBALS['t_logs'][] = array( $level, $msg ); } }; }
function esc_url_raw( $u ) { return $u; }

class WC_Settings_Page { public $id; public $label; public function __construct() {} }

class Fake_Order {
	public $notes = array();
	public $meta  = array();
	private $d;
	public function __construct( array $d ) { $this->d = $d + array( 'id' => 101, 'status' => 'processing', 'phone' => '0772 123 456', 'first' => 'Grace', 'last' => 'Nakato', 'total' => 185000, 'items' => 2 ); }
	public function get_id() { return $this->d['id']; }
	public function get_order_number() { return (string) $this->d['id']; }
	public function get_status() { return $this->d['status']; }
	public function set_status( $s ) { $this->d['status'] = $s; }
	public function get_billing_phone() { return $this->d['phone']; }
	public function get_billing_first_name() { return $this->d['first']; }
	public function get_billing_last_name() { return $this->d['last']; }
	public function get_currency() { return 'UGX'; }
	public function get_total() { return $this->d['total']; }
	public function get_item_count() { return $this->d['items']; }
	public function get_payment_method_title() { return 'Mobile Money'; }
	public function get_date_created() { return null; }
	public function add_order_note( $n ) { $this->notes[] = $n; }
	public function get_meta( $k ) { return isset( $this->meta[ $k ] ) ? $this->meta[ $k ] : ''; }
	public function update_meta_data( $k, $v ) { $this->meta[ $k ] = $v; }
	public function save_meta_data() {}
}

require dirname( __DIR__ ) . '/includes/class-smsjambo-client.php';
require dirname( __DIR__ ) . '/includes/class-smsjambo-notifier.php';
