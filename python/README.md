# Tyler Captcha for Python

[![CI](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml/badge.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml) [![PyPI](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/python-version.svg)](https://pypi.org/project/tyler-captcha/) [![Python tested](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/python-tested.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml) [![License: MIT](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/license-mit.svg)](https://github.com/tylercaptcha/integrations/blob/main/python/LICENSE)

Server-side verification for [Tyler Captcha](https://tylercaptcha.com/). Python 3.11+, asyncio (httpx).

```python
from tyler_client import API_URL, TylerClient

tyler = TylerClient(API_URL, secret=os.environ["TYLER_SECRET"])
verdict = await tyler.verify(token, expected_action="contact", subject=email)
if not verdict.ok:
    ...  # refuse, with a neutral message
```

With FastAPI, a dependency reads the token (field or `X-Tyler-Token` header) and answers 403 on its own:

```python
require_human = tyler.dependency(action="contact", subject_field="email")

@app.post("/contact")
async def contact(verdict: Verdict = Depends(require_human)): ...
```

Rules (the same for every SDK, see `conformance/`): Tyler unreachable or in error, allowed (`verdict.unavailable`);
missing, malformed or refused token, refused, or allowed with `strict=False` during observation; quota used up,
allowed (`verdict.quota_exceeded`). Logins: `account=TylerClient.account_value(id, typed_login)`, then
`login_result(verdict.ref, success, account)` (needs `site_key=`); erasure: `forget_account(account)`.

Tests: `python tests/test_conformance.py`.
