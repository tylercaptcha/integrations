#!/usr/bin/env bash
# Smoke test of the plugin in a real WordPress: install, activate, then check the pages and the login rules.
# Needs php (with mysqli), curl, wp (WP-CLI) and a MySQL/MariaDB server. Used by the CI, one WordPress version per job:
#   WP_VERSION=6.5 DB_HOST=127.0.0.1 DB_USER=root DB_PASSWORD=root wordpress/tests/smoke.sh
# Tyler Captcha itself is never called: without a token, the plugin decides alone (see decide()).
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
