=== Tyler Captcha ===
Contributors: tylercaptcha
Tags: captcha, anti-spam, woocommerce, contact form 7, login
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Invisible captcha for login, registration, lost password, comments, WooCommerce accounts and Contact Form 7. No puzzle, hosted in France.

== Description ==

Tyler Captcha protects the native WordPress forms, the WooCommerce account forms and Contact Form 7 against bots. The check is invisible: no image to pick, no puzzle, no checkbox. Each submission is checked on your server before WordPress handles it.

One exception: when the protection is on and a submission looks doubtful, a single click is asked when the visitor sends the form, before anything is sent. What they typed is never lost. Most visitors never see it.

**Protected forms**

* Login (including `wp_login_form()`)
* Registration
* Lost password
* Comments, and WooCommerce product reviews
* WooCommerce accounts: login (My account page and classic checkout), registration and lost password
* Contact Form 7 (every form of the plugin, sent in AJAX)

**Built to never lock you out**

* The site starts in **observation**: nothing is blocked until you turn the protection on, form by form, in the Tyler Captcha console.
* If Tyler Captcha cannot be reached, forms keep working and the incident is written to the PHP log.
* When the monthly quota of your plan is used up, forms go through unchecked and administrators see a notice.
* Doubtful comments go to moderation, refused ones to the spam folder: no comment is ever lost.
* Locked out of the administration? Add `define( 'TYLER_DISABLED', true );` to `wp-config.php`.

**In the administration**

A **Tyler Captcha** menu with a dashboard (state of the protection, a card per form with its switch, its mode and the number of submissions accepted, challenged and blocked over 30 days) and the settings page. A three-step guide helps with the first setup, and a "Test the connection" button checks your keys without saving them.

The counters are kept by the plugin itself, in the WordPress database, and only contain numbers.

**Right to erasure**

When a user is deleted from WordPress, the plugin asks Tyler Captcha to forget that account too.

== External services ==

This plugin relies on Tyler Captcha, a bot detection service operated by Simon Bressier EI (France). It does nothing until you enter the keys of a site created in the Tyler Captcha console, which requires an account.

**In the visitor's browser**, on the pages that show a protected form, the plugin loads the Tyler Captcha script from `https://js.tylercaptcha.com/v1/api.js`. When the form is sent, the script sends to Tyler Captcha technical information about the network connection (including the IP address), the browser and the device, and how the page and the form are used, without their content. It never reads what is typed, nor any password field.

**When a submission is refused**, the message links to the Tyler Captcha help page, `https://tylercaptcha.com/en/blocked/` (or `/blocked/` in French). The reference of the visit and your site key are in the fragment of the link (after `#`), which the browser does not send; the page then asks `https://api.tylercaptcha.com` for the name and contact page of your site, if you set one in the console. Nothing is sent unless the visitor follows the link.

**From your server**, the plugin calls `https://api.tylercaptcha.com`:

* when a protected form is submitted, to verify it: your secret key, the token added by the script, the name of the form, and depending on the form the WordPress user ID (or a SHA-256 hash of the login typed when no account matches), the outcome of the login attempt, the e-mail address given at registration, the identifier typed in the lost password form, or the e-mail address of the sender of a Contact Form 7 message;
* when you save your keys or click "Test the connection", to check them;
* when a WordPress user is deleted, to ask Tyler Captcha to forget that user ID.

Tyler Captcha processes this data on behalf of the website, as a processor under the GDPR, on servers located in France. No IP address in clear is stored, and the identifiers sent by the website are replaced by keyed fingerprints.

* Terms of service: https://tylercaptcha.com/en/terms/
* Privacy policy (data of the visitors of protected websites, section 3): https://tylercaptcha.com/en/privacy/#s3

== Installation ==

1. In the [Tyler Captcha console](https://console.tylercaptcha.com/console/signup), create a site and add the address of your WordPress to its origins.
2. In WordPress, install and activate the plugin from Plugins › Add New.
3. In Tyler Captcha › Settings, enter the site key and the secret of that site.
4. Watch the dashboard while the site is in observation, then turn the protection on in the console, form by form. Nothing needs to change in WordPress.

On a staging site, use a test key `tk_test_…` with a test secret `tk_sec_test_…`: nothing is ever blocked.

**Optional constants for `wp-config.php`**

* `TYLER_SITE_KEY` and `TYLER_SECRET` replace the keys saved in the settings.
* `TYLER_DISABLED` set to `true` turns the plugin off.
* `TYLER_URL` changes the address of the Tyler Captcha API (the script is then loaded from it too).

== Frequently Asked Questions ==

= Do my visitors have to solve a puzzle? =

No. The check is invisible. Only when a submission looks doubtful and the protection is on, the visitor is asked for one click when they send the form, and what they typed is kept.

= What happens if Tyler Captcha is down? =

The forms keep working: the submission goes through, and the incident is written to the PHP log. A captcha outage never closes your site.

= Which forms are not covered? =

XML-RPC (which accepts a password without any page; if you do not use it, turn it off with `add_filter( 'xmlrpc_enabled', '__return_false' );`), the WooCommerce checkout (including the account it can create), the forms of other plugins (Elementor…), the registration of a multisite network (`wp-signup.php`) and Jetpack comments.

= Does it work with caching and optimization plugins? =

Yes. The script is marked so that optimization plugins (such as Cloudflare Rocket Loader or LiteSpeed Cache) do not merge or delay it.

= Is it free? =

The plugin is free and open source. Tyler Captcha is free up to 2,000 verifications a month, without a credit card; see [the pricing](https://tylercaptcha.com/en/pricing/).

== Changelog ==

= 0.5.0 =
* The WooCommerce account forms are protected: login (My account page and classic checkout), registration and lost password. They follow the switches and the modes of the Login, Registration and Lost password forms; on each of them, the protection starts with its first verified submission.

= 0.4.1 =
* Posts with a comment form no longer contact Tyler Captcha when they load: the script waits until the visitor starts a comment. A visitor who only reads a post sends nothing.

= 0.4.0 =
* The refusal message gives the visitor a reference to quote when contacting you (find the visit with it in the console), a link to the Tyler Captcha help page and, if set, your contact page (new setting, Refusal message). Contact Form 7 shows the same message instead of its spam message.

= 0.3.2 =
* External services: the e-mail address of the sender of a Contact Form 7 message is listed among the data sent.

= 0.3.1 =
* The messages about the keys name Tyler Captcha in full.

= 0.3.0 =
* Contact Form 7: every form is protected. A refused message is reported as spam by Contact Form 7, with its own message.
* A form type added by an update or by a plugin activated later starts protected, like on a new install.

= 0.2.1 =
* The Tyler Captcha script now loads with async: if Tyler is slow to answer, your pages no longer wait for it.

= 0.2.0 =
* New administration: a Tyler Captcha menu with a dashboard and a settings page.
* State of the protection, a card per form with its mode and its counters over 30 days.
* Guided first setup and "Test the connection" button.
* Notice for administrators when the monthly quota is reached.

= 0.1.0 =
* First version: login, registration, lost password and comment forms.
