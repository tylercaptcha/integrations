# Tyler Captcha integrations

[![CI](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml/badge.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml) [![WordPress](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml/badge.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml) [![Packagist](https://img.shields.io/packagist/v/tylercaptcha/tyler-captcha)](https://packagist.org/packages/tylercaptcha/tyler-captcha) [![PyPI](https://img.shields.io/pypi/v/tyler-captcha)](https://pypi.org/project/tyler-captcha/)

SDKs and plugins for [Tyler Captcha](https://tylercaptcha.com/), the invisible captcha. How it works and how to
integrate it by hand: the [integration guide](https://tylercaptcha.com/docs/).

| Folder | What | Install | Tested on |
|---|---|---|---|
| [php](php) | Server-side verification, no dependency | `composer require tylercaptcha/tyler-captcha` | [![PHP tested](https://img.shields.io/badge/PHP-7.4%20%E2%80%93%208.6-777bb4)](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml) |
| [python](python) | Server-side verification, asyncio (httpx), FastAPI dependency | `pip install tyler-captcha` | [![Python tested](https://img.shields.io/badge/Python-3.11%20%E2%80%93%203.15-3776ab)](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml) |
| [wordpress](wordpress) | Login, registration, lost password and comments | WordPress plugin | [![WordPress tested](https://img.shields.io/badge/WordPress-6.5%20%E2%80%93%207.1-21759b)](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml) [![PHP tested](https://img.shields.io/badge/PHP-7.4%20%E2%80%93%208.6-777bb4)](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml) |
| [conformance](conformance) | The behavior every SDK must have, as test cases | | |

Every SDK applies the same rules (missing or forged token, Tyler unreachable, quota used up…) and proves it by
replaying [conformance/cases.json](conformance/cases.json) in its tests.

## Tested versions

The badges show the versions the CI runs on each change: PHP and Python SDKs on every supported version,
the WordPress plugin in real WordPress installs (oldest supported, last 6.x, latest release, and every Monday the
newest WordPress on the newest PHP). See `.github/workflows/`.

## Versions

Each package has its own versions, tagged with its folder: `php-v0.1.0`, `python-v0.2.0`, `wordpress-v0.2.0`.
The PHP package is published from a read-only copy of `php/` (Packagist needs `composer.json` at the root of a
repository).

## Security

Report a vulnerability with the [contact form](https://tylercaptcha.com/?topic=security#contact), not in an issue.
