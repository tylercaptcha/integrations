// Compiled with tsc --noEmit in CI: the integrations fit the real Express and Fastify types.
import express from "express";
import Fastify from "fastify";
import { TylerClient, type Verdict } from "../dist/index.js";

const tyler = new TylerClient("tk_sec_x", { siteKey: "tk_pub_x" });

const app = express();
app.post("/contact", tyler.express({ action: "contact", subjectField: "email" }), (req, res) => {
  const verdict = res.locals.tyler as Verdict;
  res.json({ ok: verdict.allowed });
});
app.post("/custom", tyler.express({ action: "c", onReject: (v, req, res) => res.status(400).json({}) }), () => {});

const f = Fastify();
f.post("/contact", { preHandler: tyler.fastify({ action: "contact" }) }, async () => ({ ok: true }));

export async function POST(request: Request): Promise<Response> {
  const verdict = await tyler.verifyRequest(request, { action: "contact", subjectField: "email" });
  if (verdict.needsChallenge) return Response.json({ challenge: true }, { status: 409 });
  if (!verdict.allowed) return Response.json({ error: "refused" }, { status: 403 });
  const account = await TylerClient.accountValue(null, "bob");
  if (verdict.ref) await tyler.loginResult(verdict.ref, true, account);
  return Response.json({ ok: true });
}
