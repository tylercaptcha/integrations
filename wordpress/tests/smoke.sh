#!/usr/bin/env bash
# Smoke test of the plugin in a real WordPress: install, activate, then check the pages and the login rules.
# Needs php (with mysqli), curl, wp (WP-CLI) and a MySQL/MariaDB server. Used by the CI, one WordPress version per job:
#   WP_VERSION=6.5 DB_HOST=127.0.0.1 DB_USER=root DB_PASSWORD=root wordpress/tests/smoke.sh
# Tyler Captcha itself is never called: without a token, the plugin decides alone (see decide()); with one, the
# WooCommerce part fakes its answer.
set -euo pipefail

PLUGIN="$(cd "$(dirname "$0")/../tyler-captcha" && pwd)"
WP_VERSION="${WP_VERSION:-latest}"
DIR="${WP_DIR:-$(mktemp -d)}"
URL="http://127.0.0.1:${WP_PORT:-8080}"
JAR="$DIR/cookies.txt"
wp() { command wp --path="$DIR/wp" "$@"; }
fail() { echo "FAIL: $*" >&2; exit 1; }
contains() { grep -qF -- "$2" <<<"$1" || fail "$3 (missing: $2)"; }

# ---------------------------------------------------------------- WordPress
wp core download --version="$WP_VERSION" --quiet
wp config create --dbname=wp_smoke --dbuser="${DB_USER:-root}" --dbpass="${DB_PASSWORD:-root}" \
	--dbhost="${DB_HOST:-127.0.0.1}" --skip-check --extra-php <<'PHP'
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
PHP
php -r '$db = new mysqli(getenv("DB_HOST") ?: "127.0.0.1", getenv("DB_USER") ?: "root", getenv("DB_PASSWORD") ?: "root");
	$db->query("DROP DATABASE IF EXISTS wp_smoke") && $db->query("CREATE DATABASE wp_smoke") || exit(1);'
wp core install --url="$URL" --title=Smoke --admin_user=admin --admin_password=smoke-test \
	--admin_email=admin@example.test --skip-email --quiet
ln -s "$PLUGIN" "$DIR/wp/wp-content/plugins/tyler-captcha"
wp plugin activate tyler-captcha --quiet
wp option update users_can_register 1 --quiet
echo "WordPress $(wp core version), PHP $(php -r 'echo PHP_VERSION;')"

php -S "${URL#http://}" -t "$DIR/wp" >"$DIR/server.log" 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null || true' EXIT
for _ in $(seq 50); do curl -fs -o /dev/null "$URL/wp-login.php" && break; sleep 0.2; done

# ---------------------------------------------------------------- not set up: the forms are left alone
page=$(curl -fs "$URL/wp-login.php")
grep -qF 'data-tyler-action' <<<"$page" && fail "a form is marked although no key is set"

# ---------------------------------------------------------------- set up: every native form is marked
wp option update tyler_captcha '{"site_key":"tk_pub_smoke","secret":"tk_sec_smoke","forms":["login","signup","password_reset","comment"]}' --format=json --quiet
page=$(curl -fs "$URL/wp-login.php")
contains "$page" '"data-tyler-action":"login"' "login form not marked"
contains "$page" 'js.tylercaptcha.com/v1/api.js' "client script not loaded"
contains "$page" 'data-sitekey="tk_pub_smoke"' "site key missing on the script tag"
# async, never defer: a deferred script would hold back the page's other scripts while Tyler is slow
tag=$(grep -oE '<script[^>]*v1/api\.js[^>]*>' <<<"$page" | head -n1)
contains "$tag" ' async' "client script not loaded with async"
grep -q ' defer' <<<"$tag" && fail "client script loaded with defer: $tag"
contains "$(curl -fs "$URL/wp-login.php?action=register")" '"data-tyler-action":"signup"' "registration form not marked"
contains "$(curl -fs "$URL/wp-login.php?action=lostpassword")" '"data-tyler-action":"password_reset"' "lost password form not marked"
# The comment form, under every post: contacted only once the visitor starts a comment (data-tyler-lazy)
post=$(curl -fs "$URL/?p=1")
contains "$post" '"data-tyler-action":"comment"' "comment form not marked"
contains "$post" '"data-tyler-lazy":""' "comment form not lazy"
grep -qF 'data-tyler-lazy' <<<"$page" && fail "the login form is lazy"

# ---------------------------------------------------------------- login without a token
login() {
	rm -f "$JAR"
	curl -fs -c "$JAR" -o /dev/null "$URL/wp-login.php"   # the test cookie
	curl -s -b "$JAR" -c "$JAR" -o "$DIR/login.html" -w '%{http_code}' \
		--data-urlencode log=admin --data-urlencode pwd=smoke-test --data-urlencode testcookie=1 \
		--data-urlencode redirect_to="$URL/wp-admin/" "$URL/wp-login.php"
}
# Protection on for this form: refused, with the neutral message
wp option update tyler_captcha_enforced '{"login":true}' --format=json --quiet
status=$(login)
[ "$status" = 200 ] || fail "login without token while protected: HTTP $status, expected the form again"
contains "$(cat "$DIR/login.html")" 'could not be verified' "no refusal message"
# No token, so no reference; the help page with the site key; no contact page until one is set
contains "$(cat "$DIR/login.html")" 'https://tylercaptcha.com/en/blocked/#k=tk_pub_smoke' "no link to the help page"
grep -qF 'Contact us' "$DIR/login.html" && fail "a contact link although none is set"
wp eval '$o = get_option( "tyler_captcha" ); $o["contact"] = "https://example.test/contact/"; update_option( "tyler_captcha", $o );'
login >/dev/null
contains "$(cat "$DIR/login.html")" '<a href="https://example.test/contact/">Contact us</a>' "no contact link in the refusal"
grep -q 'wordpress_logged_in' "$JAR" && fail "logged in without a token while protected"
# Observation: let through
wp option update tyler_captcha_enforced '{"login":false}' --format=json --quiet
status=$(login)
[ "$status" = 302 ] || fail "login in observation: HTTP $status, expected a redirection"
grep -q 'wordpress_logged_in' "$JAR" || fail "not logged in during observation"

# ---------------------------------------------------------------- Contact Form 7 (sent in AJAX, checked as spam)
# The latest Contact Form 7 needs a recent WordPress: on older ones, the last version that supports them
wp plugin install contact-form-7 --activate --quiet 2>/dev/null \
	|| wp plugin install contact-form-7 --version=5.9.8 --activate --quiet
echo "Contact Form 7 $(wp eval 'echo WPCF7_VERSION;')"
form=$(wp eval '$f = WPCF7_ContactForm::get_template( array( "title" => "Contact" ) ); $f->save(); echo $f->id();')
page_id=$(wp post create --post_type=page --post_status=publish --post_title=Contact --porcelain \
	--post_content="[contact-form-7 id=\"$form\" title=\"Contact\"]")
page=$(curl -fs "$URL/?page_id=$page_id")
contains "$page" 'data-tyler-action="contact_form_7"' "Contact Form 7 form not marked (a form added after the settings starts protected)"
contains "$page" 'js.tylercaptcha.com/v1/api.js' "client script not loaded with Contact Form 7"
cf7() {   # sends the form as CF7's script does; prints CF7's status (or the field given, such as message)
	curl -fs "$URL/?rest_route=/contact-form-7/v1/contact-forms/$form/feedback" \
		-F _wpcf7="$form" -F _wpcf7_version="$(wp eval 'echo WPCF7_VERSION;')" -F _wpcf7_locale=en_US \
		-F _wpcf7_unit_tag="wpcf7-f$form-p$page_id-o1" -F _wpcf7_container_post="$page_id" \
		-F your-name=Smoke -F your-email=smoke@example.test -F your-subject=Smoke -F your-message=Hello \
		| php -r 'echo json_decode(stream_get_contents(STDIN), true)[$argv[1]] ?? "?";' "${1:-status}"
}
wp option update tyler_captcha_enforced '{"login":false,"contact_form_7":true}' --format=json --quiet
status=$(cf7)
[ "$status" = spam ] || fail "Contact Form 7 without token while protected: status $status, expected spam"
message=$(cf7 message)
contains "$message" 'Your submission could not be verified.' "Contact Form 7: not the refusal message"
contains "$message" 'Contact us: https://example.test/contact/.' "Contact Form 7: no contact page in the message"
wp option update tyler_captcha_enforced '{"login":false,"contact_form_7":false}' --format=json --quiet
status=$(cf7)
[ "$status" != spam ] || fail "Contact Form 7 in observation refused as spam"
wp plugin deactivate contact-form-7 --quiet

# ---------------------------------------------------------------- WooCommerce: the forms of the My account page
# The latest WooCommerce needs a recent WordPress: on older ones, the last version that supports them
wp plugin install woocommerce --activate --quiet 2>/dev/null \
	|| wp plugin install woocommerce --version=9.4.3 --activate --quiet
echo "WooCommerce $(wp eval 'echo WC()->version;')"
# Tyler Captcha answers "block, protection on" to any token, without being called
mkdir -p "$DIR/wp/wp-content/mu-plugins"
cat >"$DIR/wp/wp-content/mu-plugins/fake-tyler.php" <<'PHP'
<?php
add_filter( 'pre_http_request', function ( $answer, $args, $url ) {
	if ( false === strpos( $url, '/api/verify' ) ) {
		return $answer;
	}
	update_option( 'smoke_verify', json_decode( $args['body'], true ) );
	return array( 'headers' => array(), 'cookies' => array(), 'filename' => null, 'response' => array( 'code' => 200, 'message' => 'OK' ),
		'body' => '{"success":true,"action":"block","decision":"block","mode":"enforce","reference":"0a1b2c3d"}' );
}, 10, 3 );
PHP
wp eval 'WC_Install::create_pages();
	update_option( "woocommerce_coming_soon", "no" );
	update_option( "woocommerce_enable_myaccount_registration", "yes" );
	update_option( "woocommerce_registration_generate_username", "yes" );
	update_option( "woocommerce_registration_generate_password", "no" );'
account="$URL/?page_id=$(wp option get woocommerce_myaccount_page_id)"
page=$(curl -fs "$account")
contains "$page" '"data-tyler-action":"login"' "WooCommerce login form not marked"
contains "$page" '"data-tyler-action":"signup"' "WooCommerce registration form not marked"
contains "$page" 'js.tylercaptcha.com/v1/api.js' "client script not loaded with WooCommerce"
contains "$(curl -fs "$account&lost-password")" '"data-tyler-action":"password_reset"' "WooCommerce lost password form not marked"

WOO="$DIR/woo.txt"
woo() {   # woo <page> <nonce field> <curl arguments>: sends a form of the page; prints the HTTP status
	local page="$1" field="$2" nonce
	shift 2
	rm -f "$WOO"
	nonce=$(curl -fs -c "$WOO" "$page" | grep -oE "name=\"$field\" value=\"[^\"]+\"" | head -n1 | sed 's/.*value="//; s/"$//')
	[ -n "$nonce" ] || fail "WooCommerce: no $field in $page"
	curl -s -b "$WOO" -c "$WOO" -o "$DIR/woo.html" -w '%{http_code}' --data-urlencode "$field=$nonce" "$@" "$page"
}
woo_login() { woo "$account" woocommerce-login-nonce -d username=admin -d password=smoke-test -d login=1 "$@"; }
woo_signup() { woo "$account" woocommerce-register-nonce -d "email=$1" -d 'password=Sm0ke-test-pw!' -d register=1 "${@:2}"; }
woo_lost() { woo "$account&lost-password" woocommerce-lost-password-nonce -d user_login=admin -d wc_reset_password=true "$@"; }
refused() {   # refused <status> <form>
	[ "$1" = 200 ] || fail "WooCommerce $2 while protected: HTTP $1, expected the form again"
	contains "$(cat "$DIR/woo.html")" 'could not be verified' "WooCommerce $2: no refusal message"
	grep -qE 'Error:</strong> *<strong>Error:' "$DIR/woo.html" && fail "WooCommerce $2: \"Error:\" written twice"
	return 0
}

# wp-login.php protected, but no WooCommerce form ever sent a valid token (a theme may have replaced them): let through
wp option update tyler_captcha_enforced '{"login":true,"signup":true,"password_reset":true}' --format=json --quiet
[ "$(woo_login)" = 302 ] || fail "WooCommerce login refused before its first verified submission"
grep -q 'wordpress_logged_in' "$WOO" || fail "WooCommerce: not logged in before the first verified submission"
# A token: Tyler Captcha's decision applies, with what the plugin must tell it
refused "$(woo_login -d tyler_token=aa.bb)" login
grep -q 'wordpress_logged_in' "$WOO" && fail "WooCommerce: logged in although blocked"
contains "$(cat "$DIR/woo.html")" '0a1b2c3d' "WooCommerce login: no reference in the refusal"
contains "$(wp option get smoke_verify --format=json)" '"login_result":"success"' "WooCommerce login: outcome not sent"
contains "$(wp option get smoke_verify --format=json)" '"expected_action":"login"' "WooCommerce login: wrong action"
refused "$(woo_signup blocked@example.test -d tyler_token=aa.bb)" registration
contains "$(wp option get smoke_verify --format=json)" '"subject":"blocked@example.test"' "WooCommerce registration: address not sent"
refused "$(woo_lost -d tyler_token=aa.bb)" "lost password"
contains "$(wp option get smoke_verify --format=json)" '"expected_action":"password_reset"' "WooCommerce lost password: wrong action"
# From then on these forms are known as protected: no token, refused
refused "$(woo_login)" "login without token"
refused "$(woo_signup blocked@example.test)" "registration without token"
refused "$(woo_lost)" "lost password without token"
wp user get blocked@example.test --field=ID --quiet 2>/dev/null && fail "WooCommerce: account created although refused"
# Observation: let through
wp option update tyler_captcha_enforced '{"login":false,"woocommerce_login":false,"woocommerce_signup":false,"woocommerce_password_reset":false}' --format=json --quiet
[ "$(woo_login)" = 302 ] || fail "WooCommerce login refused in observation"
[ "$(woo_signup smoke@example.test)" = 302 ] || fail "WooCommerce registration refused in observation"
[ "$(woo_lost)" = 302 ] || fail "WooCommerce lost password refused in observation"
wp transient delete _wc_activation_redirect --quiet 2>/dev/null || true   # its setup wizard, on the first admin page
contains "$(curl -fs -b "$JAR" "$URL/wp-admin/admin.php?page=tyler-captcha")" 'WooCommerce · Observation' "dashboard: no WooCommerce state"
wp plugin deactivate woocommerce --quiet
rm "$DIR/wp/wp-content/mu-plugins/fake-tyler.php"

# ---------------------------------------------------------------- administration
for page in tyler-captcha tyler-captcha-settings; do
	html=$(curl -fs -b "$JAR" "$URL/wp-admin/admin.php?page=$page")
	contains "$html" 'tyler-header' "admin page $page not rendered"
done
contains "$(curl -fs -b "$JAR" "$URL/wp-admin/admin.php?page=tyler-captcha")" 'tyler-status--watch' "dashboard: observation expected"
contains "$(curl -fs -b "$JAR" "$URL/wp-admin/admin.php?page=tyler-captcha-settings")" 'value="https://example.test/contact/"' "settings: contact page not shown"
curl -s -b "$JAR" -o /dev/null -w '%{redirect_url}' "$URL/wp-admin/options-general.php?page=tyler-captcha" \
	| grep -qF 'page=tyler-captcha-settings' || fail "the old settings address does not redirect"

# ---------------------------------------------------------------- no PHP notice from the plugin
log="$DIR/wp/wp-content/debug.log"
if [ -f "$log" ] && grep -F 'plugins/tyler-captcha' "$log"; then
	fail "PHP notices or errors from the plugin (above)"
fi
echo "OK: WordPress $(wp core version) on PHP $(php -r 'echo PHP_VERSION;')"
