# Tyler Captcha for Python

[![CI](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml/badge.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml) [![PyPI](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/python-version.svg)](https://pypi.org/project/tyler-captcha/) [![Python tested](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/python-tested.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml) [![License: MIT](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/license-mit.svg)](https://github.com/tylercaptcha/integrations/blob/main/python/LICENSE)

Server-side verification for [Tyler Captcha](https://tylercaptcha.com/), the invisible captcha. Python 3.11 or
later; its only dependency is [httpx](https://www.python-httpx.org/).

```bash
pip install tyler-captcha
```

The client works with any framework, or none. FastAPI gets a ready-made dependency: `pip install
"tyler-captcha[fastapi]"` adds FastAPI, which this package otherwise never imports.

## Verify a form

The page loads the script and marks the form (see the [integration guide](https://tylercaptcha.com/docs/)):

```html
<script src="https://js.tylercaptcha.com/v1/api.js" data-sitekey="tk_pub_…" async></script>
<form method="post" action="/contact" data-tyler data-tyler-action="contact">…</form>
```

Keep `async`: with `defer`, the page's other scripts would wait for Tyler's. Page code that calls `window.tyler`
goes through `tylerReady()`, from the [integration guide](https://tylercaptcha.com/en/docs/): the script may not have
arrived yet.

The script adds a `tyler_token` field to the form. Requests sent in JavaScript carry the token in the
`X-Tyler-Token` header instead. On the server, read whichever is present and verify it:

```python
import os
from tyler_client import API_URL, TylerClient

tyler = TylerClient(API_URL, secret=os.environ["TYLER_SECRET"])

verdict = await tyler.verify(token, expected_action="contact", subject=email)
if not verdict.ok:
    ...  # refuse with HTTP 403 and a neutral message
# … handle the form
```

`expected_action` is the form's `data-tyler-action`: always pass it, its settings in the console apply. `subject` is
optional: the resource the request targets (the e-mail address, the audited domain…). It helps Tyler see one target
being hammered; Tyler never stores it in clear.

The client is asynchronous. In an async application (FastAPI, Starlette, Django under ASGI, Quart…), create it once
at startup and reuse it, then call `await tyler.aclose()` at shutdown. In synchronous code (Flask, Django under
WSGI, a script), see [below](#synchronous-code-flask-django-under-wsgi).

## FastAPI

A dependency reads the token (form field, JSON body or `X-Tyler-Token` header), verifies it, and answers 403 on its
own:

```python
from fastapi import Depends, FastAPI
from tyler_client import Verdict

app = FastAPI()
require_human = tyler.dependency(action="contact", subject_field="email")

@app.post("/contact")
async def contact(verdict: Verdict = Depends(require_human)):
    ...  # only reached when the visitor is allowed
```

Every refusal gets the same answer, HTTP 403 `{"detail": "refused"}`, whatever its cause: the visitor never learns
why. `subject_field` names the field of the request whose value is sent as `subject`. Reading HTML form posts needs
`python-multipart`, as for any FastAPI form. Other options: `on_reject=lambda verdict: MyError()` raises your own
exception instead of the 403 (keep its message neutral too); `allow_challenge=True` hands you the verdicts that ask
for a challenge (see [the challenge](#the-challenge)); `send_remote_ip=True` sends `request.client.host`, only
when it is the visitor's real address: behind a reverse proxy, start uvicorn with `--proxy-headers
--forwarded-allow-ips=<proxy address>`, otherwise it is the proxy's address.

## Django

With an async view (Django under ASGI), the client created at startup is reused across requests:

```python
from django.http import HttpResponseForbidden

async def contact(request):
    token = request.POST.get("tyler_token") or request.headers.get("X-Tyler-Token")
    verdict = await tyler.verify(token, expected_action="contact", subject=request.POST.get("email"))
    if not verdict.ok:
        return HttpResponseForbidden("Your submission could not be verified, please try again.")
    ...
```

Under WSGI, Django runs every async view in an event loop of its own: a client kept between requests would be
tied to a loop that no longer exists. Use the synchronous helper below in that case.

## Synchronous code (Flask, Django under WSGI)

Run each verification in its own event loop, with a client that lives only for that call:

```python
import asyncio
import os
from tyler_client import API_URL, TylerClient

def tyler_verify(token, **options):
    async def run():
        tyler = TylerClient(API_URL, secret=os.environ["TYLER_SECRET"])
        try:
            return await tyler.verify(token, **options)
        finally:
            await tyler.aclose()
    return asyncio.run(run())
```

With Flask:

```python
from flask import Flask, abort, request

app = Flask(__name__)

@app.post("/contact")
def contact():
    token = request.form.get("tyler_token") or request.headers.get("X-Tyler-Token")
    verdict = tyler_verify(token, expected_action="contact", subject=request.form.get("email"))
    if not verdict.ok:
        abort(403)
    ...
```

The cost is one new connection to Tyler per verification, a few milliseconds: fine for forms.

## What the client decides for you

| Situation | Verdict |
|---|---|
| Tyler says `allow`, `challenge` or `block` | That decision |
| No token, malformed token, or a token Tyler refuses (replayed, expired, from another site) | `block`, or `allow` with `strict=False` |
| Tyler unreachable, slow (3 s), or answering with an error | `allow`: a captcha outage must not take your site down. `verdict.unavailable` is true, and the incident is logged |
| Monthly quota of the plan used up | `allow`, unchecked. `verdict.quota_exceeded` is true, and the incident is logged |

`verdict.ok` is true for `allow` only; `verdict.action` gives the decision. `strict=False` is for the observation
phase: nothing is refused until you turn protection on in the console.

Never show the visitor why they were refused: the same neutral message for every refusal. `verdict.reasons`,
`verdict.score`, `verdict.would_action` and `verdict.error` are for your logs only.

## The refusal message

A refused visitor needs a way out. `verdict.reference` is the reference of the visit (8 characters, `None` without a
token): the only field you may show them. They quote it when contacting you, and you find the visit with it in the
console (Visits). The client builds the message for you:

```python
tyler = TylerClient(API_URL, secret, site_key="tk_pub_…", contact_url="/contact", lang="en")

tyler.refusal_text(verdict)   # "Your submission could not be verified. Reference: 3f9a12c0. Contact the site: /contact. What can I do? https://tylercaptcha.com/en/blocked/#ref=3f9a12c0&k=tk_pub_…"
tyler.refusal_html(verdict)   # the same as an escaped <p class="tyler-refusal">, with links
tyler.refusal(verdict)        # {"error": "refused", "reference": …, "contact": …, "help": …}, for a JSON answer
tyler.help_url(verdict.reference)
```

The help page (`https://tylercaptcha.com/blocked/` in French, `/en/blocked/` otherwise) tells the visitor what to try
and sends them back to you, never to Tyler Captcha; with `site_key`, it shows the contact page set in the console for
your site. The reference and the key are in the fragment of the address, which the browser does not send. Languages:
`en`, `fr`, `de`, `es` (`lang` of the client, or of each call). With FastAPI, answer it from `on_reject`:
`tyler.dependency(action="contact", on_reject=lambda v: HTTPException(403, tyler.refusal(v)))`.

## The challenge

Usually there is nothing to do: when Tyler already hesitates as the visitor sends the form, the script opens the
challenge right away, before anything is sent, and the proof travels with the token. Your server gets `allow`. If
the visitor closes the challenge, nothing is sent.

Rarely, the doubt only appears when your server verifies the token (it sent `subject` or `account`, for example).
Then offer the one-click challenge instead of refusing:

- **Requests sent with `window.tyler.fetch()`**: answer HTTP 409 with `{"challenge": true}`. The script opens the
  challenge, then sends the request again with a proof in the `X-Tyler-Challenge` header.
- **HTML forms**: show the form again, with its values and the `data-tyler-challenge` attribute on the `<form>`. On
  the next submission, the script opens the challenge first, then sends the form with a `challenge_token` field.

Pass the proof to the verification:

```python
proof = form.get("challenge_token") or headers.get("X-Tyler-Challenge")
verdict = await tyler.verify(token, expected_action="contact", challenge_token=proof)
if verdict.action == "challenge":     # sent with window.tyler.fetch(); a form: show it again instead
    return JSONResponse({"challenge": True}, status_code=409)
if not verdict.ok:
    return JSONResponse({"error": "refused"}, status_code=403)
```

With the FastAPI dependency, `allow_challenge=True` lets challenge verdicts through to your route, which answers
the 409 or shows the form again; the dependency already reads the proof.

## Logins and accounts

Tell Tyler which account each request is about, and whether a login succeeded: it then sees account farms and
credential stuffing. The site key is needed for these calls.

```python
tyler = TylerClient(API_URL, secret=os.environ["TYLER_SECRET"], site_key="tk_pub_…")

user = await find_user(form["login"])                    # your code; None if unknown
account = TylerClient.account_value(str(user.id) if user else None, form["login"])

verdict = await tyler.verify(token, expected_action="signin", account=account)
if verdict.action == "block":
    ...  # refuse with HTTP 403

ok = user is not None and check_password(form["password"], user.hash)
if verdict.ref:
    await tyler.login_result(verdict.ref, ok, account)     # every attempt, successful or not
```

`account_value()` gives the internal id of an existing account, otherwise a hash of the identifier typed: the
identifier itself never leaves your server. When an account is deleted: `await tyler.forget_account(account)`.

## Options

```python
TylerClient(API_URL, secret, *,
    site_key=None,     # the public key, for login_result() and forget_account(); in help_url()
    contact_url=None,  # your contact page (https://… or /contact), in the refusal message
    lang="en",         # language of the refusal message: en, fr, de, es
    strict=True,       # False: a missing or refused token is let through (observation)
    timeout=3.0,       # seconds, past which the request is let through
    fail_open=True,    # False: refuse when Tyler is unreachable, instead of letting through
    transport=None,    # an httpx.AsyncBaseTransport, for proxies or tests (httpx.MockTransport)
)
```

Incidents are logged on the `tyler_client` logger of the standard `logging` module. In pre-production, use the
test key `tk_test_…` with a test secret `tk_sec_test_…`: it never blocks, and `verdict.test` is true. The two pairs
do not mix.

## Tests

```bash
pip install httpx pytest
pytest -q tests        # or: python tests/test_conformance.py
```

The tests replay the cases of `conformance/`, shared by every Tyler Captcha SDK.

## Source

This package is developed in [tylercaptcha/integrations](https://github.com/tylercaptcha/integrations) (folder
`python/`). Open issues and pull requests there.
