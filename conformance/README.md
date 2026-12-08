# Conformance cases

`cases.json` says what every SDK must decide, case by case: the token received, the action, the context, what Tyler
answers, and the expected verdict. Each SDK replays it with a fake HTTP transport, in its own tests:

- PHP: `php php/tests/conformance.php`
- Python: `python python/tests/test_conformance.py`
- Node.js: `node node/test/conformance.mjs` (after `npm run build` in `node/`)

A rule of the integration guide changes: change it here first, then make every SDK pass.

The rules, in short:

- Tyler's `allow`, `challenge` and `block` are applied as they are; an action this SDK does not know is `allow`.
- A token that is missing or malformed (anything but `base64url.base64url`, ASCII, at most 4096 characters) is
  refused without calling Tyler; so is a token Tyler refuses (`success: false`). With `strict` off, both are allowed.
- Tyler unreachable, slow, or answering with anything but a verdict (HTTP error, 403 included, HTML, JSON without
  `success`): allowed, flagged as unavailable. A captcha outage must not take a site down.
- Quota of the plan used up (`status: quota_exceeded`): allowed, flagged.
- Empty fields are not sent; a malformed challenge proof is dropped.
