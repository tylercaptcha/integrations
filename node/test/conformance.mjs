// Replays ../../conformance/cases.json, the behavior shared by every Tyler Captcha SDK.
// Runs on Node, Deno and Bun: node test/conformance.mjs, deno run --allow-read test/conformance.mjs, bun test/conformance.mjs
import { readFileSync } from "node:fs";
import { TylerClient } from "../dist/index.js";

export const { cases, help_urls: helpUrls } = JSON.parse(readFileSync(new URL("../../conformance/cases.json", import.meta.url), "utf8"));
const CONTEXT = { subject: "subject", account: "account", remote_ip: "remoteIp",
                  challenge_token: "challengeToken", login_result: "loginResult" };
const fromBase64 = (b64) => Uint8Array.from(atob(b64), (ch) => ch.charCodeAt(0));

export async function run(c) {
  const calls = [];
  const tyler = c.tyler;
  const fakeFetch = async (url, init) => {
    calls.push(JSON.parse(init.body));
    if (!tyler || tyler.unreachable) throw new TypeError("fetch failed");
    return "raw" in tyler ? new Response(tyler.raw, { status: tyler.status })
                          : Response.json(tyler.body, { status: tyler.status });
  };
  const options = { siteKey: c.client?.site_key, contactUrl: c.client?.contact_url, lang: c.client?.lang };
  const client = new TylerClient("tk_sec_x", { strict: c.strict ?? true, fetch: fakeFetch, logger: () => {}, ...options });
  const token = "token_b64" in c ? new TextDecoder().decode(fromBase64(c.token_b64)) : c.token;
  const context = Object.fromEntries(Object.entries(c.context ?? {}).map(([k, v]) => [CONTEXT[k], v]));
  const v = await client.verify(token, { action: c.action, ...context });

  const got = { decision: v.decision, error: v.error, unavailable: v.unavailable, quota_exceeded: v.quotaExceeded,
                enforced: v.enforced, ref: v.ref, calls_tyler: calls.length > 0, reference: v.reference,
                refusal: JSON.stringify(client.refusal(v)) };
  const want = { unavailable: false, quota_exceeded: false, calls_tyler: tyler !== undefined, ...c.expect };
  if ("refusal" in want) want.refusal = JSON.stringify(want.refusal);
  for (const [kind, render] of [["refusal_text", "refusalText"], ["refusal_html", "refusalHtml"]]) {
    for (const [language, text] of Object.entries(c.expect[kind] ?? {})) {
      got[`${kind}.${language}`] = client[render](v, language);
      want[`${kind}.${language}`] = text;
    }
  }
  const problems = Object.keys(got).filter((k) => k in want && got[k] !== want[k])
    .map((k) => `${k}: ${JSON.stringify(got[k])}, expected ${JSON.stringify(want[k])}`);
  const sent = calls[0] ?? {};
  for (const [k, value] of Object.entries(c.expect.sent ?? {})) {
    if (sent[k] !== value) problems.push(`sent ${k}: ${JSON.stringify(sent[k])}, expected ${JSON.stringify(value)}`);
  }
  for (const k of c.expect.not_sent ?? []) if (k in sent) problems.push(`${k} sent`);
  return problems;
}

export function helpUrlProblems() {
  const problems = [];
  for (const h of helpUrls) {
    const got = new TylerClient("tk_sec_x", { siteKey: h.site_key ?? undefined }).helpUrl(h.reference, h.lang);
    if (got !== h.url) problems.push(`helpUrl(${h.reference}, ${h.lang}): ${got}, expected ${h.url}`);
  }
  return problems;
}

if (import.meta.main ?? process.argv[1] === new URL(import.meta.url).pathname) {
  let failed = 0;
  for (const c of cases) {
    const problems = await run(c);
    console.log((problems.length ? "FAIL " : "ok   ") + c.name + (problems.length ? ": " + problems.join("; ") : ""));
    failed += problems.length > 0;
  }
  for (const p of helpUrlProblems()) { console.log("FAIL " + p); failed += 1; }
  console.log(failed ? `\n${failed} failed` : `\nall ${cases.length} cases and ${helpUrls.length} help URLs passed`);
  process.exit(failed ? 1 : 0);
}
