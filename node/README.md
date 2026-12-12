# Tyler Captcha for Node.js

[![CI](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml/badge.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml) [![npm](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/node-version.svg)](https://www.npmjs.com/package/tyler-captcha) [![Node.js tested](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/node-tested.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/ci.yml) [![License: MIT](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/license-mit.svg)](https://github.com/tylercaptcha/integrations/blob/main/node/LICENSE)

Server-side verification for [Tyler Captcha](https://tylercaptcha.com/), the invisible captcha. TypeScript types
included, no dependency. Node.js 22 or later. The client only uses web standards (`fetch`, `crypto.subtle`), so it
also runs on Bun, Deno and edge runtimes such as Cloudflare Workers.

```bash
npm install tyler-captcha
```

Ready-made integrations: [Express](#express), [Fastify](#fastify), and any framework built on the standard
`Request` ([Next.js](#nextjs), Hono, SvelteKit, Remix, Nuxt…). Anything else: [`verify()`](#any-other-code).

## The page

The page loads the script and marks the form (see the [integration guide](https://tylercaptcha.com/docs/)):

```html
<script src="https://js.tylercaptcha.com/v1/api.js" data-sitekey="tk_pub_…" async></script>
<form method="post" action="/contact" data-tyler data-tyler-action="contact">…</form>
```

The script adds a `tyler_token` field to the form when it is sent. Requests sent in JavaScript use
`window.tyler.fetch("contact", url, init)`, which adds the `X-Tyler-Token` header (or ask for a token with
`await window.tyler.getToken("contact")`, one per request). Keep `async`: with `defer`, the page's other scripts would
wait for Tyler's. Do not put `data-tyler` on a form your code sends itself: use `window.tyler.fetch` or
`getToken` instead. As the script may not have arrived when your code runs, reach `window.tyler` through
`tylerReady()`:

```js
// Resolves with window.tyler once the script is there; rejected if it failed (blocked, unreachable) or after 10 s
function tylerReady(ms = 10000) {
  if (window.tyler) return Promise.resolve(window.tyler);
  return new Promise((resolve, reject) => {
    const fail = () => { clearTimeout(t); reject(new Error("Tyler unavailable")); };
    const failed = () => !window.tyler && document.querySelector('script[src*="/v1/api.js"]');
    const t = setTimeout(fail, ms);
    document.addEventListener("tyler:ready", () => { clearTimeout(t); resolve(window.tyler); }, { once: true });
    // An async script holds back the load event: page loaded without window.tyler, the script failed
    if (document.readyState === "complete") { if (failed()) fail(); }
    else window.addEventListener("load", () => { if (failed()) fail(); }, { once: true });
  });
}
```

Create the client once, at startup:

```js
import { TylerClient } from "tyler-captcha";

const tyler = new TylerClient(process.env.TYLER_SECRET);
```

## Express

```js
import express from "express";

const app = express();
app.use(express.urlencoded({ extended: false }), express.json());

app.post("/contact", tyler.express({ action: "contact", subjectField: "email" }), (req, res) => {
  // only reached when the visitor is allowed; the verdict is in res.locals.tyler
});
```

The middleware reads the token (the `tyler_token` field or the `X-Tyler-Token` header), verifies it, and answers
HTTP 403 with `tyler.refusal(verdict)` (`{"error": "refused", "reference", "contact", "help"}`, see
[The refusal message](#the-refusal-message)) unless the visitor is allowed. It works with Express 4 and 5; the field needs a body
parser before it, the header does not.

- `action`: the form's `data-tyler-action`. Always give it: its settings in the console apply.
- `subjectField`: the field whose value is sent as the subject, the resource the request targets (the e-mail
  address, the audited domain…). It helps Tyler see one target being hammered; Tyler never stores it in clear.
- `onReject: (verdict, req, res, next) => …`: answer a refusal yourself, for instance by showing the form again.
- `allowChallenge`, `sendRemoteIp`: see [the challenge](#the-challenge) and [options](#options).

## Fastify

```js
app.post("/contact", { preHandler: tyler.fastify({ action: "contact", subjectField: "email" }) },
  async (request, reply) => {
    // only reached when the visitor is allowed; the verdict is in request.tyler
  });
```

Same options as Express; `onReject` receives `(verdict, request, reply)`. HTML form posts need
`@fastify/formbody`, as for any Fastify form.

## Next.js

In a route handler, `verifyRequest()` reads the token from the form, the JSON body or the header. The body is read
from a copy, and stays readable:

```ts
// app/api/contact/route.ts
import { tyler } from "@/lib/tyler";   // export const tyler = new TylerClient(process.env.TYLER_SECRET!)

export async function POST(request: Request) {
  const verdict = await tyler.verifyRequest(request, { action: "contact", subjectField: "email" });
  if (verdict.needsChallenge) return Response.json({ challenge: true }, { status: 409 });
  if (!verdict.allowed) return Response.json(tyler.refusal(verdict), { status: 403 });
  const data = await request.json();
  // … handle the form
}
```

The same code works in every framework whose handlers receive a standard `Request`: Hono (`c.req.raw`),
SvelteKit (`event.request`), Remix and React Router (`request`), Nuxt (`toWebRequest(event)`), Bun, Deno, Workers.

With a Server Action, ask for the token in the browser and send it with the form:

```tsx
// the form, a client component
"use client";
import { sendContact } from "./actions";

async function submit(formData: FormData) {
  // tylerReady(): see "The page"; script blocked or unreachable: no token, the server decides
  const token = await tylerReady().then((tyler: any) => tyler.getToken("contact")).catch((e: Error) =>
    e.name === "TylerChallengeClosed" ? null : "");
  if (token === null) return;   // the visitor closed the challenge: nothing is sent
  formData.set("tyler_token", token);
  await sendContact(formData);
}
// <form action={submit}>…</form>
```

```ts
// actions.ts
"use server";
import { tyler } from "@/lib/tyler";

export async function sendContact(formData: FormData) {
  const token = formData.get("tyler_token");
  const verdict = await tyler.verify(typeof token === "string" ? token : null, { action: "contact" });
  if (!verdict.allowed) return { error: "Your message could not be sent, please try again." };
  // … handle the form
}
```

## Any other code

```js
const verdict = await tyler.verify(token, { action: "contact", subject: email });
if (!verdict.allowed) {
  // refuse with HTTP 403 and a neutral message
}
```

`verify()` never throws: every incident gives a verdict (below).

## What the client decides for you

| Situation | Verdict |
|---|---|
| Tyler says `allow`, `challenge` or `block` | That decision |
| No token, malformed token, or a token Tyler refuses (replayed, expired, from another site) | `block`, or `allow` with `strict: false` |
| Tyler unreachable, slow (3 s), or answering with an error | `allow`: a captcha outage must not take your site down. `verdict.unavailable` is true, and the incident is logged |
| Monthly quota of the plan used up | `allow`, unchecked. `verdict.quotaExceeded` is true, and the incident is logged |

`verdict.decision` is `allow`, `challenge` or `block`; `verdict.allowed`, `verdict.needsChallenge` and
`verdict.blocked` say the same. `strict: false` is for the observation phase: nothing is refused until you turn
protection on in the console.

Never show the visitor why they were refused: the same neutral message for every refusal. `verdict.reasons`,
`verdict.score`, `verdict.wouldAction` and `verdict.error` are for your logs only.

## The refusal message

A refused visitor needs a way out. `verdict.reference` is the reference of the visit (8 characters, null without a
token): the only field you may show them. They quote it when contacting you, and you find the visit with it in the
console (Visits). The client builds the message for you:

```js
const tyler = new TylerClient(secret, { siteKey: "tk_pub_…", contactUrl: "/contact", lang: "en" });

tyler.refusal(verdict);       // {error: "refused", reference, contact, help}: the default answer of the middlewares
tyler.refusalText(verdict);   // "Your submission could not be verified. Reference: 3f9a12c0. Contact the site: /contact. What can I do? https://…"
tyler.refusalHtml(verdict);   // the same as an escaped <p class="tyler-refusal">, with links
tyler.helpUrl(verdict.reference);
```

The help page (`https://tylercaptcha.com/blocked/` in French, `/en/blocked/` otherwise) tells the visitor what to try
and sends them back to you, never to Tyler Captcha; with `siteKey`, it shows the contact page set in the console for
your site. The reference and the key are in the fragment of the address, which the browser does not send. Languages:
`en`, `fr`, `de`, `es` (option `lang`, or the second argument of each method).

## The challenge

Usually there is nothing to do: when Tyler already hesitates as the visitor sends the form, the script opens the
challenge right away, before anything is sent, and the proof travels with the token. Your server gets `allow`. If
the visitor closes the challenge, nothing is sent.

Rarely, the doubt only appears when your server verifies the token (it sent `subject` or `account`, for example).
Then offer the one-click challenge instead of refusing:

- **Requests sent with `window.tyler.fetch()`**: answer HTTP 409 with `{"challenge": true}`. The script opens the
  challenge, then sends the request again with a proof in the `X-Tyler-Challenge` header. The Express and Fastify
  integrations answer this 409 for you.
- **HTML forms**: show the form again, with its values and the `data-tyler-challenge` attribute on the `<form>`. On
  the next submission, the script opens the challenge first, then sends the form with a `challenge_token` field.
  With Express or Fastify, set `allowChallenge: true` and do it in your route when `verdict.needsChallenge`;
  otherwise the form is refused.

`verifyRequest()` and the middlewares read the proof themselves. With `verify()`, pass it as `challengeToken`.

## Logins and accounts

Tell Tyler which account each request is about, and whether a login succeeded: it then sees account farms and
credential stuffing. The site key is needed for these calls.

```js
const tyler = new TylerClient(process.env.TYLER_SECRET, { siteKey: "tk_pub_…" });

const user = await findUser(form.login);                          // your code; null if unknown
const account = await TylerClient.accountValue(user?.id, form.login);

const verdict = await tyler.verify(token, { action: "signin", account });
if (verdict.blocked) return res.status(403).end();

const ok = user !== null && await checkPassword(form.password, user.hash);
if (verdict.ref) await tyler.loginResult(verdict.ref, ok, account);   // every attempt, successful or not
```

`accountValue()` gives the internal id of an existing account, otherwise a hash of the identifier typed: the
identifier itself never leaves your server. When an account is deleted: `await tyler.forgetAccount(account)`.

## Options

```js
new TylerClient(secret, {
  siteKey: "tk_pub_…",   // for loginResult(), forgetAccount(), checkKeys(); in helpUrl()
  contactUrl: "/contact", // your contact page (https://… or a path), in the refusal message
  lang: "en",            // language of the refusal message: en, fr, de, es
  strict: true,          // false: a missing or refused token is let through (observation)
  timeout: 3000,         // milliseconds, past which the request is let through
  logger: (level, message) => { /* … */ },   // console.warn / console.error by default
  fetch,                 // another fetch: a proxy, or tests
});
```

The Express and Fastify integrations also take `sendRemoteIp: true`, which sends `req.ip`: only when it is the
visitor's real address (`trust proxy` set up behind a proxy).

`await tyler.checkKeys()` tells whether the site key and the secret are a valid pair, without recording anything:
for a settings page or a deployment check. In pre-production, use the test key `tk_test_…` with a test secret
`tk_sec_test_…`: it never blocks, and `verdict.test` is true. The two pairs do not mix.

The package is an ES module; `require("tyler-captcha")` also works from CommonJS on Node.js 22.12 or later.

## Tests

```bash
npm install
npm test                      # conformance cases, client, Express, Fastify, web Request
node test/conformance.mjs     # the conformance cases alone; also with deno run --allow-read, or bun
```

The conformance cases of `conformance/` are shared by every Tyler Captcha SDK.

## Source

This package is developed in [tylercaptcha/integrations](https://github.com/tylercaptcha/integrations) (folder
`node/`). Open issues and pull requests there.
