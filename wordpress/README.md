# Tyler Captcha for WordPress

[![WordPress](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml/badge.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml) [![Plugin version](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/wordpress-version.svg)](https://github.com/tylercaptcha/integrations/tree/main/wordpress) [![WordPress tested](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/wordpress-tested.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml) [![PHP tested](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/wordpress-php-tested.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml) [![License: GPL-2.0-or-later](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/license-gpl.svg)](https://github.com/tylercaptcha/integrations/blob/main/wordpress/LICENSE)

Protects the native WordPress forms (login, registration, lost password and comments), the WooCommerce account forms and Contact Form 7. WordPress 6.5 or later,
PHP 7.4 or later. The listing on the WordPress.org plugin directory comes from
[`tyler-captcha/readme.txt`](tyler-captcha/readme.txt), which also describes the data sent to Tyler Captcha.

## Install

1. In the [Tyler Captcha console](https://console.tylercaptcha.com/console/signup), create a site and add the
   address of your WordPress to its origins.
2. In WordPress, install the plugin from Plugins › Add New (or upload a zip of the `tyler-captcha` folder of this
   repository), then activate it.
3. In Tyler Captcha › Settings, enter the site key and the secret. The keys are checked when saved; "Test the
   connection" checks them without saving.
4. The forms report to the console under these form types: `login`, `signup`, `password_reset`, `comment`, and
   `contact_form_7` for every Contact Form 7 form. The WooCommerce account forms count as `login`, `signup` and
   `password_reset`; product reviews as `comment`.

On a staging site, use a test key `tk_test_…` with a test secret `tk_sec_test_…`: nothing is ever blocked. A
production site key goes with a production secret `tk_sec_…`; the two pairs do not mix.

The site starts in observation: nothing is blocked. The protection is turned on in the Tyler Captcha console, form by
form, without changing anything in WordPress.

## Administration

The **Tyler Captcha** menu has two pages:

- **Dashboard**: the state of the protection (active, observation, test keys, quota reached…) with what to do next,
  then a card per form: its switch, its mode (protection or observation) and the number of submissions accepted,
  challenged (held for moderation, for comments) and blocked over 30 days. Until the keys are set, it guides the
  first setup in three steps.
- **Settings**: the keys, and an "Advanced" section (`wp-config.php` constants, emergency switch).

The counters are kept by the plugin itself (`tyler_captcha_stats`, 31 days) and only contain numbers.

## What the protection does

| Decision | Login, registration, lost password | Comments |
|---|---|---|
| `allow` | goes through | goes through |
| `challenge` | refused; the challenge opens at the next submission | held for moderation |

The script usually opens the challenge before anything is sent, so these refusals are rare: they come from doubts that
only appear when the plugin verifies the token.
| `block`, missing or invalid token | refused | spam folder |
| Tyler Captcha unreachable | goes through, written to the PHP log | goes through, written to the PHP log |

A refused visitor reads a neutral message, the same whatever the cause, with the reference of the visit to quote when
contacting you (find it in the console, Visits), your contact page if set (Settings, Refusal message; the page whose
slug is `contact` is proposed), and a link to the Tyler Captcha help page, which sends them back to you. Contact Form
7 shows this message instead of its own spam message.

Without a valid token, the answer of Tyler Captcha does not say whether the protection is on: the plugin relies on
the last successful verification of the same form. A change of mode therefore applies from the first verified
submission.

The WooCommerce forms are tracked apart from the WordPress forms of the same type (`woocommerce_login`…, see the
dashboard): a theme can replace them with its own, without the marker of the plugin, and these never send a token. They
are let through until a first valid token proves that the form is marked.

## Monthly quota reached

When the quota of the plan is used up, Tyler Captcha suspends the protection without breaking the forms: they all go
through, unchecked, until the next month or a change of plan or cap in the console. The plugin then shows a red
notice to administrators on every admin page, with a link to the console. The notice goes away at the first normally
verified submission, or after a day without submissions.

## Locked out of the administration

Add to `wp-config.php`: `define( 'TYLER_DISABLED', true );`

The keys can also be set there: `TYLER_SITE_KEY` and `TYLER_SECRET`. `TYLER_URL` changes the address of the API (the
script is then loaded from it too; otherwise from `https://js.tylercaptcha.com/v1/api.js`).

## Not covered

- **XML-RPC** also accepts a password, without any page and so without a captcha. If you do not use it, turn it off:
  `add_filter( 'xmlrpc_enabled', '__return_false' );`
- The WooCommerce checkout (classic or blocks), including the account it can create.
- Elementor and the forms of other plugins.
- The registration of a multisite network (`wp-signup.php`) and Jetpack comments.

## Development

- A local WordPress with the plugin mounted read-only:
  `docker compose -f wordpress/dev/docker-compose.yml up -d`, then http://localhost:8088 (see
  [`dev/install.php`](dev/install.php) for the admin account).
- The CI runs [`tests/smoke.sh`](tests/smoke.sh) in real WordPress installs, from the oldest supported versions to
  the latest.

## Translations

Translations are served by [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/tyler-captcha/),
not shipped in the plugin. The French one is kept in
[`translations/tyler-captcha-fr_FR.po`](translations/tyler-captcha-fr_FR.po), to import there.

## Releasing

Bump `Version:` in `tyler-captcha/tyler-captcha.php` and `Stable tag:` in `tyler-captcha/readme.txt`, add the
changelog entry, run `python3 .github/badges.py`, commit, then push a `wordpress-vX.Y.Z` tag.
[`publish-wordpress.yml`](../.github/workflows/publish-wordpress.yml) checks that the versions match, runs the smoke
test, then publishes to the WordPress.org SVN. The listing images (icon, banner `banner-1544x500.png` and
`banner-772x250.png`, `screenshot-N.png` captioned in the readme's `== Screenshots ==`) go in
[`.wordpress-org/`](.wordpress-org).

## License

GPL-2.0-or-later, as WordPress requires (https://www.gnu.org/licenses/gpl-2.0.html).
