<?php
/** Administration: a Tyler Captcha menu with a dashboard and the settings. */

namespace Tyler_Captcha;

defined( 'ABSPATH' ) || exit;

const PAGE          = 'tyler-captcha';
const SETTINGS_PAGE = 'tyler-captcha-settings';
const CONSOLE_URL   = 'https://console.tylercaptcha.com/';
const SIGNUP_URL    = 'https://console.tylercaptcha.com/console/signup';
const DOCS_URL      = 'https://tylercaptcha.com/docs/';

add_action( 'admin_menu', function () {
	// The logo, in one color: WordPress paints it like the other menu icons
	$icon = 'data:image/svg+xml;base64,' . base64_encode(   // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><path fill="black" d="M4 2.24h24v4.89H4zM13.08 10.1h5.84v19.66h-5.84z"/></svg>'
	);
	add_menu_page( 'Tyler Captcha', 'Tyler Captcha', 'manage_options', PAGE, __NAMESPACE__ . '\dashboard_page', $icon, 26 );
	add_submenu_page( PAGE, __( 'Dashboard', 'tyler-captcha' ) . ' ‹ Tyler Captcha', __( 'Dashboard', 'tyler-captcha' ), 'manage_options', PAGE, __NAMESPACE__ . '\dashboard_page' );
	add_submenu_page( PAGE, __( 'Settings', 'tyler-captcha' ) . ' ‹ Tyler Captcha', __( 'Settings', 'tyler-captcha' ), 'manage_options', SETTINGS_PAGE, __NAMESPACE__ . '\settings_page' );
} );

// The settings used to be under Settings: bookmarks and old links land on the new page (WordPress would show the
// dashboard there, as it finds plugin pages by their slug alone)
add_action( 'admin_init', function () {
	global $pagenow;
	if ( 'options-general.php' === $pagenow && isset( $_GET['page'] ) && PAGE === sanitize_key( wp_unslash( $_GET['page'] ) ) && current_user_can( 'manage_options' ) ) {   // phpcs:ignore WordPress.Security.NonceVerification
		wp_safe_redirect( admin_url( 'admin.php?page=' . SETTINGS_PAGE ) );
		exit;
	}
} );

add_action( 'admin_init', function () {
	register_setting( OPTION, OPTION, array( 'type' => 'array', 'sanitize_callback' => __NAMESPACE__ . '\sanitize_settings' ) );
} );

add_filter( 'plugin_action_links_' . plugin_basename( __DIR__ . '/tyler-captcha.php' ), function ( $links ) {
	$url = admin_url( 'admin.php?page=' . SETTINGS_PAGE );
	return array_merge( array( '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'tyler-captcha' ) . '</a>' ), $links );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( false === strpos( $hook, PAGE ) ) {
		return;
	}
	$version = function ( $file ) {   // changes with the file, so that browsers never keep an old copy
		return (string) filemtime( __DIR__ . '/assets/' . $file );
	};
	wp_enqueue_style( 'tyler-captcha-admin', plugins_url( 'assets/admin.css', __FILE__ ), array(), $version( 'admin.css' ) );
	wp_enqueue_script( 'tyler-captcha-admin', plugins_url( 'assets/admin.js', __FILE__ ), array(), $version( 'admin.js' ), array( 'in_footer' => true ) );
	wp_localize_script( 'tyler-captcha-admin', 'tylerCaptchaAdmin', array(
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'tyler_captcha_test' ),
		'testing' => __( 'Checking…', 'tyler-captcha' ),
		'failed'  => __( 'The check could not be run. Reload the page and try again.', 'tyler-captcha' ),
		'show'    => __( 'Show', 'tyler-captcha' ),
		'hide'    => __( 'Hide', 'tyler-captcha' ),
		'copied'  => __( 'Copied', 'tyler-captcha' ),
	) );
} );

// Quota reached: the forms are let through unchecked, tell the administrators on every admin page (the plugin's
// own pages say it in their status)
add_action( 'admin_notices', function () {
	$screen = get_current_screen();
	if ( ! get_transient( QUOTA ) || ! current_user_can( 'manage_options' ) || ( $screen && false !== strpos( $screen->id, PAGE ) ) ) {
		return;
	}
	printf(
		'<div class="notice notice-error"><p>%s <a href="%s" target="_blank" rel="noopener">%s</a></p></div>',
		esc_html__( 'Tyler Captcha: the monthly verification quota is reached. Protection is suspended until the end of the month: the forms are let through without being checked. Change plan or raise the spending cap in the console.', 'tyler-captcha' ),
		esc_url( CONSOLE_URL ),
		esc_html__( 'Open the console', 'tyler-captcha' )
	);
} );

// "Check the connection": the keys typed (or saved), checked at Tyler without being saved
add_action( 'wp_ajax_tyler_captcha_test', function () {
	check_ajax_referer( 'tyler_captcha_test' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( null, 403 );
	}
	$typed    = function ( $name ) {
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';   // phpcs:ignore WordPress.Security.NonceVerification
	};
	$site_key = defined( 'TYLER_SITE_KEY' ) ? site_key() : ( $typed( 'site_key' ) ?: site_key() );
	$secret   = defined( 'TYLER_SECRET' ) ? secret() : ( $typed( 'secret' ) ?: secret() );
	$state    = key_state( $site_key, $secret );
	if ( $site_key === site_key() && $secret === secret() ) {
		update_option( KEYS, $state, false );
	}
	list( $type, $message ) = key_message( $state );
	wp_send_json_success( array( 'state' => $state, 'type' => $type, 'message' => $message ) );
} );

function sanitize_settings( $input ): array {
	static $saved = null;   // WordPress calls this twice when the option does not exist yet
	if ( null !== $saved ) {
		return $saved;
	}
	$input = (array) $input;
	$new   = settings();
	$text  = function ( $name ) use ( $input ) {
		return is_string( $input[ $name ] ?? null ) ? sanitize_text_field( $input[ $name ] ) : '';
	};
	if ( isset( $input['forms_sent'] ) ) {   // the forms of the dashboard
		$new['forms'] = array_values( array_intersect( array_keys( forms() ), (array) ( $input['forms'] ?? array() ) ) );
		$new['known'] = array_keys( forms() );
		add_settings_error( OPTION, 'saved', __( 'Forms saved.', 'tyler-captcha' ), 'success' );
	}
	if ( isset( $input['contact_sent'] ) ) {   // the refusal message of the settings page
		$typed = is_string( $input['contact'] ?? null ) ? trim( $input['contact'] ) : '';
		$url   = '' === $typed ? '' : esc_url_raw( $typed, array( 'http', 'https' ) );
		if ( '' !== $typed && '' === $url ) {
			add_settings_error( OPTION, 'contact', __( 'The contact page must be an address starting with https:// or http://.', 'tyler-captcha' ), 'error' );
		} else {
			$new['contact'] = $url;
			add_settings_error( OPTION, 'saved', __( 'Refusal message saved.', 'tyler-captcha' ), 'success' );
		}
	}
	if ( isset( $input['keys_sent'] ) ) {   // the keys of the settings page
		$new['site_key'] = $text( 'site_key' ) ?: $new['site_key'];
		$new['secret']   = $text( 'secret' ) ?: $new['secret'];   // never sent back to the page: empty keeps it
		$state           = key_state(
			defined( 'TYLER_SITE_KEY' ) ? site_key() : $new['site_key'],
			defined( 'TYLER_SECRET' ) ? secret() : $new['secret']
		);
		update_option( KEYS, $state, false );
		list( $type, $message ) = key_message( $state );
		add_settings_error( OPTION, 'keys', 'valid' === $state ? __( 'Settings saved, keys recognized by Tyler Captcha.', 'tyler-captcha' ) : $message, $type );
	}
	return $saved = array(
		'site_key' => $new['site_key'],
		'secret'   => $new['secret'],
		'forms'    => $new['forms'],
		'known'    => $new['known'],
		'contact'  => $new['contact'],
	);
}

/** @return array{0:string, 1:string} notice type (success, warning, error) and message for a key check. */
function key_message( string $state ): array {
	switch ( $state ) {
		case 'valid':
			return array( 'success', __( 'Connected: Tyler Captcha recognizes these keys.', 'tyler-captcha' ) );
		case 'mismatch':
			return array( 'error', __( 'The test key goes with a test secret (tk_sec_test_…), the public key with a production secret (tk_sec_…): the forms are not protected.', 'tyler-captcha' ) );
		case 'invalid':
			return array( 'error', __( 'Tyler Captcha does not recognize these keys: the forms are not protected.', 'tyler-captcha' ) );
		case 'unreachable':
			return array( 'warning', __( 'Tyler Captcha could not be reached: the keys were saved without being checked.', 'tyler-captcha' ) );
		default:
			return array( 'error', __( 'Enter the site key and the secret.', 'tyler-captcha' ) );
	}
}

/**
 * The state shown at the top of the dashboard.
 *
 * @return array{tone:string, icon:string, title:string, text:string, link?:array{0:string, 1:string}}
 */
function status(): array {
	$enforced = (array) get_option( ENFORCED, array() );
	$enabled  = array_filter( array_keys( forms() ), __NAMESPACE__ . '\form_enabled' );
	$keys     = get_option( KEYS );
	if ( defined( 'TYLER_DISABLED' ) && TYLER_DISABLED ) {
		return array(
			'tone'  => 'off',
			'icon'  => 'dashicons-controls-pause',
			'title' => __( 'Turned off', 'tyler-captcha' ),
			'text'  => __( 'TYLER_DISABLED is set in wp-config.php: no form is checked. Remove it to turn the protection back on.', 'tyler-captcha' ),
		);
	}
	if ( ! site_key() || ! secret() ) {
		return array(
			'tone'  => 'setup',
			'icon'  => 'dashicons-admin-network',
			'title' => __( 'Not set up yet', 'tyler-captcha' ),
			'text'  => __( 'Three steps and your forms are protected.', 'tyler-captcha' ),
		);
	}
	if ( in_array( $keys, array( 'invalid', 'mismatch' ), true ) ) {
		return array(
			'tone'  => 'error',
			'icon'  => 'dashicons-warning',
			'title' => __( 'Keys refused', 'tyler-captcha' ),
			'text'  => key_message( $keys )[1],
			'link'  => array( admin_url( 'admin.php?page=' . SETTINGS_PAGE ), __( 'Check the keys', 'tyler-captcha' ) ),
		);
	}
	if ( get_transient( QUOTA ) ) {
		return array(
			'tone'  => 'error',
			'icon'  => 'dashicons-chart-bar',
			'title' => __( 'Monthly quota reached', 'tyler-captcha' ),
			'text'  => __( 'Protection is suspended until the end of the month: the forms are let through without being checked. Change plan or raise the spending cap in the console.', 'tyler-captcha' ),
			'link'  => array( CONSOLE_URL, __( 'Open the console', 'tyler-captcha' ) ),
		);
	}
	if ( ! $enabled ) {
		return array(
			'tone'  => 'warning',
			'icon'  => 'dashicons-warning',
			'title' => __( 'No form protected', 'tyler-captcha' ),
			'text'  => __( 'Turn on at least one form below.', 'tyler-captcha' ),
		);
	}
	if ( 0 === strpos( site_key(), 'tk_test_' ) ) {
		return array(
			'tone'  => 'info',
			'icon'  => 'dashicons-admin-tools',
			'title' => __( 'Test keys', 'tyler-captcha' ),
			'text'  => __( 'Nothing is ever blocked with the test key. Use the public key and its production secret on the live site.', 'tyler-captcha' ),
		);
	}
	$entries = array_merge( array(), ...array_map( __NAMESPACE__ . '\form_entries', array_values( $enabled ) ) );
	$on      = array_filter( $entries, function ( $entry ) use ( $enforced ) {
		return ! empty( $enforced[ $entry ] );
	} );
	if ( $on ) {
		return array(
			'tone'  => 'ok',
			'icon'  => 'dashicons-shield',
			'title' => __( 'Protection on', 'tyler-captcha' ),
			'text'  => count( $on ) === count( $entries )
				? __( 'Bots are stopped on every protected form.', 'tyler-captcha' )
				: __( 'Bots are stopped on the forms marked “Protection”. The others are in observation.', 'tyler-captcha' ),
		);
	}
	if ( array_intersect_key( $enforced, array_flip( $entries ) ) ) {
		return array(
			'tone'  => 'watch',
			'icon'  => 'dashicons-visibility',
			'title' => __( 'Observation', 'tyler-captcha' ),
			'text'  => __( 'Tyler Captcha checks every submission but blocks nothing yet. Turn the protection on in the console when you are ready.', 'tyler-captcha' ),
			'link'  => array( CONSOLE_URL, __( 'Open the console', 'tyler-captcha' ) ),
		);
	}
	return array(
		'tone'  => 'info',
		'icon'  => 'dashicons-clock',
		'title' => __( 'Waiting for a first submission', 'tyler-captcha' ),
		'text'  => __( 'The keys are in place. The state of each form shows up here after its first submission.', 'tyler-captcha' ),
	);
}

/** Address of this site, as declared in the origins of the site in the console. */
function site_origin(): string {
	$url = wp_parse_url( home_url() );
	return ( $url['scheme'] ?? 'https' ) . '://' . ( $url['host'] ?? '' ) . ( isset( $url['port'] ) ? ':' . $url['port'] : '' );
}

function header_bar( string $title ) {
	?>
	<div class="tyler-header">
		<svg class="tyler-logo" viewBox="0 0 32 32" aria-hidden="true"><path fill="#d53f8c" d="M4 2.24h24v4.89H4z"/><path fill="currentColor" d="M13.08 10.1h5.84v19.66h-5.84z"/></svg>
		<h1>Tyler Captcha <span><?php echo esc_html( $title ); ?></span></h1>
		<nav>
			<a href="<?php echo esc_url( DOCS_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Documentation', 'tyler-captcha' ); ?><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
			<a class="button" href="<?php echo esc_url( CONSOLE_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Console', 'tyler-captcha' ); ?><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
		</nav>
	</div>
	<hr class="wp-header-end">
	<?php
}

function dashboard_page() {
	$status   = status();
	$enforced = (array) get_option( ENFORCED, array() );
	$counts   = decision_counts();
	$icons    = array( 'login' => 'dashicons-lock', 'signup' => 'dashicons-admin-users', 'password_reset' => 'dashicons-unlock', 'comment' => 'dashicons-admin-comments', 'contact_form_7' => 'dashicons-email-alt' );
	?>
	<div class="wrap tyler-admin">
		<?php header_bar( __( 'Dashboard', 'tyler-captcha' ) ); ?>
		<?php settings_errors( OPTION ); ?>

		<section class="tyler-status tyler-status--<?php echo esc_attr( $status['tone'] ); ?>">
			<span class="tyler-status__icon dashicons <?php echo esc_attr( $status['icon'] ); ?>" aria-hidden="true"></span>
			<div>
				<h2><?php echo esc_html( $status['title'] ); ?></h2>
				<p><?php echo esc_html( $status['text'] ); ?></p>
			</div>
			<?php if ( isset( $status['link'] ) ) : ?>
				<a class="button" href="<?php echo esc_url( $status['link'][0] ); ?>" <?php echo 0 === strpos( $status['link'][0], 'http' ) && false === strpos( $status['link'][0], admin_url() ) ? 'target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $status['link'][1] ); ?></a>
			<?php endif; ?>
		</section>

		<?php if ( 'setup' === $status['tone'] ) : ?>
			<ol class="tyler-steps">
				<li>
					<h3><?php esc_html_e( 'Create the site in the console', 'tyler-captcha' ); ?></h3>
					<p><?php esc_html_e( 'Free up to 2,000 verifications a month, no card needed. Declare this address in the origins of the site:', 'tyler-captcha' ); ?></p>
					<p class="tyler-copy"><code><?php echo esc_html( site_origin() ); ?></code><button type="button" class="button button-small" data-copy="<?php echo esc_attr( site_origin() ); ?>"><?php esc_html_e( 'Copy', 'tyler-captcha' ); ?></button></p>
					<p><a class="button button-primary" href="<?php echo esc_url( SIGNUP_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Create an account', 'tyler-captcha' ); ?></a>
						<a class="button" href="<?php echo esc_url( CONSOLE_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'I already have one', 'tyler-captcha' ); ?></a></p>
				</li>
				<li>
					<h3><?php esc_html_e( 'Enter the keys', 'tyler-captcha' ); ?></h3>
					<p><?php esc_html_e( 'The site key (tk_pub_…) and the secret (tk_sec_…), shown in the console when the site is created.', 'tyler-captcha' ); ?></p>
					<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . SETTINGS_PAGE ) ); ?>"><?php esc_html_e( 'Go to the settings', 'tyler-captcha' ); ?></a></p>
				</li>
				<li>
					<h3><?php esc_html_e( 'Choose the forms', 'tyler-captcha' ); ?></h3>
					<p><?php esc_html_e( 'Login, registration, lost password and comments are protected by default. The site starts in observation: nothing is blocked until you turn the protection on in the console.', 'tyler-captcha' ); ?></p>
				</li>
			</ol>
		<?php endif; ?>

		<h2 class="tyler-section-title"><?php esc_html_e( 'Forms', 'tyler-captcha' ); ?> <span><?php esc_html_e( 'last 30 days', 'tyler-captcha' ); ?></span></h2>
		<form method="post" action="options.php" class="tyler-forms" data-autosubmit>
			<?php settings_fields( OPTION ); ?>
			<input type="hidden" name="<?php echo esc_attr( OPTION ); ?>[forms_sent]" value="1">
			<div class="tyler-grid">
				<?php foreach ( forms() as $action => $label ) : ?>
					<?php
					$on    = form_enabled( $action );
					$modes = array();
					if ( ! $on ) {
						$modes[] = array( 'off', __( 'Off', 'tyler-captcha' ) );
					} elseif ( 'setup' === $status['tone'] || 'off' === $status['tone'] ) {
						$modes[] = array( 'off', $status['title'] );
					} else {
						$entries = form_entries( $action );
						foreach ( $entries as $entry ) {
							if ( ! isset( $enforced[ $entry ] ) ) {
								$mode = array( 'waiting', __( 'Waiting for a submission', 'tyler-captcha' ) );
							} elseif ( $enforced[ $entry ] ) {
								$mode = array( 'on', __( 'Protection', 'tyler-captcha' ) );
							} else {
								$mode = array( 'watch', __( 'Observation', 'tyler-captcha' ) );
							}
							if ( count( $entries ) > 1 ) {
								$mode[1] = ( $entry === $action ? 'WordPress' : 'WooCommerce' ) . ' · ' . $mode[1];
							}
							$modes[] = $mode;
						}
					}
					?>
					<div class="tyler-card<?php echo $on ? '' : ' is-off'; ?>">
						<div class="tyler-card__head">
							<span class="dashicons <?php echo esc_attr( $icons[ $action ] ); ?>" aria-hidden="true"></span>
							<h3><?php echo esc_html( $label ); ?></h3>
							<label class="tyler-switch">
								<input type="checkbox" name="<?php echo esc_attr( OPTION ); ?>[forms][]" value="<?php echo esc_attr( $action ); ?>" <?php checked( $on ); ?>>
								<span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %s: form name */ __( 'Protect the form: %s', 'tyler-captcha' ), $label ) ); ?></span>
								<span class="tyler-switch__track" aria-hidden="true"></span>
							</label>
						</div>
						<?php foreach ( $modes as $mode ) : ?>
							<span class="tyler-badge tyler-badge--<?php echo esc_attr( $mode[0] ); ?>"><?php echo esc_html( $mode[1] ); ?></span>
						<?php endforeach; ?>
						<dl class="tyler-numbers">
							<div><dt><?php esc_html_e( 'Accepted', 'tyler-captcha' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $counts[ $action ]['allow'] ) ); ?></dd></div>
							<div><dt><?php echo 'comment' === $action ? esc_html__( 'Held', 'tyler-captcha' ) : esc_html__( 'Challenged', 'tyler-captcha' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $counts[ $action ]['challenge'] ) ); ?></dd></div>
							<div><dt><?php esc_html_e( 'Blocked', 'tyler-captcha' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $counts[ $action ]['block'] ) ); ?></dd></div>
						</dl>
					</div>
				<?php endforeach; ?>
			</div>
			<p class="tyler-forms__save"><?php submit_button( __( 'Save', 'tyler-captcha' ), 'primary', 'submit', false ); ?></p>
		</form>
		<p class="description"><?php esc_html_e( 'Protection and observation are chosen per form in the console; this page shows the mode at the last verified submission. In observation, submissions are counted but nothing is blocked. Comments held go to moderation, blocked ones to spam: none is lost.', 'tyler-captcha' ); ?></p>
	</div>
	<?php
}

function settings_page() {
	$constants = array(
		'TYLER_SITE_KEY' => __( 'Site key, instead of the one saved here.', 'tyler-captcha' ),
		'TYLER_SECRET'   => __( 'Secret, instead of the one saved here (it then stays out of the database).', 'tyler-captcha' ),
		'TYLER_URL'      => __( 'Address of the Tyler Captcha API. The script is then loaded from it too.', 'tyler-captcha' ),
		'TYLER_DISABLED' => __( 'true turns the plugin off, for instance if you are locked out of the administration.', 'tyler-captcha' ),
	);
	$locked = __( 'Set in wp-config.php', 'tyler-captcha' );
	?>
	<div class="wrap tyler-admin">
		<?php header_bar( __( 'Settings', 'tyler-captcha' ) ); ?>
		<?php settings_errors( OPTION ); ?>
		<?php if ( defined( 'TYLER_DISABLED' ) && TYLER_DISABLED ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'Turned off by TYLER_DISABLED in wp-config.php.', 'tyler-captcha' ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="options.php" class="tyler-panel" id="tyler-keys">
			<?php settings_fields( OPTION ); ?>
			<input type="hidden" name="<?php echo esc_attr( OPTION ); ?>[keys_sent]" value="1">
			<h2><?php esc_html_e( 'Keys', 'tyler-captcha' ); ?></h2>
			<p><?php esc_html_e( 'In the console, open your site: the site key is shown there, the secret only once, when it is created.', 'tyler-captcha' ); ?></p>
			<div class="tyler-field">
				<label for="tyler-site-key"><?php esc_html_e( 'Site key', 'tyler-captcha' ); ?></label>
				<input class="regular-text code" id="tyler-site-key" name="<?php echo esc_attr( OPTION ); ?>[site_key]" value="<?php echo esc_attr( site_key() ); ?>" placeholder="tk_pub_…" autocomplete="off" spellcheck="false" <?php disabled( defined( 'TYLER_SITE_KEY' ) ); ?>>
				<?php if ( defined( 'TYLER_SITE_KEY' ) ) : ?><span class="tyler-badge tyler-badge--locked"><?php echo esc_html( $locked ); ?></span><?php endif; ?>
				<p class="description"><?php esc_html_e( 'Public: it is in the pages. For a staging site, the test key tk_test_… never blocks anything.', 'tyler-captcha' ); ?></p>
			</div>
			<div class="tyler-field">
				<label for="tyler-secret"><?php esc_html_e( 'Secret', 'tyler-captcha' ); ?></label>
				<span class="tyler-secret">
					<input class="regular-text code" id="tyler-secret" type="password" name="<?php echo esc_attr( OPTION ); ?>[secret]" placeholder="<?php echo secret() ? esc_attr__( 'Saved. Leave empty to keep it.', 'tyler-captcha' ) : 'tk_sec_…'; ?>" autocomplete="new-password" spellcheck="false" <?php disabled( defined( 'TYLER_SECRET' ) ); ?>>
					<?php if ( ! defined( 'TYLER_SECRET' ) ) : ?>
						<button type="button" class="button tyler-reveal" aria-controls="tyler-secret" aria-pressed="false"><span class="dashicons dashicons-visibility" aria-hidden="true"></span><span class="tyler-reveal__text"><?php esc_html_e( 'Show', 'tyler-captcha' ); ?></span></button>
					<?php endif; ?>
				</span>
				<?php if ( defined( 'TYLER_SECRET' ) ) : ?><span class="tyler-badge tyler-badge--locked"><?php echo esc_html( $locked ); ?></span><?php endif; ?>
				<p class="description"><?php esc_html_e( 'Private: it stays on the server and is never shown again here.', 'tyler-captcha' ); ?></p>
			</div>
			<div class="tyler-actions">
				<?php submit_button( __( 'Save', 'tyler-captcha' ), 'primary', 'submit', false ); ?>
				<button type="button" class="button" id="tyler-test"><?php esc_html_e( 'Check the connection', 'tyler-captcha' ); ?></button>
				<span class="tyler-test-result" role="status" aria-live="polite"></span>
			</div>
		</form>

		<form method="post" action="options.php" class="tyler-panel" id="tyler-refusal">
			<?php settings_fields( OPTION ); ?>
			<input type="hidden" name="<?php echo esc_attr( OPTION ); ?>[contact_sent]" value="1">
			<h2><?php esc_html_e( 'Refusal message', 'tyler-captcha' ); ?></h2>
			<p><?php esc_html_e( 'When a visitor is refused, the message gives a reference to quote when contacting you, a link to the Tyler Captcha help page and, if set, your contact page. Find the visit by its reference in the console.', 'tyler-captcha' ); ?></p>
			<?php $suggested = null === settings()['contact'] ? contact_suggestion() : ''; ?>
			<div class="tyler-field">
				<label for="tyler-contact"><?php esc_html_e( 'Contact page', 'tyler-captcha' ); ?></label>
				<input class="regular-text code" id="tyler-contact" type="url" name="<?php echo esc_attr( OPTION ); ?>[contact]" value="<?php echo esc_attr( '' !== $suggested ? $suggested : contact_url() ); ?>" placeholder="<?php echo esc_attr( home_url( '/contact/' ) ); ?>" spellcheck="false">
				<p class="description">
					<?php if ( '' !== $suggested ) : ?><?php esc_html_e( 'Proposed: your page "contact". Save to use it, or empty the field for none.', 'tyler-captcha' ); ?><?php else : ?><?php esc_html_e( 'Leave empty for none.', 'tyler-captcha' ); ?><?php endif; ?>
					<?php esc_html_e( 'To show it on the help page as well, set it in the console too (your site, Contact page).', 'tyler-captcha' ); ?>
				</p>
			</div>
			<div class="tyler-actions">
				<?php submit_button( __( 'Save', 'tyler-captcha' ), 'primary', 'submit', false ); ?>
			</div>
		</form>

		<details class="tyler-panel tyler-advanced">
			<summary><?php esc_html_e( 'Advanced', 'tyler-captcha' ); ?></summary>
			<p><?php esc_html_e( 'These constants are optional; they go in wp-config.php and take precedence over this page.', 'tyler-captcha' ); ?></p>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Constant', 'tyler-captcha' ); ?></th><th><?php esc_html_e( 'Use', 'tyler-captcha' ); ?></th><th><?php esc_html_e( 'Here', 'tyler-captcha' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $constants as $name => $use ) : ?>
						<tr><td><code><?php echo esc_html( $name ); ?></code></td><td><?php echo esc_html( $use ); ?></td><td><?php echo defined( $name ) ? esc_html__( 'set', 'tyler-captcha' ) : '—'; ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p><?php esc_html_e( 'API address:', 'tyler-captcha' ); ?> <code><?php echo esc_html( api_url() ); ?></code></p>
			<h3><?php esc_html_e( 'Locked out of the administration?', 'tyler-captcha' ); ?></h3>
			<p><?php esc_html_e( 'Add this line to wp-config.php, log in, then remove it:', 'tyler-captcha' ); ?></p>
			<p class="tyler-copy"><code>define( 'TYLER_DISABLED', true );</code><button type="button" class="button button-small" data-copy="define( 'TYLER_DISABLED', true );"><?php esc_html_e( 'Copy', 'tyler-captcha' ); ?></button></p>
		</details>
	</div>
	<?php
}
