<?php
/**
 * Bot protection shared by the contact and newsletter forms.
 * The matching form fields are rendered by src/components/FormProtection.astro.
 */

const FORM_MIN_FILL_MS       = 3000;
const FORM_RATE_LIMIT_MAX    = 10;
const FORM_RATE_LIMIT_WINDOW = 600; // seconds

/**
 * Returns an error message when the submission should be rejected, null when it may continue.
 */
function form_protection_error( array $post, string $ip ): ?string {
	$form    = isset( $post['form'] ) && is_array( $post['form'] ) ? $post['form'] : array();
	$generic = 'Odoslanie sa nepodarilo overiť. Obnovte prosím stránku a skúste to znova, alebo nám napíšte na info@habitat.sk.';

	// Honeypot: the field is invisible to people. It must be present and empty.
	if ( ! isset( $form['subject'] ) || '' !== $form['subject'] ) {
		return $generic;
	}

	// Milliseconds from page load to submit, filled in by JavaScript.
	$elapsed = $form['elapsed'] ?? '';
	if ( ! is_string( $elapsed ) || ! ctype_digit( $elapsed ) || (int) $elapsed < FORM_MIN_FILL_MS ) {
		return $generic;
	}

	$secret = defined( 'TURNSTILE_SECRET_KEY' ) ? (string) constant( 'TURNSTILE_SECRET_KEY' ) : '';
	if ( '' !== $secret ) {
		$token = $post['cf-turnstile-response'] ?? '';
		if ( ! is_string( $token ) || '' === $token ) {
			return 'Overenie proti spamu ešte nie je dokončené. Počkajte prosím chvíľu a skúste to znova, alebo nám napíšte na info@habitat.sk.';
		}
		if ( ! turnstile_token_valid( $secret, $token ) ) {
			return $generic;
		}
	}

	// Last, so that bots rejected above cannot use up the limit of a shared IP.
	if ( form_rate_limited( $ip ) ) {
		return 'Príliš veľa pokusov za krátky čas. Skúste to prosím o 10 minút, alebo nám napíšte na info@habitat.sk.';
	}

	return null;
}

/**
 * Lets the submission through when Cloudflare is unreachable or our secret is wrong:
 * losing real enquiries would be worse than some spam. Such cases are logged.
 */
function turnstile_token_valid( string $secret, string $token ): bool {
	$curl = curl_init( 'https://challenges.cloudflare.com/turnstile/v0/siteverify' );
	curl_setopt_array(
		$curl,
		array(
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => http_build_query(
				array(
					'secret'   => $secret,
					'response' => $token,
				)
			),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT        => 10,
		)
	);
	$body   = curl_exec( $curl );
	$result = is_string( $body ) ? json_decode( $body, true ) : null;

	if ( ! is_array( $result ) || ! isset( $result['success'] ) ) {
		error_log( 'Turnstile: siteverify unavailable: ' . curl_error( $curl ) );
		return true;
	}
	if ( true === $result['success'] ) {
		return true;
	}

	$our_fault = array( 'missing-input-secret', 'invalid-input-secret', 'internal-error' );
	$codes     = (array) ( $result['error-codes'] ?? array() );
	if ( array_intersect( $our_fault, $codes ) ) {
		error_log( 'Turnstile: verification skipped: ' . implode( ', ', $codes ) );
		return true;
	}
	return false;
}

/**
 * Counts submissions per IP in the system temp directory (the web root is wiped by deploys).
 */
function form_rate_limited( string $ip ): bool {
	// A private address means we only see the hosting's proxy, i.e. all visitors at once.
	if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
		return false;
	}

	$handle = @fopen( sys_get_temp_dir() . '/habitat-form-' . sha1( __DIR__ . $ip ), 'c+' );
	if ( ! $handle ) {
		return false;
	}
	flock( $handle, LOCK_EX );

	$now   = time();
	$times = json_decode( (string) stream_get_contents( $handle ), true );
	$times = array_filter(
		is_array( $times ) ? $times : array(),
		function ( $time ) use ( $now ) {
			return $time > $now - FORM_RATE_LIMIT_WINDOW;
		}
	);

	$limited = count( $times ) >= FORM_RATE_LIMIT_MAX;
	if ( ! $limited ) {
		$times[] = $now;
		ftruncate( $handle, 0 );
		rewind( $handle );
		fwrite( $handle, json_encode( array_values( $times ) ) );
	}
	fclose( $handle );

	return $limited;
}
