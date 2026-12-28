<?php
/**
 * Admin: the balance check and test SMS on the settings page, and a
 * "Send SMS" box on each order.
 *
 * @package SmsJambo_WC
 */

defined( 'ABSPATH' ) || exit;

class SmsJambo_WC_Admin {

	const NONCE = 'smsjambo_wc';

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'wp_ajax_smsjambo_wc_check', array( __CLASS__, 'ajax_check' ) );
		add_action( 'wp_ajax_smsjambo_wc_test', array( __CLASS__, 'ajax_test' ) );
		add_action( 'wp_ajax_smsjambo_wc_order_sms', array( __CLASS__, 'ajax_order_sms' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SMSJAMBO_WC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=smsjambo' ) ) . '">' . esc_html__( 'Settings', 'smsjambo-sms-for-woocommerce' ) . '</a>' );
		return $links;
	}

	private static function order_screen() {
		return function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
	}

	public static function assets( $hook ) {
		$screen      = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$on_settings = 'woocommerce_page_wc-settings' === $hook && isset( $_GET['tab'] ) && 'smsjambo' === $_GET['tab']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which page gets the script.
		$on_order    = $screen && in_array( $screen->id, array( self::order_screen(), 'shop_order' ), true );
		if ( ! $on_settings && ! $on_order ) {
			return;
		}
		wp_enqueue_style( 'smsjambo-wc-admin', plugins_url( 'assets/admin.css', SMSJAMBO_WC_FILE ), array(), SMSJAMBO_WC_VERSION );
		wp_enqueue_script( 'smsjambo-wc-admin', plugins_url( 'assets/admin.js', SMSJAMBO_WC_FILE ), array( 'jquery' ), SMSJAMBO_WC_VERSION, true );
		wp_localize_script(
			'smsjambo-wc-admin',
			'smsjamboWc',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'i18n'    => array(
					'working'    => __( 'Working…', 'smsjambo-sms-for-woocommerce' ),
					'noNumber'   => __( 'Enter a phone number first.', 'smsjambo-sms-for-woocommerce' ),
					'noMessage'  => __( 'Write a message first.', 'smsjambo-sms-for-woocommerce' ),
					'failed'     => __( 'That did not work. Try again.', 'smsjambo-sms-for-woocommerce' ),
					/* translators: %s: phone number */
					'confirmTest' => __( 'Send a real SMS to %s? It is charged to your SmsJambo balance.', 'smsjambo-sms-for-woocommerce' ),
					/* translators: 1: characters used, 2: SMS parts */
					'counter'    => __( '%1$d characters, %2$d SMS', 'smsjambo-sms-for-woocommerce' ),
				),
			)
		);
	}

	/*
	 * Every message sent back to the page is HTML-escaped here or where it was
	 * made (SmsJambo_WC_Error), and admin.js shows it as HTML.
	 */

	/**
	 * Stop unless the user may do this. (Each handler checks the nonce itself first.)
	 */
	private static function require_cap( $capability ) {
		if ( ! current_user_can( $capability ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You are not allowed to do that.', 'smsjambo-sms-for-woocommerce' ) ), 403 );
		}
	}

	public static function ajax_check() {
		check_ajax_referer( self::NONCE, 'nonce' );
		self::require_cap( 'manage_woocommerce' );
		try {
			$balance = SmsJambo_WC_Notifier::client()->balance();
		} catch ( SmsJambo_WC_Error $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
		wp_send_json_success(
			array(
				/* translators: %s: balance, e.g. UGX 12,500 */
				'message' => esc_html( sprintf( __( 'Connected. Balance: %s', 'smsjambo-sms-for-woocommerce' ), $balance['currency'] . ' ' . number_format_i18n( $balance['balance'] ) ) ),
			)
		);
	}

	public static function ajax_test() {
		check_ajax_referer( self::NONCE, 'nonce' );
		self::require_cap( 'manage_woocommerce' );
		$number = isset( $_POST['number'] ) ? sanitize_text_field( wp_unslash( $_POST['number'] ) ) : '';
		$shop   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		try {
			/* translators: %s: shop name */
			$result = SmsJambo_WC_Notifier::client()->send( $number, sprintf( __( 'Test message from %s through SmsJambo. Your order SMS are set up.', 'smsjambo-sms-for-woocommerce' ), $shop ) );
		} catch ( SmsJambo_WC_Error $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
		if ( empty( $result['success_count'] ) && empty( $result['queued_count'] ) ) {
			wp_send_json_error( array( 'message' => ! empty( $result['international_blocked'] ) ? esc_html__( 'SmsJambo sends to Ugandan numbers only.', 'smsjambo-sms-for-woocommerce' ) : esc_html__( 'SmsJambo did not accept that number.', 'smsjambo-sms-for-woocommerce' ) ) );
		}
		/* translators: %s: SmsJambo reference */
		wp_send_json_success( array( 'message' => esc_html( sprintf( __( 'Sent. Reference: %s', 'smsjambo-sms-for-woocommerce' ), isset( $result['reference'] ) ? $result['reference'] : '-' ) ) ) );
	}

	public static function meta_box() {
		foreach ( array_unique( array( self::order_screen(), 'shop_order' ) ) as $screen ) {
			add_meta_box( 'smsjambo-wc-order', __( 'Send SMS', 'smsjambo-sms-for-woocommerce' ), array( __CLASS__, 'render_meta_box' ), $screen, 'side', 'default' );
		}
	}

	/**
	 * @param WP_Post|WC_Order $post_or_order
	 */
	public static function render_meta_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}
		if ( ! SmsJambo_WC_Notifier::enabled() ) {
			printf(
				'<p>%s <a href="%s">%s</a></p>',
				esc_html__( 'SmsJambo is not set up yet.', 'smsjambo-sms-for-woocommerce' ),
				esc_url( admin_url( 'admin.php?page=wc-settings&tab=smsjambo' ) ),
				esc_html__( 'Set it up', 'smsjambo-sms-for-woocommerce' )
			);
			return;
		}
		$phone = (string) $order->get_billing_phone();
		?>
		<div class="smsjambo-order-box" data-order="<?php echo esc_attr( $order->get_id() ); ?>">
			<?php if ( '' === $phone ) : ?>
				<p><?php esc_html_e( 'This order has no billing phone number.', 'smsjambo-sms-for-woocommerce' ); ?></p>
			<?php else : ?>
				<p class="smsjambo-to"><?php echo esc_html_x( 'To', 'SMS recipient', 'smsjambo-sms-for-woocommerce' ); ?> <strong><?php echo esc_html( $phone ); ?></strong></p>
				<textarea class="smsjambo-message" rows="4" maxlength="640" placeholder="<?php esc_attr_e( 'Write a message to the customer', 'smsjambo-sms-for-woocommerce' ); ?>"></textarea>
				<p><button type="button" class="button button-primary" data-smsjambo-order-send><?php esc_html_e( 'Send SMS', 'smsjambo-sms-for-woocommerce' ); ?></button></p>
				<p class="smsjambo-result" data-smsjambo-order-result></p>
				<p class="description"><?php esc_html_e( 'You can use {first_name} and {order_number}. A copy is kept in the order notes.', 'smsjambo-sms-for-woocommerce' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function ajax_order_sms() {
		check_ajax_referer( self::NONCE, 'nonce' );
		self::require_cap( 'edit_shop_orders' );
		$order   = wc_get_order( isset( $_POST['order'] ) ? absint( $_POST['order'] ) : 0 );
		$message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Order not found.', 'smsjambo-sms-for-woocommerce' ) ) );
		}
		if ( ! SmsJambo_WC_Notifier::enabled() ) {
			wp_send_json_error( array( 'message' => esc_html__( 'SmsJambo is not set up yet.', 'smsjambo-sms-for-woocommerce' ) ) );
		}
		$text = SmsJambo_WC_Notifier::render( $message, SmsJambo_WC_Notifier::order_vars( $order ) );
		if ( '' === $text ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Write a message first.', 'smsjambo-sms-for-woocommerce' ) ) );
		}
		$result = SmsJambo_WC_Notifier::send_for_order( $order, $order->get_billing_phone(), $text );
		if ( $result['ok'] ) {
			wp_send_json_success( $result );
		}
		wp_send_json_error( $result );
	}
}
