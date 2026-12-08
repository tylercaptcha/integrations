import assert from "node:assert/strict";
import { test } from "node:test";
import { TylerClient } from "../dist/index.js";

const fake = (answer, calls = []) => async (url, init) => {
  calls.push({ url, body: JSON.parse(init.body), headers: init.headers });
  return typeof answer === "function" ? answer(url) : Response.json(answer.body, { status: answer.status ?? 200 });
};

test("accountValue: internal id, otherwise the same hash as the other SDKs", async () => {
  assert.equal(await TylerClient.accountValue("42", "bob"), "42");
  assert.equal(await TylerClient.accountValue(42), "42");
  // sha256("bob@example.com"), as in PHP Client::account() and Python account_value()
  assert.equal(await TylerClient.accountValue(null, "  Bob@Example.com "),
    "h:5ff860bf1190596c7188ab851db691f0f3169c453936e9e1eba2f9a47f7a0018");
});

test("loginResult, forgetAccount and checkKeys", async () => {
  const calls = [];
  const tyler = new TylerClient("tk_sec_x", { siteKey: "tk_pub_x", fetch: fake({ body: { success: true } }, calls) });
  assert.equal(await tyler.loginResult("R", false, "42"), true);
  assert.deepEqual(calls[0].body, { sk: "tk_pub_x", secret: "tk_sec_x", ref: "R", result: "failure", account: "42" });
  assert.ok(calls[0].url.endsWith("/api/login/result"));
  assert.equal(await tyler.forgetAccount("42"), true);
  assert.ok(calls[1].url.endsWith("/api/account/forget"));
  assert.equal(await tyler.checkKeys(), true);
  const refused = new TylerClient("tk_sec_x", { siteKey: "tk_pub_x", fetch: fake({ status: 403, body: {} }) });
  assert.equal(await refused.checkKeys(), false);
  const down = new TylerClient("tk_sec_x", { siteKey: "k", fetch: async () => { throw new TypeError("x"); },
                                             logger: () => {} });
  assert.equal(await down.checkKeys(), null);
  await assert.rejects(() => new TylerClient("s").loginResult("R", true), /site key/);
});

test("timeout: let through, unavailable", async () => {
  // A server that never answers; the timer stands for its socket, which keeps the process alive
  const slow = (url, init) => new Promise((_, reject) => {
    const socket = setTimeout(() => {}, 10_000);
    init.signal.addEventListener("abort", () => { clearTimeout(socket); reject(init.signal.reason); });
  });
  const logs = [];
  const tyler = new TylerClient("s", { timeout: 50, fetch: slow, logger: (l, m) => logs.push(l) });
  const v = await tyler.verify("a.b", { action: "contact" });
  assert.equal(v.allowed, true);
  assert.equal(v.unavailable, true);
  assert.equal(v.error, "unreachable");
  assert.deepEqual(logs, ["warning", "error"]);
});

test("verdict details", async () => {
  const tyler = new TylerClient("s", { fetch: fake({ body: {
    success: true, action: "block", score: 91, reasons: ["a", 3], mode: "observe", would_action: "block",
    challenge_passed: false } }) });
  const v = await tyler.verify("a.b", { action: "contact" });
  assert.equal(v.blocked, true);
  assert.equal(v.score, 91);
  assert.deepEqual(v.reasons, ["a"]);
  assert.equal(v.wouldAction, "block");
  assert.equal(v.challengePassed, false);
  assert.equal(v.enforced, false);
});

test("an empty secret is a configuration error", () => {
  assert.throws(() => new TylerClient(""), /secret/);
});

test("VERSION matches package.json", async () => {
  const { VERSION } = await import("../dist/index.js");
  const { readFileSync } = await import("node:fs");
  assert.equal(VERSION, JSON.parse(readFileSync(new URL("../package.json", import.meta.url), "utf8")).version);
});
