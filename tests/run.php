<?php
/**
 * Run: php tests/run.php
 */
require __DIR__ . '/bootstrap.php';

$pass = 0;
$fail = 0;
function check( $what, $ok ) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $what . "\n";
}
function throws( callable $f, $contains ) {
	try { $f(); } catch ( SmsJambo_WC_Error $e ) { return false !== strpos( $e->getMessage(), $contains ) ? $e : null; }
	return null;
}

/** A transport that answers with the replies given and records requests. */
function transport( array $replies, array &$calls ) {
	return function ( $method, $url, $args ) use ( &$replies, &$calls ) {
		$calls[] = compact( 'method', 'url', 'args' );
		return array_shift( $replies );
	};
}
function ok_reply( array $data ) { return array( 'status' => 200, 'body' => json_encode( array( 'ok' => true, 'data' => $data ) ) ); }

// ── Client ─────────────────────────────────────────────────────────────────
check( 'base address is tidied', SmsJambo_WC_Client::clean_base_url( 'wave.smsjambo.com/api/v1/sms/' ) === 'https://wave.smsjambo.com/api/v1' && SmsJambo_WC_Client::clean_base_url( '' ) === SmsJambo_WC_Client::DEFAULT_BASE_URL );
check( 'numbers are split, cleaned and unique', SmsJambo_WC_Client::clean_numbers( "0772 123 456, +256-701-234-567\n0772123456" ) === array( '0772123456', '+256701234567' ) );

$calls = array();
$c     = new SmsJambo_WC_Client( ' key123 ', '', transport( array( ok_reply( array( 'status' => 'submitted', 'reference' => 'r1', 'success_count' => 1 ) ) ), $calls ) );
$r     = $c->send( '0772 123 456', ' Hello ', 'wc-abc' );
$a     = $calls[0]['args'];
check( 'send posts JSON to /sms with the key and retry key', 'POST' === $calls[0]['method'] && 'https://wave.smsjambo.com/api/v1/sms' === $calls[0]['url']
	&& 'Bearer key123' === $a['headers']['Authorization'] && 'wc-abc' === $a['headers']['Idempotency-Key']
	&& json_decode( $a['body'], true ) === array( 'message' => 'Hello', 'recipients' => array( '0772123456' ) ) && 'r1' === $r['reference'] );

$calls = array();
$c     = new SmsJambo_WC_Client( 'k', '', transport( array( array( 'error' => 'reset' ), ok_reply( array( 'success_count' => 1 ) ) ), $calls ) );
$c->send( '0772123456', 'Hi' );
check( 'a dropped connection is retried once with the same key', 2 === count( $calls ) && $calls[0]['args']['headers']['Idempotency-Key'] === $calls[1]['args']['headers']['Idempotency-Key'] );

$calls = array();
$c     = new SmsJambo_WC_Client( 'k', '', transport( array( array( 'error' => 'x' ), array( 'error' => 'x' ) ), $calls ) );
check( 'no connection twice gives a plain message', (bool) throws( function () use ( $c ) { $c->send( '0772123456', 'Hi' ); }, 'Could not reach SmsJambo' ) );

foreach ( array(
	array( 401, '{"ok":false,"error":{"code":"unauthorized","message":"A valid API key is required."}}', 'did not accept the API key' ),
	array( 402, '{"ok":false,"error":{"code":"send_failed","message":"Insufficient balance."}}', 'Insufficient balance.' ),
	array( 500, '<html>oops</html>', 'Unexpected reply from SmsJambo (HTTP 500)' ),
	array( 200, '["a list"]', 'Unexpected reply' ),
) as $case ) {
	$calls = array();
	$c     = new SmsJambo_WC_Client( 'k', '', transport( array( array( 'status' => $case[0], 'body' => $case[1] ) ), $calls ) );
	$e     = throws( function () use ( $c ) { $c->send( '0772123456', 'Hi' ); }, $case[2] );
	check( "HTTP {$case[0]} gives a readable error", $e && $e->status === $case[0] );
}

$calls = array();
$c     = new SmsJambo_WC_Client( 'k', '', transport( array( array( 'status' => 400, 'body' => '{"ok":false,"error":{"code":"x","message":"<b>Bad</b> number"}}' ) ), $calls ) );
check( 'a message from SmsJambo arrives HTML-escaped', (bool) throws( function () use ( $c ) { $c->send( '0772123456', 'Hi' ); }, '&lt;b&gt;Bad&lt;/b&gt; number' ) );

$calls = array();
$c     = new SmsJambo_WC_Client( 'k', '', transport( array( ok_reply( array( 'balance' => '12500.5', 'currency' => 'UGX' ) ) ), $calls ) );
check( 'balance is read with GET and no body', $c->balance() === array( 'balance' => 12500.5, 'currency' => 'UGX' ) && 'GET' === $calls[0]['method'] && ! isset( $calls[0]['args']['body'] ) );
check( 'nothing without a key, number or text', throws( function () { new SmsJambo_WC_Client( '' ); }, 'API key' ) && throws( function () use ( $c ) { $c->send( '', 'Hi' ); }, 'no phone' ) && throws( function () use ( $c ) { $c->send( '0772123456', ' ' ); }, 'empty' ) );

// ── Messages ───────────────────────────────────────────────────────────────
$order = new Fake_Order( array() );
$vars  = SmsJambo_WC_Notifier::order_vars( $order );
check( 'placeholders are filled', SmsJambo_WC_Notifier::render( SmsJambo_WC_Notifier::default_template( 'processing' ), $vars )
	=== 'Hi Grace, we have received your order #101 of UGX 185,000. We are preparing it now. - Kampala Shoes & Bags' );
check( 'unknown placeholders and double spaces are removed', SmsJambo_WC_Notifier::render( 'Hi {first_name} {nope}  there', $vars ) === 'Hi Grace there' );
check( 'a custom status gets a sensible default', false !== strpos( SmsJambo_WC_Notifier::render( SmsJambo_WC_Notifier::default_template( 'shipped' ), $vars ), 'is now processing' ) );
check( 'no first name reads "Hi there"', 0 === strpos( SmsJambo_WC_Notifier::render( '{first_name}', SmsJambo_WC_Notifier::order_vars( new Fake_Order( array( 'first' => '' ) ) ) ), 'there' ) );

// ── Order status changes ───────────────────────────────────────────────────
function reset_site( array $options ) {
	$GLOBALS['t_options'] = $options + array( 'smsjambo_wc_enabled' => 'yes', 'smsjambo_wc_api_key' => 'k' );
	$GLOBALS['t_jobs']    = array();
}
reset_site( array() );
SmsJambo_WC_Notifier::status_changed( 101, 'pending', 'processing', $order );
check( 'Processing sends by default (queued, not sent during checkout)', 1 === count( $GLOBALS['t_jobs'] ) && 'smsjambo_wc_send' === $GLOBALS['t_jobs'][0][0] && 'customer' === $GLOBALS['t_jobs'][0][1][0]['to'] );
reset_site( array() );
SmsJambo_WC_Notifier::status_changed( 101, 'processing', 'cancelled', $order );
check( 'Cancelled is off by default', array() === $GLOBALS['t_jobs'] );
reset_site( array( 'smsjambo_wc_status_cancelled_enabled' => 'yes', 'smsjambo_wc_status_cancelled_message' => 'Sorry {first_name}' ) );
SmsJambo_WC_Notifier::status_changed( 101, 'processing', 'cancelled', $order );
check( 'a status switched on uses its own message', 'Sorry {first_name}' === $GLOBALS['t_jobs'][0][1][0]['template'] );
reset_site( array( 'smsjambo_wc_enabled' => 'no' ) );
SmsJambo_WC_Notifier::status_changed( 101, 'pending', 'processing', $order );
check( 'nothing is queued while the plugin is off', array() === $GLOBALS['t_jobs'] );

reset_site( array( 'smsjambo_wc_admin_enabled' => 'yes', 'smsjambo_wc_admin_numbers' => '0701234567', 'smsjambo_wc_status_processing_enabled' => 'no' ) );
$fresh = new Fake_Order( array( 'id' => 202 ) );
SmsJambo_WC_Notifier::status_changed( 202, 'pending', 'on-hold', $fresh );
SmsJambo_WC_Notifier::status_changed( 202, 'on-hold', 'processing', $fresh );
check( 'the shop alert goes once per order', 1 === count( $GLOBALS['t_jobs'] ) && 'admin' === $GLOBALS['t_jobs'][0][1][0]['to'] );
$k1 = $GLOBALS['t_jobs'][0][1][0]['key'];
check( 'each queued job carries its own retry key', 0 === strpos( $k1, 'wc-' ) && strlen( $k1 ) > 20 );

// ── The background job ─────────────────────────────────────────────────────
$GLOBALS['t_orders'][101] = $order;

/** Run one queued job against a fake SmsJambo reply; returns the requests made. */
function run_job_with( array $job, array $reply ) {
	$calls                            = array();
	SmsJambo_WC_Notifier::$transport  = transport( array( $reply ), $calls );
	SmsJambo_WC_Notifier::run_job( $job );
	return $calls;
}

reset_site( array() );
$order->notes = array();
$calls        = run_job_with( array( 'order_id' => 101, 'to' => 'customer', 'template' => 'Hi {first_name}, order #{order_number}', 'key' => 'wc-k1' ), ok_reply( array( 'status' => 'submitted', 'reference' => 'ref9', 'success_count' => 1 ) ) );
$body         = json_decode( $calls[0]['args']['body'], true );
check( 'the job sends the filled message to the billing phone with its key', array( 'message' => 'Hi Grace, order #101', 'recipients' => array( '0772123456' ) ) === $body && 'wc-k1' === $calls[0]['args']['headers']['Idempotency-Key'] );
check( 'a sent SMS is noted on the order with the reference', 1 === count( $order->notes ) && false !== strpos( $order->notes[0], 'ref9' ) && false !== strpos( $order->notes[0], '0772123456' ) );

$order->notes = array();
run_job_with( array( 'order_id' => 101, 'to' => 'customer', 'template' => 'Hi', 'key' => 'k' ), array( 'status' => 402, 'body' => '{"ok":false,"error":{"code":"send_failed","message":"Insufficient balance."}}' ) );
check( 'a refusal is noted with the reason and logged', false !== strpos( $order->notes[0], 'not sent: Insufficient balance.' ) && 'error' === end( $GLOBALS['t_logs'] )[0] );

$order->notes = array();
run_job_with( array( 'order_id' => 101, 'to' => 'customer', 'template' => 'Hi', 'key' => 'k' ), ok_reply( array( 'status' => 'submitted', 'success_count' => 0, 'international_blocked' => 1 ) ) );
check( 'a foreign number is noted as Uganda-only', false !== strpos( $order->notes[0], 'Ugandan numbers only' ) );

$GLOBALS['t_orders'][303] = new Fake_Order( array( 'id' => 303, 'phone' => '' ) );
$calls                    = run_job_with( array( 'order_id' => 303, 'to' => 'customer', 'template' => 'Hi', 'key' => 'k' ), ok_reply( array() ) );
check( 'an order without a phone is noted and nothing is sent', array() === $calls && false !== strpos( $GLOBALS['t_orders'][303]->notes[0], 'no phone number' ) );

reset_site( array( 'smsjambo_wc_admin_numbers' => '0701234567, 0752 000 111' ) );
$order->notes = array();
$calls        = run_job_with( array( 'order_id' => 101, 'to' => 'admin', 'template' => SmsJambo_WC_Notifier::default_admin_template(), 'key' => 'k' ), ok_reply( array( 'success_count' => 2 ) ) );
$body         = json_decode( $calls[0]['args']['body'], true );
check( 'the shop alert goes to the shop numbers, not the customer', array( '0701234567', '0752000111' ) === $body['recipients'] && false !== strpos( $body['message'], 'Grace Nakato' ) && false !== strpos( $order->notes[0], 'the shop' ) );

reset_site( array( 'smsjambo_wc_enabled' => 'no' ) );
$calls = run_job_with( array( 'order_id' => 101, 'to' => 'customer', 'template' => 'Hi', 'key' => 'k' ), ok_reply( array() ) );
check( 'a job queued before the plugin was switched off does not send', array() === $calls );

echo "\n{$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
