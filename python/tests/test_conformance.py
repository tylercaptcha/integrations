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

CASES = json.loads((pathlib.Path(__file__).resolve().parents[2] / "conformance" / "cases.json").read_text())["cases"]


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
                         transport=httpx.MockTransport(answer))
    token = (base64.b64decode(case["token_b64"]).decode("utf-8", "surrogateescape")
             if "token_b64" in case else case["token"])
    v = await client.verify(token, expected_action=case["action"], **case.get("context", {}))
    await client.aclose()

    got = {"decision": v.action, "error": v.error, "unavailable": v.unavailable, "quota_exceeded": v.quota_exceeded,
           "enforced": v.enforced, "ref": v.ref, "calls_tyler": bool(calls)}
    want = {"unavailable": False, "quota_exceeded": False, "calls_tyler": tyler is not None, **case["expect"]}
    problems = [f"{k}: {got[k]!r}, expected {want[k]!r}" for k in got if k in want and got[k] != want[k]]
    sent = calls[0] if calls else {}
    problems += [f"sent {k}: {sent.get(k)!r}, expected {v!r}" for k, v in case["expect"].get("sent", {}).items()
                 if sent.get(k) != v]
    problems += [f"{k} sent" for k in case["expect"].get("not_sent", []) if k in sent]
    return problems


def test_conformance():
    failures = {c["name"]: p for c in CASES if (p := asyncio.run(run(c)))}
    assert not failures, failures


if __name__ == "__main__":
    failed = 0
    for c in CASES:
        p = asyncio.run(run(c))
        print(("FAIL " if p else "ok   ") + c["name"] + (" — " + "; ".join(p) if p else ""))
        failed += bool(p)
    print(f"\n{failed} failed" if failed else f"\nall {len(CASES)} cases passed")
    sys.exit(1 if failed else 0)
