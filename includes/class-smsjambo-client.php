<?php
/**
 * A small client for the SmsJambo SMS API (https://wave.smsjambo.com/developers).
 *
 * The API takes the key as a Bearer token and answers with JSON:
 * {"ok": true, "data": {...}} or {"ok": false, "error": {"code": "...", "message": "..."}}.
 *
 * @package SmsJambo_WC
 */

defined( 'ABSPATH' ) || exit;

/**
 * The API refused a request, or could not be reached.
 * Its message is already HTML-escaped, so it can go into the page as it is.
 */
class SmsJambo_WC_Error extends Exception {

	/** @var string Short code from the API, e.g. "unauthorized". */
	public $error_code;

	/** @var int HTTP status (0 when SmsJambo could not be reached). */
	public $status;

	public function __construct( $message, $error_code = '', $status = 0 ) {
		parent::__construct( $message );
		$this->error_code = $error_code;
		$this->status     = (int) $status;
	}
}

/**
 * Talks to SmsJambo. The HTTP call is a callable so tests can stand in for WordPress.
 */
class SmsJambo_WC_Client {

	const DEFAULT_BASE_URL = 'https://wave.smsjambo.com/api/v1';
	const TIMEOUT          = 20;

	/** @var string */
	private $api_key;

	/** @var string */
	private $base_url;

	/** @var callable (method, url, args) => array{status:int, body:string} or WP_Error-like */
	private $transport;

	public function __construct( $api_key, $base_url = '', $transport = null ) {
		$this->api_key = trim( (string) $api_key );
		if ( '' === $this->api_key ) {
			throw new SmsJambo_WC_Error( esc_html__( 'Add your SmsJambo API key first.', 'smsjambo-sms-for-woocommerce' ), 'no_key' );
		}
		$this->base_url  = self::clean_base_url( $base_url );
		$this->transport = $transport ? $transport : array( $this, 'wp_transport' );
	}

	/**
	 * "https://wave.smsjambo.com/api/v1" from what a person may paste.
	 */
	public static function clean_base_url( $url ) {
		$url = rtrim( trim( (string) $url ), '/' );
		if ( '' === $url ) {
			return self::DEFAULT_BASE_URL;
		}
		$url = preg_replace( '#/(sms|balance)$#', '', $url );
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . $url;
		}
		return $url;
	}

	/**
	 * Phone numbers as a list, without spaces, dashes or brackets, and without repeats.
	 * SmsJambo itself reads local forms such as 0772 123 456.
	 *
	 * @param string|array $numbers Comma or newline separated text, or a list.
	 * @return string[]
	 */
	public static function clean_numbers( $numbers ) {
		if ( is_string( $numbers ) ) {
			$numbers = preg_split( '/[,;\r\n]+/', $numbers );
		}
		$out = array();
		foreach ( (array) $numbers as $raw ) {
			$number = preg_replace( '/[\s\-().]/', '', (string) $raw );
			if ( '' !== $number && ! in_array( $number, $out, true ) ) {
				$out[] = $number;
			}
		}
		return $out;
	}

	/**
	 * @return array{balance: float, currency: string}
	 */
	public function balance() {
		$data = $this->request( 'GET', '/balance' );
		return array(
			'balance'  => (float) ( isset( $data['balance'] ) ? $data['balance'] : 0 ),
			'currency' => isset( $data['currency'] ) ? (string) $data['currency'] : 'UGX',
		);
	}

	/**
	 * Send one message to one or more numbers.
	 *
	 * @param string|array $numbers
	 * @param string       $message
	 * @param string       $idempotency_key The same key on a retry: SmsJambo then sends (and charges) once.
	 * @return array The API's data: status, reference, success_count, failed_count, …
	 */
	public function send( $numbers, $message, $idempotency_key = '' ) {
		$numbers = self::clean_numbers( $numbers );
		$message = trim( (string) $message );
		if ( ! $numbers ) {
			throw new SmsJambo_WC_Error( esc_html__( 'There is no phone number to send to.', 'smsjambo-sms-for-woocommerce' ), 'validation_error' );
		}
		if ( '' === $message ) {
			throw new SmsJambo_WC_Error( esc_html__( 'The message is empty.', 'smsjambo-sms-for-woocommerce' ), 'validation_error' );
		}
		if ( '' === $idempotency_key ) {
			$idempotency_key = 'wc-' . self::random_key();
		}
		return $this->request(
			'POST',
			'/sms',
			array(
				'message'    => $message,
				'recipients' => $numbers,
			),
			array( 'Idempotency-Key' => $idempotency_key ),
			true
		);
	}

	public static function random_key() {
		return function_exists( 'wp_generate_uuid4' ) ? str_replace( '-', '', wp_generate_uuid4() ) : bin2hex( random_bytes( 16 ) );
	}

	private function request( $method, $path, $body = null, $headers = array(), $retry = false ) {
		$args = array(
			'method'  => $method,
			'timeout' => self::TIMEOUT,
			'headers' => array_merge(
				array(
					'Authorization' => 'Bearer ' . $this->api_key,
					'Accept'        => 'application/json',
				),
				$headers
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$attempts = $retry ? 2 : 1;
		for ( $i = 1; $i <= $attempts; $i++ ) {
			$reply = call_user_func( $this->transport, $method, $this->base_url . $path, $args );
			if ( ! isset( $reply['error'] ) ) {
				break;
			}
			if ( $i === $attempts ) {
				throw new SmsJambo_WC_Error( esc_html__( 'Could not reach SmsJambo. Check the internet connection and try again.', 'smsjambo-sms-for-woocommerce' ), 'network' );
			}
		}

		$status  = (int) $reply['status'];
		$decoded = json_decode( (string) $reply['body'], true );
		$friendly = array(
			401 => __( 'SmsJambo did not accept the API key. Copy it again from SmsJambo → Developers.', 'smsjambo-sms-for-woocommerce' ),
			403 => __( 'Your SmsJambo account is suspended. Contact SmsJambo support.', 'smsjambo-sms-for-woocommerce' ),
			429 => __( 'Too many requests to SmsJambo in a minute. Try again shortly.', 'smsjambo-sms-for-woocommerce' ),
		);

		if ( ! is_array( $decoded ) || array_values( $decoded ) === $decoded ) {
			$message = isset( $friendly[ $status ] ) ? $friendly[ $status ]
				/* translators: %d: HTTP status code */
				: sprintf( __( 'Unexpected reply from SmsJambo (HTTP %d). Check the API address.', 'smsjambo-sms-for-woocommerce' ), $status );
			throw new SmsJambo_WC_Error( esc_html( $message ), 'bad_reply', (int) $status );
		}
		if ( ! empty( $decoded['ok'] ) && $status < 400 ) {
			return isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? $decoded['data'] : array();
		}
		$error   = isset( $decoded['error'] ) && is_array( $decoded['error'] ) ? $decoded['error'] : array();
		$message = isset( $friendly[ $status ] ) ? $friendly[ $status ]
			: ( ! empty( $error['message'] ) ? (string) $error['message'] : __( 'SmsJambo refused the request.', 'smsjambo-sms-for-woocommerce' ) );
		$code    = isset( $error['code'] ) ? (string) $error['code'] : '';
		throw new SmsJambo_WC_Error( esc_html( $message ), esc_html( $code ), (int) $status );
	}

	/**
	 * The real HTTP call, through WordPress.
	 *
	 * @return array{status:int, body:string}|array{error:string}
	 */
	public function wp_transport( $method, $url, $args ) {
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return array( 'error' => $response->get_error_message() );
		}
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => (string) wp_remote_retrieve_body( $response ),
		);
	}
}
