"""Replays ../conformance/cases.json, the behavior shared by every Tyler Captcha SDK.
python tests/test_conformance.py, or pytest."""
import asyncio
import base64
import json
import pathlib
import sys

import httpx

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parents[1]))
from tyler_client import TylerClient  # noqa: E402

DOC = json.loads((pathlib.Path(__file__).resolve().parents[2] / "conformance" / "cases.json").read_text())
CASES, HELP_URLS = DOC["cases"], DOC["help_urls"]


async def run(case: dict) -> list[str]:
    calls: list[dict] = []
    tyler = case.get("tyler")

    def answer(request: httpx.Request) -> httpx.Response:
        calls.append(json.loads(request.content))
        if tyler is None or tyler.get("unreachable"):
            raise httpx.ConnectError("unreachable", request=request)
        if "raw" in tyler:
            return httpx.Response(tyler["status"], text=tyler["raw"])
        return httpx.Response(tyler["status"], json=tyler["body"])

    client = TylerClient("https://api.tylercaptcha.com", "tk_sec_x", strict=case.get("strict", True),
                         transport=httpx.MockTransport(answer), **case.get("client", {}))
    token = (base64.b64decode(case["token_b64"]).decode("utf-8", "surrogateescape")
             if "token_b64" in case else case["token"])
    v = await client.verify(token, expected_action=case["action"], **case.get("context", {}))
    await client.aclose()

    got = {"decision": v.action, "error": v.error, "unavailable": v.unavailable, "quota_exceeded": v.quota_exceeded,
           "enforced": v.enforced, "ref": v.ref, "calls_tyler": bool(calls), "reference": v.reference,
           "refusal": client.refusal(v)}
    for kind, render in (("refusal_text", client.refusal_text), ("refusal_html", client.refusal_html)):
        for lang in case["expect"].get(kind, {}):
            got[f"{kind}.{lang}"] = render(v, lang)
    flat = {f"{k}.{lang}": text for k in ("refusal_text", "refusal_html") for lang, text in
            case["expect"].get(k, {}).items()}
    want = {"unavailable": False, "quota_exceeded": False, "calls_tyler": tyler is not None, **case["expect"], **flat}
    problems = [f"{k}: {got[k]!r}, expected {want[k]!r}" for k in got if k in want and got[k] != want[k]]
    sent = calls[0] if calls else {}
    problems += [f"sent {k}: {sent.get(k)!r}, expected {v!r}" for k, v in case["expect"].get("sent", {}).items()
                 if sent.get(k) != v]
    problems += [f"{k} sent" for k in case["expect"].get("not_sent", []) if k in sent]
    return problems


def help_urls() -> list[str]:
    problems = []
    for h in HELP_URLS:
        client = TylerClient("https://api.tylercaptcha.com", "tk_sec_x", site_key=h["site_key"])
        got = client.help_url(h["reference"], h["lang"])
        if got != h["url"]:
            problems.append(f"help_url({h['reference']!r}, {h['lang']!r}): {got!r}, expected {h['url']!r}")
    return problems


def test_conformance():
    failures = {c["name"]: p for c in CASES if (p := asyncio.run(run(c)))}
    assert not failures, failures


def test_help_urls():
    assert not help_urls()


if __name__ == "__main__":
    failed = 0
    for c in CASES:
        p = asyncio.run(run(c))
        print(("FAIL " if p else "ok   ") + c["name"] + (": " + "; ".join(p) if p else ""))
        failed += bool(p)
    for p in help_urls():
        print("FAIL " + p)
        failed += 1
    print(f"\n{failed} failed" if failed else f"\nall {len(CASES)} cases and {len(HELP_URLS)} help URLs passed")
    sys.exit(1 if failed else 0)
