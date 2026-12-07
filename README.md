# Tyler Captcha integrations

SDKs and plugins for [Tyler Captcha](https://tylercaptcha.com/), the invisible captcha. How it works and how to
integrate it by hand: the [integration guide](https://tylercaptcha.com/docs/).

| Folder | What | Package |
|---|---|---|
| [php](php) | Server-side verification, PHP 7.4+, no dependency | `composer require tylercaptcha/tyler-captcha` |
| [python](python) | Server-side verification, asyncio (httpx), FastAPI dependency | `pip install tyler-captcha` |
| [wordpress](wordpress) | Login, registration, lost password and comments | WordPress plugin |
| [conformance](conformance) | The behavior every SDK must have, as test cases | |

Every SDK applies the same rules (missing or forged token, Tyler unreachable, quota used up…) and proves it by
replaying [conformance/cases.json](conformance/cases.json) in its tests.

## Versions

Each package has its own versions, tagged with its folder: `php-v0.1.0`, `python-v0.2.0`, `wordpress-v0.2.0`.
The PHP package is published from a read-only copy of `php/` (Packagist needs `composer.json` at the root of a
repository).

## Security

Report a vulnerability with the [contact form](https://tylercaptcha.com/?topic=security#contact), not in an issue.
