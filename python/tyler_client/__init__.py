"""Server-to-server Python client for Tyler.

Minimal usage:
    tyler = TylerClient(API_URL, secret="…")
    verdict = await tyler.verify(token, expected_action="audit", subject=domain)

With FastAPI:
    require_human = tyler.dependency(action="audit", subject_field="domain")

    @app.post("/audit")
    async def audit(verdict: Verdict = Depends(require_human)): ...
"""

import hashlib
import logging
import re
from collections.abc import Awaitable, Callable
from dataclasses import dataclass, field

import httpx

__all__ = ["API_URL", "TylerClient", "Verdict"]
log = logging.getLogger("tyler_client")

TOKEN_FIELD = "tyler_token"
TOKEN_HEADER = "x-tyler-token"


API_URL = "https://api.tylercaptcha.com"
# A token is base64url.base64url, ASCII: anything else the visitor sent counts as missing, and never reaches Tyler
_TOKEN_RE = re.compile(r"[A-Za-z0-9_=-]+\.[A-Za-z0-9_=-]+")
_CONTEXT = ("subject", "account", "remote_ip", "login_result")
HELP_URL = "https://tylercaptcha.com/blocked/"        # the help page of a refused visitor, in French
HELP_URL_EN = "https://tylercaptcha.com/en/blocked/"  # in English, for every other language
_REFERENCE_RE = re.compile(r"[0-9a-f]{8}")
_SITE_KEY_RE = re.compile(r"[A-Za-z0-9_]{4,64}")
# The refusal message, in the languages of the widget: message, reference, contact (text, link), help
MESSAGES = {
    "en": ("Your submission could not be verified.", "Reference: {ref}.", "Contact the site: {url}.",
           "Contact the site", "What can I do?"),
    "fr": ("Votre envoi n'a pas pu être vérifié.", "Référence : {ref}.", "Contacter le site : {url}.",
           "Contacter le site", "Que faire ?"),
    "de": ("Ihre Übermittlung konnte nicht überprüft werden.", "Referenz: {ref}.", "Website kontaktieren: {url}.",
           "Website kontaktieren", "Was kann ich tun?"),
    "es": ("No se ha podido verificar su envío.", "Referencia: {ref}.", "Contactar con el sitio: {url}.",
           "Contactar con el sitio", "¿Qué puedo hacer?"),
}


def _lang(lang: str | None) -> str:
    code = (lang or "").strip().lower()[:2]
    return code if code in MESSAGES else "en"


def _esc(text: str) -> str:
    """HTML escaping shared by every SDK: & < > " (attributes are double-quoted)."""
    return text.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;").replace('"', "&quot;")


def _clean_token(value: object, max_length: int) -> str | None:
    if not isinstance(value, str) or not value or len(value) > max_length or not value.isascii():
        return None
    return value if _TOKEN_RE.fullmatch(value) else None


@dataclass
class Verdict:
    ok: bool                      # True when the action is "allow"
    action: str                   # allow | challenge | block
    score: int | None = None      # risk score 0-100, trusted tenants only (None otherwise)
    reasons: list[str] = field(default_factory=list)
    error: str | None = None      # why there is no verdict of Tyler: missing_token, token_already_used, unreachable…
    would_action: str | None = None
    status: str | None = None     # "quota_exceeded": the plan's quota is used up, the submission was not checked
    mode: str | None = None
    decision: str | None = None   # standard | challenge_only | score_only (the site's policy)
    unavailable: bool = False     # Tyler unreachable or not answering with a verdict: the request was let through
    ref: str | None = None        # for login_result(), within 10 minutes
    test: bool = False            # verified with the test key: never blocks
    reference: str | None = None  # the visit's reference (8 characters): the only field to show a refused visitor

    @property
    def is_human(self) -> bool:
        return self.ok

    @property
    def quota_exceeded(self) -> bool:
        return self.status == "quota_exceeded"

    @property
    def enforced(self) -> bool | None:
        """Can Tyler refuse this form? False in observation, with the test key and with score_only."""
        if self.mode is None:
            return None
        return self.mode == "enforce" and not self.test and self.decision != "score_only"


def _reference(value: object) -> str | None:
    return value if isinstance(value, str) and _REFERENCE_RE.fullmatch(value) else None


class TylerClient:
    """Rules of the integration guide, shared by every SDK (conformance/cases.json):
    - Tyler unreachable, or an answer that is not a verdict: allowed (fail_open), Verdict.unavailable;
    - no token, a malformed one, or one Tyler refuses: refused, or allowed with strict=False (observation phase);
    - quota of the plan used up: allowed, Verdict.quota_exceeded."""

    def __init__(self, base_url: str, secret: str, *, timeout: float = 3.0, fail_open: bool = True,
                 strict: bool = True, site_key: str | None = None, contact_url: str | None = None,
                 lang: str = "en", transport: httpx.AsyncBaseTransport | None = None):
        """fail_open: when Tyler is unreachable, let requests through (True) or block them (False).
        strict: refuse a missing or refused token (True), or let it through for the observation phase (False).
        site_key: the public key, needed by login_result() and forget_account(); also put in help_url(), for the
                  help page to show your contact page (set in the console).
        contact_url: your contact page (https://… or a path such as /contact), in the refusal message.
        lang: language of the refusal message by default: en, fr, de or es."""
        if contact_url is not None and not re.match(r"(https?://|/(?!/))", contact_url):
            raise ValueError("Tyler Captcha: contact_url must start with https://, http:// or /")
        self._http = httpx.AsyncClient(base_url=base_url.rstrip("/"), timeout=timeout, transport=transport)
        self._secret = secret
        self._fail_open = fail_open
        self._strict = strict
        self._site_key = site_key
        self._contact_url = contact_url or None
        self._lang = _lang(lang)

    async def aclose(self) -> None:
        await self._http.aclose()

    async def verify(self, token: str | None, *, remote_ip: str | None = None, expected_action: str | None = None,
                     subject: str | None = None, account: str | None = None, challenge_token: str | None = None,
                     login_result: str | None = None) -> Verdict:
        """
        expected_action : the form's data-tyler-action; its settings in the console apply. Always give it.
        subject         : resource targeted by the request (audited domain, e-mail, identifier…); used to detect
                          hammering on one resource and enumeration. Never stored in clear by Tyler.
        account         : the account concerned (account_value()), login_result: "success" | "failure"
        challenge_token : proof of a passed challenge
        """
        token = _clean_token(token, 4096)
        if token is None:
            return self._refused("missing_token")
        body: dict[str, str] = {"secret": self._secret, "token": token}
        if expected_action:
            body["expected_action"] = expected_action
        for name, value in zip(_CONTEXT, (subject, account, remote_ip, login_result)):
            if value is not None and str(value) != "":
                body[name] = str(value)
        proof = _clean_token(challenge_token, 1024)
        if proof is not None:
            body["challenge_token"] = proof

        d, status = await self._call("/api/verify", body)
        if d is None or "success" not in d:
            log.error("Tyler Captcha: no verdict (HTTP %s), %r %s", status, expected_action,
                      "let through" if self._fail_open else "refused")
            error = "invalid_secret" if status == 403 else ("unreachable" if status == 0 else f"http_{status}")
            return Verdict(ok=self._fail_open, action="allow" if self._fail_open else "block", error=error,
                           unavailable=True)
        if d.get("success") is not True:
            error = d.get("error") if isinstance(d.get("error"), str) else "invalid_token"
            return self._refused(error)
        action = d.get("action") if d.get("action") in ("challenge", "block") else "allow"
        verdict = Verdict(
            ok=action == "allow", action=action, score=d.get("score"), reasons=list(d.get("reasons") or []),
            would_action=d.get("would_action"), mode=d.get("mode"), decision=d.get("decision"),
            status=d.get("status"), ref=d.get("ref"), test=bool(d.get("test")),
            reference=_reference(d.get("reference")),
        )
        if verdict.quota_exceeded:
            log.error("Tyler Captcha: monthly quota reached, forms are let through unchecked")
        return verdict

    async def login_result(self, ref: str, success: bool, account: str | None = None) -> bool:
        """Outcome of a login whose password was checked after verify(): the verdict's ref and the same account."""
        body = {"sk": self._need_site_key(), "secret": self._secret, "ref": ref,
                "result": "success" if success else "failure"}
        if account:
            body["account"] = account
        d, _ = await self._call("/api/login/result", body)
        return bool(d and d.get("success") is True)

    async def forget_account(self, account: str) -> bool:
        """Right to erasure: Tyler forgets an account (the value sent to verify())."""
        d, _ = await self._call("/api/account/forget",
                                {"sk": self._need_site_key(), "secret": self._secret, "account": account})
        return bool(d and d.get("success") is True)

    def help_url(self, reference: str | None = None, lang: str | None = None) -> str:
        """Tyler Captcha's help page for a refused visitor: what to try, then how to contact you. The reference
        and the site key go in the fragment (#…), never sent to a server."""
        base = HELP_URL if _lang(lang or self._lang) == "fr" else HELP_URL_EN
        parts = []
        if _reference(reference):
            parts.append(f"ref={reference}")
        if self._site_key and _SITE_KEY_RE.fullmatch(self._site_key):
            parts.append(f"k={self._site_key}")
        return base + ("#" + "&".join(parts) if parts else "")

    def refusal(self, verdict: Verdict, lang: str | None = None) -> dict[str, str]:
        """The JSON body of a refusal: {"error": "refused", "reference", "contact", "help"}. Nothing about the
        cause: the same for every refusal."""
        out = {"error": "refused"}
        if verdict.reference:
            out["reference"] = verdict.reference
        if self._contact_url:
            out["contact"] = self._contact_url
        out["help"] = self.help_url(verdict.reference, lang)
        return out

    def refusal_text(self, verdict: Verdict, lang: str | None = None) -> str:
        """The refusal message in plain text (e-mail, flash message): neutral, with the reference, your contact
        page and the help page."""
        msg, ref, contact, _, help_ = MESSAGES[_lang(lang or self._lang)]
        out = [msg]
        if verdict.reference:
            out.append(ref.format(ref=verdict.reference))
        if self._contact_url:
            out.append(contact.format(url=self._contact_url))
        out.append(f"{help_} {self.help_url(verdict.reference, lang)}")
        return " ".join(out)

    def refusal_html(self, verdict: Verdict, lang: str | None = None) -> str:
        """The refusal message as an HTML paragraph (class tyler-refusal), escaped, ready to show in a form."""
        msg, ref, _, contact, help_ = MESSAGES[_lang(lang or self._lang)]
        out = [_esc(msg)]
        if verdict.reference:
            out.append(_esc(ref).replace("{ref}", f"<code>{verdict.reference}</code>"))
        if self._contact_url:
            out.append(f'<a href="{_esc(self._contact_url)}">{_esc(contact)}</a>.')
        out.append(f'<a href="{_esc(self.help_url(verdict.reference, lang))}" target="_blank" '
                   f'rel="noopener noreferrer">{_esc(help_)}</a>')
        return '<p class="tyler-refusal">' + " ".join(out) + "</p>"

    @staticmethod
    def account_value(internal_id: str | None, typed_login: str = "") -> str:
        """The internal id of an existing account, otherwise "h:" and the SHA-256 of the identifier typed."""
        if internal_id:
            return str(internal_id)
        return "h:" + hashlib.sha256(typed_login.strip().lower().encode()).hexdigest()

    def _refused(self, error: str) -> Verdict:
        if self._strict:
            return Verdict(ok=False, action="block", reasons=[error], error=error)
        log.warning("Tyler Captcha: no valid token (%s), let through (strict off)", error)
        return Verdict(ok=True, action="allow", error=error)

    async def _call(self, path: str, body: dict) -> tuple[dict | None, int]:
        try:
            r = await self._http.post(path, json=body)
        except httpx.HTTPError as e:
            log.warning("Tyler Captcha unreachable: %s", e)
            return None, 0
        try:
            d = r.json()
        except ValueError:
            return None, r.status_code
        return (d if r.status_code == 200 and isinstance(d, dict) else None), r.status_code

    def _need_site_key(self) -> str:
        if not self._site_key:
            raise ValueError("Tyler Captcha: this call needs the site key (site_key=…)")
        return self._site_key

    def dependency(self, *, action: str | None = None, subject_field: str | None = None,
                   allow_challenge: bool = False, send_remote_ip: bool = False,
                   on_reject: Callable[[Verdict], Exception] | None = None) -> Callable[..., Awaitable[Verdict]]:
        """FastAPI dependency: reads the token (form field, JSON or X-Tyler-Token header) and verifies it.

        Refusals get HTTP 403 {"detail": "refused"}, the same for every cause (block, challenge, missing or
        refused token): never tell the visitor why. allow_challenge=True hands challenge verdicts to the route,
        which answers 409 {"challenge": true} (window.tyler.fetch()) or shows the form again.
        send_remote_ip sends request.client.host: only when it is the visitor's real address, which behind a
        reverse proxy needs uvicorn --proxy-headers --forwarded-allow-ips=<proxy address>."""
        from fastapi import HTTPException, Request  # local import: FastAPI stays optional

        async def _dep(request: Request) -> Verdict:
            token, subject = request.headers.get(TOKEN_HEADER), None
            ctype = request.headers.get("content-type", "")
            if "application/json" in ctype:
                try:
                    data = await request.json()
                except ValueError:
                    data = {}
            elif "form" in ctype:
                data = dict(await request.form())
            else:
                data = {}
            if isinstance(data, dict):
                token = token or data.get(TOKEN_FIELD)
                if subject_field:
                    subject = data.get(subject_field)
            ip = request.client.host if (send_remote_ip and request.client) else None
            challenge = request.headers.get("x-tyler-challenge") or (
                data.get("challenge_token") if isinstance(data, dict) else None)
            verdict = await self.verify(token, remote_ip=ip, expected_action=action,
                                        subject=str(subject) if subject else None,
                                        challenge_token=challenge if isinstance(challenge, str) else None)
            if verdict.ok or (allow_challenge and verdict.action == "challenge"):
                return verdict
            raise on_reject(verdict) if on_reject else HTTPException(403, "refused")
        return _dep
