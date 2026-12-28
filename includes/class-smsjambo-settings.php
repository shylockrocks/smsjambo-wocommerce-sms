<?php
/**
 * WooCommerce → Settings → SmsJambo.
 *
 * @package SmsJambo_WC
 */

defined( 'ABSPATH' ) || exit;

class SmsJambo_WC_Settings extends WC_Settings_Page {

	public function __construct() {
		$this->id    = 'smsjambo';
		$this->label = __( 'SmsJambo SMS', 'smsjambo-sms-for-woocommerce' );
		parent::__construct();

		add_action( 'woocommerce_admin_field_smsjambo_secret', array( __CLASS__, 'render_secret' ) );
		add_action( 'woocommerce_admin_field_smsjambo_tools', array( __CLASS__, 'render_tools' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_smsjambo_wc_api_key', array( __CLASS__, 'keep_saved_key' ), 10, 3 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_smsjambo_wc_api_base_url', array( __CLASS__, 'clean_base_url' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_smsjambo_wc_admin_numbers', array( __CLASS__, 'clean_numbers' ) );
	}

	/**
	 * WooCommerce asks for this page's settings here (the base class applies the usual filter).
	 */
	protected function get_settings_for_default_section() {
		return $this->settings();
	}

	private function settings() {
		$tags     = '<code>' . implode( '</code> <code>', SmsJambo_WC_Notifier::placeholders() ) . '</code>';
		$settings = array(
			array(
				'title' => __( 'SmsJambo connection', 'smsjambo-sms-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => sprintf(
					/* translators: %s: link to the SmsJambo developer page */
					__( 'Send SMS to your customers in Uganda through your SmsJambo account. Get your API key in SmsJambo under %s.', 'smsjambo-sms-for-woocommerce' ),
					'<a href="https://wave.smsjambo.com/developers" target="_blank" rel="noopener noreferrer">Developers</a>'
				),
				'id'    => 'smsjambo_wc_connection',
			),
			array(
				'title'   => __( 'Enable', 'smsjambo-sms-for-woocommerce' ),
				'desc'    => __( 'Send order SMS through SmsJambo', 'smsjambo-sms-for-woocommerce' ),
				'id'      => 'smsjambo_wc_enabled',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'title' => __( 'API key', 'smsjambo-sms-for-woocommerce' ),
				'id'    => 'smsjambo_wc_api_key',
				'type'  => 'smsjambo_secret',
			),
			array(
				'title'       => __( 'API address', 'smsjambo-sms-for-woocommerce' ),
				'desc'        => __( 'Leave as it is, unless your SmsJambo partner gave you another address.', 'smsjambo-sms-for-woocommerce' ),
				'id'          => 'smsjambo_wc_api_base_url',
				'type'        => 'text',
				'default'     => SmsJambo_WC_Client::DEFAULT_BASE_URL,
				'placeholder' => SmsJambo_WC_Client::DEFAULT_BASE_URL,
				'css'         => 'min-width: 360px;',
			),
			array(
				'title'     => __( 'Check and test', 'smsjambo-sms-for-woocommerce' ),
				'id'        => 'smsjambo_wc_tools',
				'type'      => 'smsjambo_tools',
				'is_option' => false,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'smsjambo_wc_connection',
			),
			array(
				'title' => __( 'SMS to customers', 'smsjambo-sms-for-woocommerce' ),
				'type'  => 'title',
				/* translators: %s: list of placeholders */
				'desc'  => sprintf( __( 'Sent to the billing phone when an order reaches each status. You can use %s. One SMS holds 160 characters; longer messages are charged as more than one.', 'smsjambo-sms-for-woocommerce' ), $tags ),
				'id'    => 'smsjambo_wc_customer',
			),
		);

		foreach ( self::statuses() as $status => $label ) {
			$settings[] = array(
				/* translators: %s: order status, e.g. Processing */
				'title'   => sprintf( __( 'Order %s', 'smsjambo-sms-for-woocommerce' ), $label ),
				/* translators: %s: order status, e.g. processing */
				'desc'    => sprintf( __( 'Send an SMS when an order becomes %s', 'smsjambo-sms-for-woocommerce' ), strtolower( $label ) ),
				'id'      => 'smsjambo_wc_status_' . $status . '_enabled',
				'type'    => 'checkbox',
				'default' => SmsJambo_WC_Notifier::on_by_default( $status ) ? 'yes' : 'no',
			);
			$settings[] = array(
				'title'             => '',
				'id'                => 'smsjambo_wc_status_' . $status . '_message',
				'type'              => 'textarea',
				'default'           => SmsJambo_WC_Notifier::default_template( $status ),
				'css'               => 'width: 100%; max-width: 560px; height: 64px;',
				'class'             => 'smsjambo-message',
				'custom_attributes' => array( 'maxlength' => 640 ),
			);
		}

		$settings[] = array(
			'type' => 'sectionend',
			'id'   => 'smsjambo_wc_customer',
		);
		$settings[] = array(
			'title' => __( 'New order alerts to the shop', 'smsjambo-sms-for-woocommerce' ),
			'type'  => 'title',
			'desc'  => __( 'An SMS to you or your staff when a new order is placed (once per order, when it becomes Processing or On hold).', 'smsjambo-sms-for-woocommerce' ),
			'id'    => 'smsjambo_wc_admin',
		);
		$settings[] = array(
			'title'   => __( 'Enable', 'smsjambo-sms-for-woocommerce' ),
			'desc'    => __( 'Send new order alerts', 'smsjambo-sms-for-woocommerce' ),
			'id'      => 'smsjambo_wc_admin_enabled',
			'type'    => 'checkbox',
			'default' => 'no',
		);
		$settings[] = array(
			'title'       => __( 'Phone numbers', 'smsjambo-sms-for-woocommerce' ),
			'desc'        => __( 'Separate several numbers with commas.', 'smsjambo-sms-for-woocommerce' ),
			'id'          => 'smsjambo_wc_admin_numbers',
			'type'        => 'text',
			'placeholder' => '0772 123 456, 0701 234 567',
			'css'         => 'min-width: 360px;',
		);
		$settings[] = array(
			'title'             => __( 'Message', 'smsjambo-sms-for-woocommerce' ),
			'id'                => 'smsjambo_wc_admin_message',
			'type'              => 'textarea',
			'default'           => SmsJambo_WC_Notifier::default_admin_template(),
			'css'               => 'width: 100%; max-width: 560px; height: 64px;',
			'class'             => 'smsjambo-message',
			'custom_attributes' => array( 'maxlength' => 640 ),
		);
		$settings[] = array(
			'type' => 'sectionend',
			'id'   => 'smsjambo_wc_admin',
		);
		return $settings;
	}

	/**
	 * Order statuses an SMS can follow, without the "wc-" prefix.
	 */
	public static function statuses() {
		$out = array();
		foreach ( wc_get_order_statuses() as $key => $label ) {
			$status = 0 === strpos( $key, 'wc-' ) ? substr( $key, 3 ) : $key;
			if ( ! in_array( $status, SmsJambo_WC_Notifier::SKIP_STATUSES, true ) ) {
				$out[ $status ] = $label;
			}
		}
		return $out;
	}

	/**
	 * The API key box: never prints the saved key back into the page.
	 */
	public static function render_secret( $value ) {
		$saved = '' !== (string) get_option( $value['id'], '' );
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><label for="<?php echo esc_attr( $value['id'] ); ?>"><?php echo esc_html( $value['title'] ); ?></label></th>
			<td class="forminp">
				<input type="password" name="<?php echo esc_attr( $value['id'] ); ?>" id="<?php echo esc_attr( $value['id'] ); ?>" value="" autocomplete="new-password" style="min-width: 360px;"
					placeholder="<?php echo esc_attr( $saved ? __( 'Saved. Leave blank to keep it.', 'smsjambo-sms-for-woocommerce' ) : __( 'Paste your SmsJambo API key', 'smsjambo-sms-for-woocommerce' ) ); ?>" />
				<p class="description"><?php echo $saved ? esc_html__( 'A key is saved. Paste a new one only to replace it.', 'smsjambo-sms-for-woocommerce' ) : esc_html__( 'Find it in SmsJambo under Developers.', 'smsjambo-sms-for-woocommerce' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * A blank key box means "keep the saved key".
	 */
	public static function keep_saved_key( $value, $option = array(), $raw = '' ) {
		$value = trim( (string) $value );
		return '' === $value ? (string) get_option( 'smsjambo_wc_api_key', '' ) : $value;
	}

	public static function clean_base_url( $value ) {
		$url = SmsJambo_WC_Client::clean_base_url( $value );
		return 0 === strpos( $url, 'https://' ) ? esc_url_raw( $url ) : SmsJambo_WC_Client::DEFAULT_BASE_URL;
	}

	public static function clean_numbers( $value ) {
		return implode( ', ', SmsJambo_WC_Client::clean_numbers( (string) $value ) );
	}

	/**
	 * Balance check and test SMS (handled by SmsJambo_WC_Admin over admin-ajax).
	 */
	public static function render_tools( $value ) {
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html( $value['title'] ); ?></th>
			<td class="forminp smsjambo-tools">
				<p>
					<button type="button" class="button" data-smsjambo-check><?php esc_html_e( 'Check connection and balance', 'smsjambo-sms-for-woocommerce' ); ?></button>
					<span class="smsjambo-result" data-smsjambo-check-result></span>
				</p>
				<p>
					<input type="tel" data-smsjambo-test-number placeholder="0772 123 456" style="width: 180px;" />
					<button type="button" class="button" data-smsjambo-test><?php esc_html_e( 'Send test SMS', 'smsjambo-sms-for-woocommerce' ); ?></button>
					<span class="smsjambo-result" data-smsjambo-test-result></span>
				</p>
				<p class="description"><?php esc_html_e( 'Save your settings first. A test SMS is charged like any other.', 'smsjambo-sms-for-woocommerce' ); ?></p>
			</td>
		</tr>
		<?php
	}
}

return new SmsJambo_WC_Settings();
