# Tyler Captcha integrations

[![CI](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml/badge.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml) [![WordPress](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml/badge.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml) [![Packagist](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/php-version.svg)](https://packagist.org/packages/tylercaptcha/tyler-captcha) [![PyPI](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/python-version.svg)](https://pypi.org/project/tyler-captcha/) [![npm](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/node-version.svg)](https://www.npmjs.com/package/tyler-captcha)

SDKs and plugins for [Tyler Captcha](https://tylercaptcha.com/), the invisible captcha. How it works and how to
integrate it by hand: the [integration guide](https://tylercaptcha.com/docs/).

| Folder | What | Install | Tested on |
|---|---|---|---|
| [php](php) | Server-side verification, no dependency | `composer require tylercaptcha/tyler-captcha` | [![PHP tested](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/php-tested.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml) |
| [python](python) | Server-side verification, asyncio (httpx), FastAPI dependency | `pip install tyler-captcha` | [![Python tested](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/python-tested.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml) |
| [node](node) | Server-side verification, TypeScript, Express, Fastify, Next.js and web `Request` | `npm install tyler-captcha` | [![Node.js tested](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/node-tested.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml) |
| [wordpress](wordpress) | Login, registration, lost password, comments, WooCommerce accounts and Contact Form 7 | WordPress plugin | [![WordPress tested](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/wordpress-tested.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml) [![PHP tested](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/wordpress-php-tested.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml) |
| [conformance](conformance) | The behavior every SDK must have, as test cases | | |

Every SDK applies the same rules (missing or forged token, Tyler unreachable, quota used up…) and proves it by
replaying [conformance/cases.json](conformance/cases.json) in its tests.

## Tested versions

The badges show the versions the CI runs on each change: PHP, Python and Node.js SDKs on every supported version
(the Node.js conformance cases also on Deno and Bun), the WordPress plugin in real WordPress installs (oldest supported, last 6.x, latest release, and every Monday the
newest WordPress on the newest PHP). See `.github/workflows/`.

## Versions

Each package has its own versions, tagged with its folder: `php-v0.1.0`, `python-v0.2.1`, `node-v0.1.0`,
`wordpress-v0.2.0`.
The PHP package is published from a read-only copy of `php/` (Packagist needs `composer.json` at the root of a
repository).

## Security

Report a vulnerability with the [contact form](https://tylercaptcha.com/?topic=security#contact), not in an issue.
