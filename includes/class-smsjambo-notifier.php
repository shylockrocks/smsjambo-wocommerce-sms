<?php
/**
 * Order SMS: to the customer when an order changes status, and to the shop
 * when a new order comes in. Messages are sent in the background with
 * WooCommerce's Action Scheduler, so checkout never waits for SmsJambo.
 *
 * @package SmsJambo_WC
 */

defined( 'ABSPATH' ) || exit;

class SmsJambo_WC_Notifier {

	const ACTION = 'smsjambo_wc_send';
	const GROUP  = 'smsjambo';

	/** Statuses an order passes through before it is a real order. */
	const SKIP_STATUSES = array( 'pending', 'checkout-draft' );

	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'status_changed' ), 20, 4 );
		add_action( self::ACTION, array( __CLASS__, 'run_job' ), 10, 1 );
	}

	/**
	 * Option name helper: every setting lives under "smsjambo_wc_…".
	 */
	public static function opt( $name, $default = '' ) {
		return get_option( 'smsjambo_wc_' . $name, $default );
	}

	public static function enabled() {
		return 'yes' === self::opt( 'enabled', 'no' ) && '' !== (string) self::opt( 'api_key' );
	}

	/** @var callable|null Replaces the HTTP call (tests only). */
	public static $transport = null;

	public static function client() {
		return new SmsJambo_WC_Client( self::opt( 'api_key' ), self::opt( 'api_base_url' ), self::$transport );
	}

	/**
	 * Default customer messages, by order status (without "wc-").
	 */
	public static function default_template( $status ) {
		$defaults = array(
			'processing' => __( 'Hi {first_name}, we have received your order #{order_number} of {order_total}. We are preparing it now. - {shop_name}', 'smsjambo-sms-for-woocommerce' ),
			'on-hold'    => __( 'Hi {first_name}, your order #{order_number} is on hold until we confirm your payment. - {shop_name}', 'smsjambo-sms-for-woocommerce' ),
			'completed'  => __( 'Hi {first_name}, your order #{order_number} is complete. Thank you for shopping with {shop_name}!', 'smsjambo-sms-for-woocommerce' ),
			'cancelled'  => __( 'Hi {first_name}, your order #{order_number} has been cancelled. Call us if you have questions. - {shop_name}', 'smsjambo-sms-for-woocommerce' ),
			'refunded'   => __( 'Hi {first_name}, your order #{order_number} has been refunded. - {shop_name}', 'smsjambo-sms-for-woocommerce' ),
			'failed'     => __( 'Hi {first_name}, payment for your order #{order_number} did not go through. Please try again. - {shop_name}', 'smsjambo-sms-for-woocommerce' ),
		);
		return isset( $defaults[ $status ] ) ? $defaults[ $status ]
			: __( 'Hi {first_name}, your order #{order_number} is now {order_status}. - {shop_name}', 'smsjambo-sms-for-woocommerce' );
	}

	public static function default_admin_template() {
		return __( 'New order #{order_number} from {customer_name}: {order_total}, {item_count} item(s). Phone {customer_phone}.', 'smsjambo-sms-for-woocommerce' );
	}

	/** Statuses that send by default when the plugin is first set up. */
	public static function on_by_default( $status ) {
		return in_array( $status, array( 'processing', 'completed' ), true );
	}

	public static function placeholders() {
		return array( '{first_name}', '{last_name}', '{customer_name}', '{customer_phone}', '{order_number}', '{order_total}', '{order_status}', '{order_date}', '{payment_method}', '{item_count}', '{shop_name}' );
	}

	/**
	 * Fill {placeholders} in a message.
	 */
	public static function render( $template, array $vars ) {
		$text = strtr( (string) $template, $vars );
		$text = preg_replace( '/\{[a-z_]+\}/', '', $text );      // Unknown or empty placeholders.
		$text = preg_replace( '/[ \t]{2,}/', ' ', $text );        // Spaces they leave behind.
		return trim( $text );
	}

	/**
	 * The values for one order's placeholders.
	 *
	 * @param WC_Order $order
	 */
	public static function order_vars( $order ) {
		$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 0;
		$first    = trim( (string) $order->get_billing_first_name() );
		$last     = trim( (string) $order->get_billing_last_name() );
		$created  = $order->get_date_created();
		$statuses = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
		$status   = 'wc-' . $order->get_status();
		return array(
			'{first_name}'     => '' !== $first ? $first : __( 'there', 'smsjambo-sms-for-woocommerce' ),
			'{last_name}'      => $last,
			'{customer_name}'  => trim( $first . ' ' . $last ),
			'{customer_phone}' => (string) $order->get_billing_phone(),
			'{order_number}'   => (string) $order->get_order_number(),
			'{order_total}'    => $order->get_currency() . ' ' . number_format_i18n( (float) $order->get_total(), $decimals ),
			'{order_status}'   => isset( $statuses[ $status ] ) ? strtolower( $statuses[ $status ] ) : $order->get_status(),
			'{order_date}'     => $created ? $created->date_i18n( get_option( 'date_format' ) ) : '',
			'{payment_method}' => (string) $order->get_payment_method_title(),
			'{item_count}'     => (string) $order->get_item_count(),
			'{shop_name}'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}

	/**
	 * An order changed status: queue the customer's SMS, and the shop's alert
	 * the first time an order becomes real (processing or on hold).
	 *
	 * @param int      $order_id
	 * @param string   $from
	 * @param string   $to
	 * @param WC_Order $order
	 */
	public static function status_changed( $order_id, $from, $to, $order = null ) {
		if ( ! self::enabled() ) {
			return;
		}
		$order = $order ? $order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		if ( 'yes' === self::opt( 'status_' . $to . '_enabled', self::on_by_default( $to ) ? 'yes' : 'no' ) ) {
			$template = self::opt( 'status_' . $to . '_message', '' );
			self::queue( $order->get_id(), 'customer', '' !== trim( $template ) ? $template : self::default_template( $to ) );
		}

		$admin_numbers = (string) self::opt( 'admin_numbers', '' );
		if ( 'yes' === self::opt( 'admin_enabled', 'no' ) && '' !== trim( $admin_numbers )
			&& in_array( $to, array( 'processing', 'on-hold' ), true ) && ! $order->get_meta( '_smsjambo_admin_alerted' ) ) {
			$order->update_meta_data( '_smsjambo_admin_alerted', time() );
			$order->save_meta_data();
			$template = self::opt( 'admin_message', '' );
			self::queue( $order->get_id(), 'admin', '' !== trim( $template ) ? $template : self::default_admin_template() );
		}
	}

	/**
	 * Put a message in the background queue. The retry key is made now, so if
	 * the job runs twice SmsJambo still sends it once.
	 */
	public static function queue( $order_id, $to, $template ) {
		$job = array(
			'order_id' => (int) $order_id,
			'to'       => $to,
			'template' => $template,
			'key'      => 'wc-' . SmsJambo_WC_Client::random_key(),
		);
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::ACTION, array( $job ), self::GROUP );
		} else {
			self::run_job( $job );
		}
	}

	/**
	 * The background job: build the message from the order as it is now, send it, note the result.
	 */
	public static function run_job( $job ) {
		$order = wc_get_order( isset( $job['order_id'] ) ? (int) $job['order_id'] : 0 );
		if ( ! $order || ! self::enabled() ) {
			return;
		}
		$admin   = isset( $job['to'] ) && 'admin' === $job['to'];
		$numbers = $admin ? (string) self::opt( 'admin_numbers', '' ) : (string) $order->get_billing_phone();
		$message = self::render( isset( $job['template'] ) ? $job['template'] : '', self::order_vars( $order ) );
		self::send_for_order( $order, $numbers, $message, $admin ? 'admin' : 'customer', isset( $job['key'] ) ? $job['key'] : '' );
	}

	/**
	 * Send and leave an order note either way. The message returned is HTML-escaped.
	 *
	 * @return array{ok: bool, message: string}
	 */
	public static function send_for_order( $order, $numbers, $message, $who = 'customer', $key = '' ) {
		$list = SmsJambo_WC_Client::clean_numbers( $numbers );
		$whom = 'admin' === $who ? __( 'the shop', 'smsjambo-sms-for-woocommerce' ) : implode( ', ', $list );
		if ( ! $list ) {
			$order->add_order_note( __( 'SMS not sent: the order has no phone number.', 'smsjambo-sms-for-woocommerce' ) );
			return array( 'ok' => false, 'message' => esc_html__( 'The order has no phone number.', 'smsjambo-sms-for-woocommerce' ) );
		}
		try {
			$result = self::client()->send( $list, $message, $key );
		} catch ( SmsJambo_WC_Error $e ) {
			/* translators: 1: who the SMS was for, 2: error from SmsJambo */
			$order->add_order_note( sprintf( __( 'SMS to %1$s not sent: %2$s', 'smsjambo-sms-for-woocommerce' ), $whom, $e->getMessage() ) );
			self::log( 'error', 'Order ' . $order->get_id() . ': ' . $e->getMessage() );
			return array( 'ok' => false, 'message' => $e->getMessage() );
		}
		$accepted = (int) ( isset( $result['success_count'] ) ? $result['success_count'] : ( isset( $result['queued_count'] ) ? $result['queued_count'] : 0 ) );
		if ( 0 === $accepted ) {
			$why = esc_html(
				! empty( $result['international_blocked'] )
				? __( 'SmsJambo sends to Ugandan numbers only.', 'smsjambo-sms-for-woocommerce' )
				: ( isset( $result['message'] ) ? (string) $result['message'] : __( 'the number was not accepted.', 'smsjambo-sms-for-woocommerce' ) )
			);
			/* translators: 1: who the SMS was for, 2: reason */
			$order->add_order_note( sprintf( __( 'SMS to %1$s not sent: %2$s', 'smsjambo-sms-for-woocommerce' ), $whom, $why ) );
			return array( 'ok' => false, 'message' => $why );
		}
		$order->add_order_note(
			/* translators: 1: who the SMS was for, 2: the message, 3: SmsJambo reference */
			sprintf( __( 'SMS sent to %1$s through SmsJambo: "%2$s" (reference %3$s)', 'smsjambo-sms-for-woocommerce' ), $whom, $message, isset( $result['reference'] ) ? $result['reference'] : '-' )
		);
		return array( 'ok' => true, 'message' => esc_html__( 'SMS sent.', 'smsjambo-sms-for-woocommerce' ) );
	}

	public static function log( $level, $message ) {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log( $level, $message, array( 'source' => 'smsjambo' ) );
		}
	}
}
