<?php
// One-off setup of the local test site: docker compose exec -e WP_ADMIN_PASSWORD=… wordpress php /install.php
define( 'WP_INSTALLING', true );
$_SERVER['HTTP_HOST'] = 'localhost:8088';
$_SERVER['REQUEST_URI'] = '/';
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
if ( ! is_blog_installed() ) {
	wp_install( 'Tyler test', 'admin', 'admin@example.test', false, '', getenv( 'WP_ADMIN_PASSWORD' ) );
}
// wp_install() guesses the address from the CLI script path ("http://localhost:8088var/www/html"): set it.
update_option( 'siteurl', 'http://localhost:8088' );
update_option( 'home', 'http://localhost:8088' );
update_option( 'users_can_register', 1 );        // the registration form, to test it
update_option( 'comment_previously_approved', 0 );
update_option( 'active_plugins', array( 'tyler-captcha/tyler-captcha.php' ) );
echo 'WordPress ', get_bloginfo( 'version' ), ", plugin active\n";
