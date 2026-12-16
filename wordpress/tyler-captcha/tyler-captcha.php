<?php
/**
 * Plugin Name:       Tyler Captcha
 * Plugin URI:        https://tylercaptcha.com/en/integrations/
 * Description:       Invisible captcha for the login, registration, lost password and comment forms, WooCommerce accounts and Contact Form 7.
 * Version:           0.5.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Tyler Captcha
 * Author URI:        https://tylercaptcha.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tyler-captcha
 *
 * Constants, all optional, for wp-config.php:
 *   TYLER_DISABLED   true turns the plugin off (locked out of the admin)
 *   TYLER_SITE_KEY, TYLER_SECRET   replace the keys saved in the settings
 *   TYLER_URL        address of the Tyler API (the client script is then loaded from it too)
 */

namespace Tyler_Captcha;

defined( 'ABSPATH' ) || exit;

const OPTION = 'tyler_captcha';
// Per form: is the protection on in the Tyler console? Learned from each verification, see decide(). The WooCommerce
// forms have their own entries (woocommerce_login…), next to those of the WordPress forms of the same type
const ENFORCED = 'tyler_captcha_enforced';
// Set while Tyler Captcha answers that the monthly quota is reached (forms let through, see quota_reached())
const QUOTA = 'tyler_captcha_quota';
// Decisions per day and form, for the dashboard (counts only, the last 31 days)
const STATS = 'tyler_captcha_stats';
// Outcome of the last check of the saved keys: valid, invalid, mismatch or unreachable
const KEYS = 'tyler_captcha_keys';

add_action( 'init', __NAMESPACE__ . '\init' );
if ( is_admin() ) {
	require __DIR__ . '/admin.php';
}

function init() {
	if ( ( defined( 'TYLER_DISABLED' ) && TYLER_DISABLED ) || ! site_key() || ! secret() ) {
		return;
	}
	add_filter( 'script_loader_tag', __NAMESPACE__ . '\script_tag', 10, 2 );
	add_action( 'deleted_user', __NAMESPACE__ . '\forget_account' );

	if ( form_enabled( 'login' ) ) {
		add_action( 'login_form', function () { echo form_marker( 'login' ); } );   // phpcs:ignore WordPress.Security.EscapeOutput
		add_filter( 'login_form_middle', function ( $html ) { return $html . form_marker( 'login' ); } );   // wp_login_form()
		add_action( 'woocommerce_login_form', function () { echo form_marker( 'login' ); } );   // phpcs:ignore WordPress.Security.EscapeOutput
		add_filter( 'authenticate', __NAMESPACE__ . '\check_login', PHP_INT_MAX, 3 );
	}
	if ( form_enabled( 'signup' ) ) {
		add_action( 'register_form', function () { echo form_marker( 'signup' ); } );   // phpcs:ignore WordPress.Security.EscapeOutput
		add_filter( 'registration_errors', __NAMESPACE__ . '\check_signup', 10, 3 );
		add_action( 'woocommerce_register_form', function () { echo form_marker( 'signup' ); } );   // phpcs:ignore WordPress.Security.EscapeOutput
		add_filter( 'woocommerce_process_registration_errors', __NAMESPACE__ . '\check_woocommerce_signup', 10, 4 );
	}
	if ( form_enabled( 'password_reset' ) ) {
		add_action( 'lostpassword_form', function () { echo form_marker( 'password_reset' ); } );   // phpcs:ignore WordPress.Security.EscapeOutput
		add_action( 'woocommerce_lostpassword_form', function () { echo form_marker( 'password_reset' ); } );   // phpcs:ignore WordPress.Security.EscapeOutput
		add_action( 'lostpassword_post', __NAMESPACE__ . '\check_password_reset', 10, 2 );   // WooCommerce fires it too
	}
	if ( form_enabled( 'comment' ) ) {
		add_action( 'comment_form', function () { echo form_marker( 'comment' ); } );   // phpcs:ignore WordPress.Security.EscapeOutput
		add_action( 'pre_comment_on_post', __NAMESPACE__ . '\check_comment' );
	}
	if ( defined( 'WPCF7_VERSION' ) && form_enabled( 'contact_form_7' ) ) {
		add_filter( 'wpcf7_form_additional_atts', __NAMESPACE__ . '\cf7_attributes' );
		add_filter( 'wpcf7_spam', __NAMESPACE__ . '\check_cf7', 10, 2 );
		add_filter( 'wpcf7_display_message', __NAMESPACE__ . '\cf7_message', 10, 2 );
	}
}

// ------------------------------------------------------------------ settings

function settings(): array {
	return (array) get_option( OPTION, array() ) + array(
		'site_key' => '',
		'secret'   => '',
		'forms'    => array_keys( forms() ),
		// The forms offered when the settings were saved (those of 0.2 before it was recorded): a form added since,
		// by an update or a plugin activated later (Contact Form 7), starts protected, like on a new install
		'known'    => array( 'login', 'signup', 'password_reset', 'comment' ),
		// The site's contact page, in the refusal message; null until the settings page saved it (see contact_url())
		'contact'  => null,
	);
}

/** The site's contact page in the refusal message: what the settings page saved, none by default. */
function contact_url(): string {
	return (string) settings()['contact'];
}

/** A contact page to propose before one is saved: the page whose slug is "contact", if there is one. */
function contact_suggestion(): string {
	$page = get_page_by_path( 'contact' );
	return $page ? (string) get_permalink( $page ) : '';
}

function site_key(): string {
	return defined( 'TYLER_SITE_KEY' ) ? (string) TYLER_SITE_KEY : settings()['site_key'];
}

function secret(): string {
	return defined( 'TYLER_SECRET' ) ? (string) TYLER_SECRET : settings()['secret'];
}

function api_url(): string {
	return untrailingslashit( defined( 'TYLER_URL' ) ? (string) TYLER_URL : 'https://api.tylercaptcha.com' );
}

/** Client script: its own host by default (the API stays on api.tylercaptcha.com), the API's with TYLER_URL. */
function script_url(): string {
	return defined( 'TYLER_URL' ) ? api_url() . '/v1/api.js' : 'https://js.tylercaptcha.com/v1/api.js';
}

/** Protected forms: Tyler action => label. */
function forms(): array {
	return array(
		'login'          => __( 'Login', 'tyler-captcha' ),
		'signup'         => __( 'Registration', 'tyler-captcha' ),
		'password_reset' => __( 'Lost password', 'tyler-captcha' ),
		'comment'        => __( 'Comments', 'tyler-captcha' ),
	) + ( defined( 'WPCF7_VERSION' ) ? array( 'contact_form_7' => __( 'Contact Form 7', 'tyler-captcha' ) ) : array() );
}

function form_enabled( string $action ): bool {
	$settings = settings();
	return in_array( $action, $settings['forms'], true ) || ! in_array( $action, (array) $settings['known'], true );
}

// ------------------------------------------------------------------ page

/**
 * async, not defer: a deferred script holds back the page's other deferred scripts and DOMContentLoaded, so a slow
 * Tyler would freeze the page. t.js waits for the DOM itself, and these markers run while the page is parsed.
 *
 * Script printed inside a form to mark it for t.js: WordPress has no hook on the attributes of its <form> tags.
 * After a "challenge" decision, data-tyler-challenge makes t.js open the challenge at the next submission.
 * The comment form sits under every post, read by visitors who never comment: data-tyler-lazy, so that t.js contacts
 * Tyler only once the visitor starts a comment, not when the post loads.
 */
function form_marker( string $action ): string {
	wp_enqueue_script( 'tyler-captcha', script_url(), array(), null, array( 'in_footer' => true, 'strategy' => 'async' ) );   // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
	$attributes = array( 'data-tyler' => '', 'data-tyler-action' => $action );
	if ( 'comment' === $action ) {
		$attributes['data-tyler-lazy'] = '';
	}
	if ( 'challenge' === verdict( $action ) ) {
		$attributes['data-tyler-challenge'] = '';
	}
	return wp_get_inline_script_tag(
		'(function(f,a){if(f)for(var k in a)f.setAttribute(k,a[k])})(document.currentScript.closest("form"),' . wp_json_encode( $attributes ) . ')',
		array( 'data-cfasync' => 'false', 'data-no-optimize' => '1' )
	);
}

/** t.js reads the site key on its own tag, and must not be merged or delayed by optimization plugins. */
function script_tag( $tag, $handle ) {
	if ( 'tyler-captcha' !== $handle ) {
		return $tag;
	}
	$html = new \WP_HTML_Tag_Processor( $tag );
	while ( $html->next_tag( 'script' ) ) {
		if ( $html->get_attribute( 'src' ) ) {
			$html->set_attribute( 'data-sitekey', site_key() );
			$html->set_attribute( 'data-cfasync', 'false' );
			$html->set_attribute( 'data-no-optimize', '1' );
		}
	}
	return $html->get_updated_html();
}

// ------------------------------------------------------------------ forms

/** The forms behind an action, as their entries in ENFORCED: the WordPress one, and the WooCommerce one if active. */
function form_entries( string $action ): array {
	$woocommerce = class_exists( 'WooCommerce', false ) && in_array( $action, array( 'login', 'signup', 'password_reset' ), true );
	return $woocommerce ? array( $action, 'woocommerce_' . $action ) : array( $action );
}

/** Runs after every password check: one call gives Tyler the attempt and its outcome. */
function check_login( $user, $username, $password ) {
	// Only the login forms: XML-RPC and other callers of wp_authenticate() have no page, so no token
	$woocommerce = is_woocommerce_login();
	$login_page  = is_login_page_post() && isset( $_POST['log'] );   // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! ( $woocommerce || $login_page ) || '' === (string) $username || '' === (string) $password ) {
		return $user;
	}
	$ok     = $user instanceof \WP_User;
	$result = verify( 'login', array(
		'account'      => $ok ? (string) $user->ID : account( $username ),
		'login_result' => $ok ? 'success' : 'failure',
	), $woocommerce ? 'woocommerce_login' : '' );
	return 'allow' === $result ? $user : new \WP_Error( 'tyler_captcha', refusal() );
}

function check_signup( $errors, $login, $email = '' ) {
	// subject: the address an account is opened for, to see it targeted again and again
	$details = array( 'account' => account( $login ), 'subject' => (string) $email );
	if ( is_login_page_post() && 'allow' !== verify( 'signup', array_filter( $details ) ) ) {
		$errors->add( 'tyler_captcha', refusal() );
	}
	return $errors;
}

function check_password_reset( $errors, $user = false ) {
	// Not the resets an administrator sends from the users screen
	$woocommerce = is_woocommerce_password_reset();
	if ( ! $woocommerce && ! is_login_page_post() ) {
		return;
	}
	$account = $user instanceof \WP_User ? (string) $user->ID : account( posted( 'user_login' ) );
	// subject: the identifier typed, to see the same one tried again and again, or many tried (enumeration)
	$details = array( 'account' => $account, 'subject' => trim( posted( 'user_login' ) ) );
	if ( 'allow' !== verify( 'password_reset', array_filter( $details ), $woocommerce ? 'woocommerce_password_reset' : '' ) ) {
		$errors->add( 'tyler_captcha', refusal() );
	}
}

// ------------------------------------------------------------------ WooCommerce

/**
 * The account forms of WooCommerce (My account page, and the login form of the classic checkout) count as login,
 * signup and password_reset: same switch here, same mode in the console. WooCommerce handles them itself, without
 * wp-login.php. The checkout is not covered, even when it creates an account.
 */

/** WooCommerce is logging someone in: it always applies this filter right before wp_signon(). */
function is_woocommerce_login(): bool {
	return did_filter( 'woocommerce_process_login_errors' ) > 0;
}

/** The field WooCommerce itself requires to handle its lost password form. */
function is_woocommerce_password_reset(): bool {
	return class_exists( 'WooCommerce', false ) && isset( $_POST['wc_reset_password'] );   // phpcs:ignore WordPress.Security.NonceVerification
}

function check_woocommerce_signup( $errors, $username = '', $password = '', $email = '' ) {
	$email = is_string( $email ) ? trim( $email ) : '';
	// No username when WooCommerce makes it from the address
	$login   = is_string( $username ) && '' !== trim( $username ) ? $username : $email;
	$details = array( 'account' => '' === $login ? '' : account( $login ), 'subject' => $email );
	if ( 'allow' !== verify( 'signup', array_filter( $details ), 'woocommerce_signup' ) ) {
		$errors->add( 'tyler_captcha', refusal( false ) );   // WooCommerce writes "Error:" itself
	}
	return $errors;
}

// ------------------------------------------------------------------ comments

/** Comments are never lost: a doubtful one waits for moderation, a refused one goes to the spam folder. */
function check_comment() {
	if ( current_user_can( 'moderate_comments' ) ) {
		return;
	}
	$result = verify( 'comment', is_user_logged_in() ? array( 'account' => (string) get_current_user_id() ) : array() );
	if ( 'allow' === $result ) {
		return;
	}
	add_filter( 'pre_comment_approved', function ( $approved ) use ( $result ) {
		if ( is_wp_error( $approved ) || in_array( $approved, array( 'spam', 'trash' ), true ) ) {
			return $approved;
		}
		return 'block' === $result ? 'spam' : 0;
	}, PHP_INT_MAX );
}

// ------------------------------------------------------------------ Contact Form 7

/**
 * Marks every Contact Form 7 form for t.js. CF7 sends its forms itself, in AJAX: t.js holds the submission back
 * until the token is in the form (and the challenge passed, if Tyler asks for it), then lets CF7 send it.
 */
function cf7_attributes( $attributes ) {
	wp_enqueue_script( 'tyler-captcha', script_url(), array(), null, array( 'in_footer' => true, 'strategy' => 'async' ) );   // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
	return (array) $attributes + array( 'data-tyler' => '', 'data-tyler-action' => 'contact_form_7' );
}

/**
 * CF7 asks after validating the fields, before sending the mail: a refused message is reported as spam (CF7 shows
 * its own message, the same whatever the reason). A challenge counts as refused: the form cannot show it again,
 * and the script already offers it before sending when Tyler doubts.
 */
function check_cf7( $spam, $submission = null ) {
	if ( $spam ) {
		return $spam;
	}
	$details = array();
	if ( $submission instanceof \WPCF7_Submission ) {
		// subject: the sender's address, to see one address used again and again
		foreach ( $submission->get_contact_form()->scan_form_tags( array( 'basetype' => 'email' ) ) as $tag ) {
			$email = $submission->get_posted_data( $tag->name );
			if ( is_string( $email ) && '' !== trim( $email ) ) {
				$details['subject'] = trim( $email );
				break;
			}
		}
	}
	if ( 'allow' === verify( 'contact_form_7', $details ) ) {
		return false;
	}
	if ( $submission instanceof \WPCF7_Submission && method_exists( $submission, 'add_spam_log' ) ) {
		$submission->add_spam_log( array( 'agent' => 'tyler-captcha', 'reason' => __( 'Tyler Captcha refused the submission.', 'tyler-captcha' ) ) );
	}
	return true;
}

/** A message refused by Tyler Captcha: the refusal message instead of Contact Form 7's own spam message. */
function cf7_message( $message, $status ) {
	$result = verdict( 'contact_form_7' );
	return 'spam' === $status && null !== $result && 'allow' !== $result ? refusal_text() : $message;
}

function is_login_page_post(): bool {
	return did_action( 'login_init' ) && isset( $_SERVER['REQUEST_METHOD'] )
		&& 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) );
}

/**
 * The same message whatever the reason: a bot must not learn why it was refused. It gives the reference to quote
 * (the site finds the visit with it in the console), the site's contact page if set, and Tyler Captcha's help page.
 */
function refusal( bool $prefix = true ): string {
	$out = array( $prefix
		? __( '<strong>Error:</strong> Your request could not be verified.', 'tyler-captcha' )
		: esc_html__( 'Your submission could not be verified.', 'tyler-captcha' ) );
	if ( '' !== reference() ) {
		/* translators: %s: the reference of the visit, 8 characters */
		$out[] = sprintf( esc_html__( 'Reference: %s.', 'tyler-captcha' ), '<code>' . esc_html( reference() ) . '</code>' );
	}
	if ( '' !== contact_url() ) {
		$out[] = '<a href="' . esc_url( contact_url() ) . '">' . esc_html__( 'Contact us', 'tyler-captcha' ) . '</a>.';
	}
	$out[] = '<a href="' . esc_url( help_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'What can I do?', 'tyler-captcha' ) . '</a>';
	return implode( ' ', $out );
}

/** The refusal message in plain text, for Contact Form 7 (which shows its messages as text). */
function refusal_text(): string {
	$out = array( __( 'Your submission could not be verified.', 'tyler-captcha' ) );
	if ( '' !== reference() ) {
		/* translators: %s: the reference of the visit, 8 characters */
		$out[] = sprintf( __( 'Reference: %s.', 'tyler-captcha' ), reference() );
	}
	if ( '' !== contact_url() ) {
		/* translators: %s: the address of the site's contact page */
		$out[] = sprintf( __( 'Contact us: %s.', 'tyler-captcha' ), contact_url() );
	}
	$out[] = __( 'What can I do?', 'tyler-captcha' ) . ' ' . help_url();
	return implode( ' ', $out );
}

/**
 * Tyler Captcha's help page for a refused visitor, in French or English. The reference and the site key go in the
 * fragment: never sent to a server; the page shows the contact page set in the console for this site.
 */
function help_url(): string {
	$url   = 0 === strpos( determine_locale(), 'fr' ) ? 'https://tylercaptcha.com/blocked/' : 'https://tylercaptcha.com/en/blocked/';
	$parts = array();
	if ( '' !== reference() ) {
		$parts[] = 'ref=' . reference();
	}
	if ( preg_match( '/^[A-Za-z0-9_]{4,64}$/D', site_key() ) ) {
		$parts[] = 'k=' . site_key();
	}
	return $url . ( $parts ? '#' . implode( '&', $parts ) : '' );
}

/** The reference of the visit given by Tyler Captcha in this request ('' if none); with $set, records it. */
function reference( ?string $set = null ): string {
	static $reference = '';
	if ( null !== $set ) {
		$reference = preg_match( '/^[0-9a-f]{8}$/D', $set ) ? $set : '';
	}
	return $reference;
}

/** Account behind a typed login: its internal id, or a hash when no account matches. */
function account( string $login ): string {
	$login = trim( $login );
	$user  = get_user_by( 'login', $login );
	if ( ! $user && is_email( $login ) ) {
		$user = get_user_by( 'email', $login );
	}
	$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $login, 'UTF-8' ) : strtolower( $login );
	return $user ? (string) $user->ID : 'h:' . hash( 'sha256', $lower );
}

// ------------------------------------------------------------------ Tyler API

/**
 * Decision for this request's form: allow, challenge or block. A token is verified once, so the answer is kept.
 * $form: its entry in ENFORCED, when the same action has several forms (the action itself by default).
 */
function verify( string $action, array $details, string $form = '' ): string {
	$known = verdict( $action );
	if ( null !== $known ) {
		return $known;
	}
	$result = decide( $action, $details, '' === $form ? $action : $form );
	count_decision( $action, $result );
	return verdict( $action, $result );
}

/** One more decision in today's counters of this form. */
function count_decision( string $action, string $result ) {
	$stats = (array) get_option( STATS, array() );
	$day   = gmdate( 'Y-m-d' );
	$stats[ $day ][ $action ] = ( $stats[ $day ][ $action ] ?? array() ) + array( 'allow' => 0, 'challenge' => 0, 'block' => 0 );
	++$stats[ $day ][ $action ][ $result ];
	ksort( $stats );
	update_option( STATS, array_slice( $stats, -31, null, true ), false );
}

/** @return array<string, array{allow:int, challenge:int, block:int}> decisions per form over the last $days days. */
function decision_counts( int $days = 30 ): array {
	$since  = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
	$counts = array();
	foreach ( array_keys( forms() ) as $action ) {
		$counts[ $action ] = array( 'allow' => 0, 'challenge' => 0, 'block' => 0 );
	}
	foreach ( (array) get_option( STATS, array() ) as $day => $forms ) {
		if ( $day < $since ) {
			continue;
		}
		foreach ( (array) $forms as $action => $numbers ) {
			foreach ( array( 'allow', 'challenge', 'block' ) as $result ) {
				if ( isset( $counts[ $action ] ) ) {
					$counts[ $action ][ $result ] += (int) ( $numbers[ $result ] ?? 0 );
				}
			}
		}
	}
	return $counts;
}

/** Decision already made in this request for a form (null if none); with $set, records it. */
function verdict( string $action, ?string $set = null ): ?string {
	static $verdicts = array();
	if ( null !== $set ) {
		$verdicts[ $action ] = $set;
	}
	return $verdicts[ $action ] ?? null;
}

function decide( string $action, array $details, string $form ): string {
	// Without a valid token, the answer does not say whether the protection is on: the last valid one did. Per form,
	// not per action: a theme can replace a WooCommerce form by one without our marker, which never sends a token,
	// and must not lock every customer out because wp-login.php is protected
	$enforced = (array) get_option( ENFORCED, array() );
	$no_token = empty( $enforced[ $form ] ) ? 'allow' : 'block';

	$token = posted_token( 'tyler_token' );
	if ( '' === $token ) {
		return $no_token;
	}
	$body = $details + array( 'secret' => secret(), 'token' => $token, 'expected_action' => $action );
	if ( '' !== posted_token( 'challenge_token' ) ) {
		$body['challenge_token'] = posted_token( 'challenge_token' );
	}
	list( $status, $answer ) = call( '/api/verify', $body );

	// 403: our secret is wrong (a mistake of ours, let people in), or the token comes from another Tyler site
	if ( 403 === $status && keys_valid() ) {
		return $no_token;
	}
	if ( 200 !== $status || ! isset( $answer['success'] ) ) {
		error_log( "Tyler Captcha: no answer (HTTP $status), $action form let through" );   // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		return 'allow';
	}
	if ( ! $answer['success'] ) {
		return $no_token;
	}
	reference( is_string( $answer['reference'] ?? null ) ? $answer['reference'] : '' );

	quota_reached( 'quota_exceeded' === ( $answer['status'] ?? '' ) );
	$now = 'enforce' === ( $answer['mode'] ?? '' ) && empty( $answer['test'] ) && 'score_only' !== ( $answer['decision'] ?? '' );
	if ( ! isset( $enforced[ $form ] ) || $enforced[ $form ] !== $now ) {
		$enforced[ $form ] = $now;
		update_option( ENFORCED, $enforced );
	}
	return in_array( $answer['action'] ?? '', array( 'challenge', 'block' ), true ) ? $answer['action'] : 'allow';
}

/**
 * The site's monthly quota is reached: Tyler Captcha lets every form through, unchecked, until the next month or a
 * change in the console. Remembered for a day, for the notice in the admin (admin.php); the next verified answer
 * without it clears it. Written only when it changes.
 */
function quota_reached( bool $reached ) {
	if ( $reached && ! get_transient( QUOTA ) ) {
		set_transient( QUOTA, time(), DAY_IN_SECONDS );
	} elseif ( ! $reached && false !== get_transient( QUOTA ) ) {
		delete_transient( QUOTA );
	}
}

/** valid, invalid, mismatch (test key with a production secret, or the reverse), unreachable or missing. */
function key_state( string $site_key, string $secret ): string {
	if ( '' === $site_key || '' === $secret ) {
		return 'missing';
	}
	$valid = keys_valid( $site_key, $secret );
	if ( null === $valid ) {
		return 'unreachable';
	}
	if ( $valid ) {
		return 'valid';
	}
	return ( 0 === strpos( $site_key, 'tk_test_' ) ) !== ( 0 === strpos( $secret, 'tk_sec_test_' ) ) ? 'mismatch' : 'invalid';
}

/** true or false once Tyler has answered, null if it could not be reached. */
function keys_valid( ?string $site_key = null, ?string $secret = null ): ?bool {
	// A made-up reference: Tyler checks the keys first, and records nothing
	list( $status ) = call( '/api/login/result', array(
		'sk' => $site_key ?? site_key(), 'secret' => $secret ?? secret(), 'ref' => 'check', 'result' => 'success',
	) );
	return 200 === $status ? true : ( 403 === $status ? false : null );
}

/** Right to erasure: Tyler forgets the account too. */
function forget_account( $user_id ) {
	call( '/api/account/forget', array( 'sk' => site_key(), 'secret' => secret(), 'account' => (string) $user_id ) );
}

/** @return array{0:int, 1:?array} HTTP status (0: unreachable) and decoded answer. */
function call( string $path, array $body ): array {
	$response = wp_remote_post( api_url() . $path, array(
		'timeout' => 3,
		'headers' => array( 'Content-Type' => 'application/json' ),
		'body'    => wp_json_encode( $body ),
	) );
	$answer = json_decode( wp_remote_retrieve_body( $response ), true );
	return array( (int) wp_remote_retrieve_response_code( $response ), is_array( $answer ) ? $answer : null );
}

function posted( string $name ): string {
	// phpcs:ignore WordPress.Security.NonceVerification -- login, registration and comment forms carry no nonce
	return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
}

/** A malformed token counts as missing: an error it would cause at Tyler must not pass for an outage. */
function posted_token( string $name ): string {
	$max = 'challenge_token' === $name ? 1024 : 4096;
	$value = posted( $name );
	return strlen( $value ) <= $max && preg_match( '/^[A-Za-z0-9_=-]+\.[A-Za-z0-9_=-]+$/D', $value ) ? $value : '';
}
