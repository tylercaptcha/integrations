"""The FastAPI dependency, through a real FastAPI application (skipped when FastAPI is not installed)."""
import json
import pathlib
import sys

import httpx
import pytest

pytest.importorskip("fastapi")
pytest.importorskip("multipart")
from fastapi import Depends, FastAPI  # noqa: E402
from fastapi.testclient import TestClient  # noqa: E402

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parents[1]))
from tyler_client import TylerClient, Verdict  # noqa: E402

ACTIONS = {"good.x": "allow", "bad.x": "block", "hmm.x": "challenge"}


def make_app(**options) -> tuple[TestClient, list[dict]]:
    calls: list[dict] = []

    def answer(request: httpx.Request) -> httpx.Response:
        body = json.loads(request.content)
        calls.append(body)
        action = "allow" if body.get("challenge_token") == "proof.x" else ACTIONS[body["token"]]
        return httpx.Response(200, json={"success": True, "action": action})

    tyler = TylerClient("https://api.tylercaptcha.com", "tk_sec_x", transport=httpx.MockTransport(answer))
    app = FastAPI()

    @app.post("/contact")
    async def contact(verdict: Verdict = Depends(tyler.dependency(action="contact", subject_field="email",
                                                                  **options))):
        return {"action": verdict.action}

    return TestClient(app), calls


def test_form_post_allowed_with_action_and_subject():
    client, calls = make_app()
    r = client.post("/contact", data={"tyler_token": "good.x", "email": "a@example.com"})
    assert r.status_code == 200
    assert calls[-1]["expected_action"] == "contact" and calls[-1]["subject"] == "a@example.com"


def test_json_body_and_header():
    client, calls = make_app()
    assert client.post("/contact", json={"tyler_token": "good.x"}).status_code == 200
    assert client.post("/contact", json={}, headers={"X-Tyler-Token": "good.x"}).status_code == 200


def test_refused_and_missing_token_answer_403():
    client, calls = make_app()
    assert client.post("/contact", data={"tyler_token": "bad.x"}).status_code == 403
    assert client.post("/contact", data={}).status_code == 403
    assert len(calls) == 1                 # a missing token never reaches Tyler


def test_every_refusal_gets_the_same_neutral_answer():
    client, _ = make_app()
    answers = [client.post("/contact", data=data) for data in
               ({"tyler_token": "bad.x"}, {"tyler_token": "hmm.x"}, {}, {"tyler_token": "not a token"})]
    assert {(r.status_code, r.text) for r in answers} == {(403, '{"detail":"refused"}')}


def test_remote_ip_only_on_request():
    client, calls = make_app()
    client.post("/contact", data={"tyler_token": "good.x"})
    assert "remote_ip" not in calls[-1]
    client, calls = make_app(send_remote_ip=True)
    client.post("/contact", data={"tyler_token": "good.x"})
    assert calls[-1]["remote_ip"] == "testclient"


def test_challenge():
    client, _ = make_app()
    assert client.post("/contact", data={"tyler_token": "hmm.x"}).status_code == 403
    r = client.post("/contact", data={"tyler_token": "hmm.x"}, headers={"X-Tyler-Challenge": "proof.x"})
    assert r.status_code == 200
    client, _ = make_app(allow_challenge=True)
    assert client.post("/contact", data={"tyler_token": "hmm.x"}).json() == {"action": "challenge"}
