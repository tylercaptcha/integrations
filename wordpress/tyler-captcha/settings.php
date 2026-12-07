<?php
/** Settings > Tyler Captcha. */

namespace Tyler_Captcha;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_options_page( 'Tyler Captcha', 'Tyler Captcha', 'manage_options', 'tyler-captcha', __NAMESPACE__ . '\settings_page' );
} );

add_action( 'admin_init', function () {
	register_setting( OPTION, OPTION, array( 'type' => 'array', 'sanitize_callback' => __NAMESPACE__ . '\sanitize_settings' ) );
} );

add_filter( 'plugin_action_links_' . plugin_basename( __DIR__ . '/tyler-captcha.php' ), function ( $links ) {
	$url = admin_url( 'options-general.php?page=tyler-captcha' );
	return array_merge( array( '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'tyler-captcha' ) . '</a>' ), $links );
} );

// Quota reached: the forms are let through unchecked, tell the administrators on every admin page
add_action( 'admin_notices', function () {
	if ( ! get_transient( QUOTA ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	printf(
		'<div class="notice notice-error"><p>%s <a href="%s" target="_blank" rel="noopener">%s</a></p></div>',
		esc_html__( 'Tyler Captcha: the monthly verification quota is reached. Protection is suspended until the end of the month: the forms are let through without being checked. Change plan or raise the spending cap in the console.', 'tyler-captcha' ),
		esc_url( 'https://console.tylercaptcha.com/console/plan' ),
		esc_html__( 'Open the console', 'tyler-captcha' )
	);
} );

function sanitize_settings( $input ): array {
	static $checked = false;   // WordPress calls this twice when the option does not exist yet
	$input  = (array) $input;
	$text   = function ( $name ) use ( $input ) {
		return is_string( $input[ $name ] ?? null ) ? sanitize_text_field( $input[ $name ] ) : '';
	};
	$new = array(
		'site_key' => $text( 'site_key' ) ?: settings()['site_key'],
		'secret'   => $text( 'secret' ) ?: settings()['secret'],   // never sent back to the page: empty keeps it
		'forms'    => array_values( array_intersect( array_keys( forms() ), (array) ( $input['forms'] ?? array() ) ) ),
	);
	if ( ! $checked ) {
		$checked = true;
		$valid   = keys_valid(
			defined( 'TYLER_SITE_KEY' ) ? site_key() : $new['site_key'],
			defined( 'TYLER_SECRET' ) ? secret() : $new['secret']
		);
		$test_key    = 0 === strpos( defined( 'TYLER_SITE_KEY' ) ? site_key() : $new['site_key'], 'tk_test_' );
		$test_secret = 0 === strpos( defined( 'TYLER_SECRET' ) ? secret() : $new['secret'], 'tk_sec_test_' );
		if ( false === $valid && $test_key !== $test_secret ) {
			add_settings_error( OPTION, 'keys', __( 'The test key goes with a test secret (tk_sec_test_…), the public key with a production secret (tk_sec_…): the forms are not protected.', 'tyler-captcha' ) );
		} elseif ( false === $valid ) {
			add_settings_error( OPTION, 'keys', __( 'Tyler does not recognize these keys: the forms are not protected.', 'tyler-captcha' ) );
		} elseif ( null === $valid ) {
			add_settings_error( OPTION, 'keys', __( 'Tyler could not be reached: the keys were saved without being checked.', 'tyler-captcha' ), 'warning' );
		} else {
			add_settings_error( OPTION, 'keys', __( 'Settings saved, keys recognized by Tyler.', 'tyler-captcha' ), 'success' );
		}
	}
	return $new;
}

function settings_page() {
	$enforced = (array) get_option( ENFORCED, array() );
	?>
	<div class="wrap">
		<h1>Tyler Captcha</h1>
		<?php if ( defined( 'TYLER_DISABLED' ) && TYLER_DISABLED ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'Turned off by TYLER_DISABLED in wp-config.php.', 'tyler-captcha' ); ?></p></div>
		<?php endif; ?>
		<form method="post" action="options.php">
			<?php settings_fields( OPTION ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="tyler-site-key"><?php esc_html_e( 'Site key', 'tyler-captcha' ); ?></label></th>
					<td><input class="regular-text code" id="tyler-site-key" name="<?php echo esc_attr( OPTION ); ?>[site_key]" value="<?php echo esc_attr( site_key() ); ?>" placeholder="tk_pub_…" autocomplete="off" <?php disabled( defined( 'TYLER_SITE_KEY' ) ); ?>></td>
				</tr>
				<tr>
					<th scope="row"><label for="tyler-secret"><?php esc_html_e( 'Secret', 'tyler-captcha' ); ?></label></th>
					<td><input class="regular-text code" id="tyler-secret" type="password" name="<?php echo esc_attr( OPTION ); ?>[secret]" placeholder="<?php echo secret() ? esc_attr__( 'Saved. Leave empty to keep it.', 'tyler-captcha' ) : 'tk_sec_…'; ?>" autocomplete="new-password" <?php disabled( defined( 'TYLER_SECRET' ) ); ?>></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Protected forms', 'tyler-captcha' ); ?></th>
					<td><fieldset>
						<?php foreach ( forms() as $action => $label ) : ?>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( OPTION ); ?>[forms][]" value="<?php echo esc_attr( $action ); ?>" <?php checked( form_enabled( $action ) ); ?>>
								<?php echo esc_html( $label ); ?>
								<?php if ( isset( $enforced[ $action ] ) ) : ?>
									<span class="description">(<?php echo $enforced[ $action ] ? esc_html__( 'protection on', 'tyler-captcha' ) : esc_html__( 'observation: nothing is blocked', 'tyler-captcha' ); ?>)</span>
								<?php endif; ?>
							</label><br>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Protection is turned on in the Tyler console. This page shows its state at the last verified submission.', 'tyler-captcha' ); ?></p>
					</fieldset></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
