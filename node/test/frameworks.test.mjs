// The integrations, through real Express and Fastify servers and web-standard Requests.
import assert from "node:assert/strict";
import { test } from "node:test";
import express from "express";
import Fastify from "fastify";
import formbody from "@fastify/formbody";
import { TylerClient } from "../dist/index.js";

const ACTIONS = { "good.x": "allow", "bad.x": "block", "hmm.x": "challenge" };

function client() {
  const calls = [];
  const tyler = new TylerClient("tk_sec_x", { logger: () => {}, fetch: async (url, init) => {
    const body = JSON.parse(init.body);
    calls.push(body);
    const action = body.challenge_token === "proof.x" ? "allow" : ACTIONS[body.token];
    return Response.json({ success: true, action });
  } });
  return { tyler, calls };
}

const form = (fields) => ({ method: "POST", body: new URLSearchParams(fields),
                            headers: { "Content-Type": "application/x-www-form-urlencoded" } });
const json = (data, headers = {}) => ({ method: "POST", body: JSON.stringify(data),
                                        headers: { "Content-Type": "application/json", ...headers } });

async function listen(server) {
  const s = server.listen(0);
  await new Promise((r) => s.once("listening", r));
  return [`http://127.0.0.1:${s.address().port}`, () => new Promise((r) => s.close(r))];
}

/** The same scenarios, whatever the framework: post(path, init) → Response. */
async function scenarios(post, calls) {
  let r = await post("/contact", form({ tyler_token: "good.x", email: "a@example.com" }));
  assert.equal(r.status, 200);
  assert.deepEqual(await r.json(), { decision: "allow" });
  assert.equal(calls.at(-1).expected_action, "contact");
  assert.equal(calls.at(-1).subject, "a@example.com");

  assert.equal((await post("/contact", json({ tyler_token: "good.x" }))).status, 200);
  assert.equal((await post("/contact", json({}, { "X-Tyler-Token": "good.x" }))).status, 200);

  const n = calls.length;
  r = await post("/contact", form({ email: "a@example.com" }));        // no token: never reaches Tyler
  assert.equal(r.status, 403);
  assert.deepEqual(await r.json(), { error: "refused", help: "https://tylercaptcha.com/en/blocked/" });
  assert.equal(calls.length, n);
  assert.equal((await post("/contact", form({ tyler_token: "bad.x" }))).status, 403);

  // challenge: 409 for window.tyler.fetch() (header), refused for an HTML form, allowed with the proof
  r = await post("/contact", json({}, { "X-Tyler-Token": "hmm.x" }));
  assert.equal(r.status, 409);
  assert.deepEqual(await r.json(), { challenge: true });
  assert.equal((await post("/contact", form({ tyler_token: "hmm.x" }))).status, 403);
  assert.equal((await post("/contact", json({}, { "X-Tyler-Token": "hmm.x", "X-Tyler-Challenge": "proof.x" }))).status, 200);
  assert.equal((await post("/contact", form({ tyler_token: "hmm.x", challenge_token: "proof.x" }))).status, 200);

  // allowChallenge: the route decides
  r = await post("/lenient", form({ tyler_token: "hmm.x" }));
  assert.deepEqual(await r.json(), { decision: "challenge" });
  // onReject
  r = await post("/custom", form({ tyler_token: "bad.x" }));
  assert.equal(r.status, 400);
  assert.equal(await r.text(), "custom block");
}

test("Express", async () => {
  const { tyler, calls } = client();
  const app = express();
  app.use(express.urlencoded({ extended: false }), express.json());
  const reply = (req, res) => res.json({ decision: res.locals.tyler.decision });
  app.post("/contact", tyler.express({ action: "contact", subjectField: "email" }), reply);
  app.post("/lenient", tyler.express({ action: "contact", allowChallenge: true }), reply);
  app.post("/custom", tyler.express({ action: "contact",
    onReject: (verdict, req, res) => res.status(400).send(`custom ${verdict.decision}`) }), reply);
  const [base, close] = await listen(app);
  try {
    await scenarios((path, init) => fetch(base + path, init), calls);
  } finally {
    await close();
  }
});

test("Express without a body parser: the header still works", async () => {
  const { tyler } = client();
  const app = express();
  app.post("/contact", tyler.express({ action: "contact" }), (req, res) => res.json({ ok: true }));
  const [base, close] = await listen(app);
  try {
    assert.equal((await fetch(base + "/contact", json({}, { "X-Tyler-Token": "good.x" }))).status, 200);
    assert.equal((await fetch(base + "/contact", form({ tyler_token: "good.x" }))).status, 403);
  } finally {
    await close();
  }
});

test("Fastify", async () => {
  const { tyler, calls } = client();
  const app = Fastify();
  await app.register(formbody);
  const reply = async (request) => ({ decision: request.tyler.decision });
  app.post("/contact", { preHandler: tyler.fastify({ action: "contact", subjectField: "email" }) }, reply);
  app.post("/lenient", { preHandler: tyler.fastify({ action: "contact", allowChallenge: true }) }, reply);
  app.post("/custom", { preHandler: tyler.fastify({ action: "contact",
    onReject: (verdict, request, r) => r.code(400).send(`custom ${verdict.decision}`) }) }, reply);
  const base = await app.listen({ port: 0, host: "127.0.0.1" });
  try {
    await scenarios((path, init) => fetch(base + path, init), calls);
  } finally {
    await app.close();
  }
});

test("web Request (Next.js route handlers, Hono, Bun, Deno, Workers)", async () => {
  const { tyler, calls } = client();
  // A route handler as in Next.js: export async function POST(request) { … }
  const handler = (options) => async (request) => {
    const verdict = await tyler.verifyRequest(request, { action: "contact", subjectField: "email" });
    if (verdict.needsChallenge && request.headers.has("x-tyler-token") && !options.lenient) {
      return Response.json({ challenge: true }, { status: 409 });
    }
    if (options.custom && verdict.blocked) return new Response("custom block", { status: 400 });
    if (!verdict.allowed && !(options.lenient && verdict.needsChallenge)) {
      return Response.json(tyler.refusal(verdict), { status: 403 });
    }
    return Response.json({ decision: verdict.decision });
  };
  const routes = { "/contact": handler({}), "/lenient": handler({ lenient: true }), "/custom": handler({ custom: true }) };
  await scenarios((path, init) => routes[path](new Request("http://site.test" + path, init)), calls);

  // the body stays readable after verification
  const request = new Request("http://site.test/x", form({ tyler_token: "good.x", email: "e" }));
  await tyler.verifyRequest(request, { action: "contact" });
  assert.equal((await request.formData()).get("email"), "e");
  // a body already read: only the header counts
  const used = new Request("http://site.test/x", form({ tyler_token: "good.x" }));
  await used.text();
  assert.equal((await tyler.verifyRequest(used, { action: "contact" })).error, "missing_token");
});
