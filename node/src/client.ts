import { API_URL, VERSION } from "./constants.js";
import {
  expressMiddleware, fastifyPreHandler, verifyRequest,
  type ExpressReject, type FastifyReject, type MiddlewareOptions, type RequestOptions,
} from "./frameworks.js";
import { Verdict, type Answer } from "./verdict.js";
import { HELP_URL, HELP_URL_EN, MESSAGES, REFERENCE_RE, SITE_KEY_RE, esc, lang, type Lang, type Refusal } from "./messages.js";

// A token is base64url.base64url, ASCII: anything else the visitor sent counts as missing, and never reaches Tyler
const TOKEN_RE = /^[A-Za-z0-9_=-]+\.[A-Za-z0-9_=-]+$/;

export type Logger = (level: "warning" | "error", message: string) => void;

export interface ClientOptions {
  /** The public key (tk_pub_… or tk_test_…): needed by loginResult(), forgetAccount() and checkKeys(). */
  siteKey?: string;
  /** Milliseconds for each call to Tyler, 3000 by default: past it, the request is let through. */
  timeout?: number;
  /** true (default): a missing or refused token is refused. false: let through, for the observation phase. */
  strict?: boolean;
  /** Receives incidents (Tyler unreachable, quota used up…); console.warn and console.error by default. */
  logger?: Logger;
  /** Another fetch (proxy, tests). The global fetch by default. */
  fetch?: typeof fetch;
  /** Another address of the API (tests). */
  apiUrl?: string;
  /** Your contact page (https://… or a path such as /contact), in the refusal message. */
  contactUrl?: string;
  /** Language of the refusal message by default: en (default), fr, de or es. */
  lang?: string;
}

export interface VerifyOptions {
  /** The form's data-tyler-action: its settings in the console apply. */
  action: string;
  /** Resource targeted by the request (e-mail, domain, identifier): hammering and enumeration. Never stored in clear. */
  subject?: string | null;
  /** The account concerned: TylerClient.accountValue(). */
  account?: string | null;
  /** The visitor's IP, only if reliable on your side. */
  remoteIp?: string | null;
  /** Proof of a passed challenge (challenge_token field or X-Tyler-Challenge header). */
  challengeToken?: string | null;
  /** "success" or "failure", for a login whose password was checked before this call. */
  loginResult?: "success" | "failure" | null;
}

function cleanToken(value: unknown, max: number): string | null {
  if (typeof value !== "string" || value === "" || value.length > max || !TOKEN_RE.test(value)) return null;
  return value;
}

const defaultLogger: Logger = (level, message) => (level === "error" ? console.error : console.warn)(message);

/**
 * Server-side client of Tyler Captcha.
 *
 * The rules of the integration guide, shared by every SDK (conformance/cases.json):
 * - Tyler unreachable, or an answer that is not a verdict: allowed (a captcha outage must not take a site down);
 * - no token, a malformed one, or one Tyler refuses: refused, or allowed with strict: false (observation phase);
 * - quota of the plan used up: allowed, unchecked (verdict.quotaExceeded).
 */
export class TylerClient {
  readonly #secret: string;
  readonly #siteKey: string | null;
  readonly #apiUrl: string;
  readonly #timeout: number;
  readonly #strict: boolean;
  readonly #log: Logger;
  readonly #fetch: typeof fetch;
  readonly #contactUrl: string | null;
  readonly #lang: Lang;

  /** @param secret the site's secret (tk_sec_… or tk_sec_test_…). Server-side only. */
  constructor(secret: string, options: ClientOptions = {}) {
    if (typeof secret !== "string" || secret === "") throw new Error("Tyler Captcha: the secret is empty");
    this.#secret = secret;
    this.#siteKey = options.siteKey || null;
    this.#apiUrl = (options.apiUrl ?? API_URL).replace(/\/+$/, "");
    this.#timeout = options.timeout ?? 3000;
    this.#strict = options.strict ?? true;
    this.#log = options.logger ?? defaultLogger;
    this.#fetch = options.fetch ?? globalThis.fetch.bind(globalThis);
    const contact = options.contactUrl ?? "";
    if (contact !== "" && !/^(https?:\/\/|\/(?!\/))/.test(contact)) {
      throw new Error("Tyler Captcha: contactUrl must start with https://, http:// or /");
    }
    this.#contactUrl = contact || null;
    this.#lang = lang(options.lang ?? "en");
  }

  /**
   * Tyler Captcha's help page for a refused visitor: what to try, then how to contact you. The reference and the
   * site key (siteKey, for the page to show your contact page, set in the console) go in the fragment (#…), never
   * sent to a server.
   */
  helpUrl(reference?: string | null, language?: string | null): string {
    const base = lang(language ?? this.#lang) === "fr" ? HELP_URL : HELP_URL_EN;
    const parts: string[] = [];
    if (reference && REFERENCE_RE.test(reference)) parts.push(`ref=${reference}`);
    if (this.#siteKey && SITE_KEY_RE.test(this.#siteKey)) parts.push(`k=${this.#siteKey}`);
    return base + (parts.length ? "#" + parts.join("&") : "");
  }

  /** The JSON body of a refusal: {error: "refused", reference, contact, help}. The same for every cause. */
  refusal(verdict: Verdict, language?: string | null): Refusal {
    const out: Omit<Refusal, "help"> & { help?: string } = { error: "refused" };
    if (verdict.reference) out.reference = verdict.reference;
    if (this.#contactUrl) out.contact = this.#contactUrl;
    out.help = this.helpUrl(verdict.reference, language);   // last: the same order of keys in every SDK
    return out as Refusal;
  }

  /** The refusal message in plain text: neutral, with the reference, your contact page and the help page. */
  refusalText(verdict: Verdict, language?: string | null): string {
    const [msg, ref, contact, , help] = MESSAGES[lang(language ?? this.#lang)];
    const out = [msg];
    if (verdict.reference) out.push(ref.replace("{ref}", verdict.reference));
    if (this.#contactUrl) out.push(contact.replace("{url}", () => this.#contactUrl as string));
    out.push(`${help} ${this.helpUrl(verdict.reference, language)}`);
    return out.join(" ");
  }

  /** The refusal message as an HTML paragraph (class tyler-refusal), escaped, ready to show in a form. */
  refusalHtml(verdict: Verdict, language?: string | null): string {
    const [msg, ref, , contact, help] = MESSAGES[lang(language ?? this.#lang)];
    const out = [esc(msg)];
    if (verdict.reference) out.push(esc(ref).replace("{ref}", `<code>${verdict.reference}</code>`));
    if (this.#contactUrl) out.push(`<a href="${esc(this.#contactUrl)}">${esc(contact)}</a>.`);
    out.push(`<a href="${esc(this.helpUrl(verdict.reference, language))}" target="_blank" rel="noopener noreferrer">${esc(help)}</a>`);
    return `<p class="tyler-refusal">${out.join(" ")}</p>`;
  }

  /** Asks Tyler whether the visitor who sent this request looks human. Never throws. */
  async verify(token: string | null | undefined, options: VerifyOptions): Promise<Verdict> {
    const action = options.action;
    const clean = cleanToken(token, 4096);
    if (clean === null) return this.#refused("missing_token", action);

    const body: Record<string, string> = { secret: this.#secret, token: clean };
    if (action) body.expected_action = action;
    const context: [string, unknown][] = [
      ["subject", options.subject], ["account", options.account],
      ["remote_ip", options.remoteIp], ["login_result", options.loginResult],
    ];
    for (const [name, value] of context) {
      if (value !== null && value !== undefined && String(value) !== "") body[name] = String(value);
    }
    const proof = cleanToken(options.challengeToken, 1024);
    if (proof !== null) body.challenge_token = proof;

    const [answer, status] = await this.#call("/api/verify", body);
    if (status === 403) { // only for a secret no site has: a mistake of the site, not the visitor's doing
      this.#log("error", `Tyler Captcha: secret refused (HTTP 403), "${action}" let through: check the secret`);
      return Verdict.unavailable("invalid_secret");
    }
    if (answer === null || !("success" in answer)) {
      this.#log("error", `Tyler Captcha: no answer (HTTP ${status}), "${action}" let through`);
      return Verdict.unavailable(status === 0 ? "unreachable" : `http_${status}`);
    }
    if (answer.success !== true) {
      const error = typeof answer.error === "string" ? answer.error : "invalid_token";
      if (error === "wrong_secret_kind") { // a bot with the test key's token, or keys of the two pairs mixed up
        this.#log("warning", `Tyler Captcha: token of the other key kind for "${action}": `
          + "the test key goes with a tk_sec_test_ secret, the public key with a tk_sec_ one");
      }
      return this.#refused(error, action);
    }
    const verdict = Verdict.fromAnswer(answer);
    if (verdict.quotaExceeded) {
      this.#log("error", "Tyler Captcha: monthly quota reached, forms are let through unchecked until the end of the month");
    }
    return verdict;
  }

  /**
   * Verifies a web-standard Request (Next.js route handlers, Hono, SvelteKit, Remix, Bun, Deno, Workers): reads the
   * token from the tyler_token field (form or JSON) or the X-Tyler-Token header, and the challenge proof. The body
   * is read from a copy and stays readable.
   */
  verifyRequest(request: Request, options: RequestOptions): Promise<Verdict> {
    return verifyRequest(this, request, options);
  }

  /**
   * Express middleware (4 and 5): refuses with HTTP 403 unless the visitor is allowed; the verdict is in
   * res.locals.tyler. Needs express.urlencoded() or express.json() before it for the field (the header works alone).
   */
  express(options: MiddlewareOptions<ExpressReject>) {
    return expressMiddleware(this, options);
  }

  /** Fastify preHandler: refuses with HTTP 403 unless the visitor is allowed; the verdict is in request.tyler. */
  fastify(options: MiddlewareOptions<FastifyReject>) {
    return fastifyPreHandler(this, options);
  }

  /**
   * Outcome of a login whose password was checked after verify(): give the verdict's ref and the same account.
   * Information for the next verifications only: never make the visitor wait on it.
   */
  async loginResult(ref: string, success: boolean, account?: string | null): Promise<boolean> {
    const body: Record<string, string> = {
      sk: this.#needSiteKey(), secret: this.#secret, ref, result: success ? "success" : "failure",
    };
    if (account) body.account = account;
    const [answer] = await this.#call("/api/login/result", body);
    return answer?.success === true;
  }

  /** Right to erasure: Tyler forgets an account (the same value as sent to verify()). */
  async forgetAccount(account: string): Promise<boolean> {
    const [answer] = await this.#call("/api/account/forget",
      { sk: this.#needSiteKey(), secret: this.#secret, account });
    return answer?.success === true;
  }

  /**
   * Are the site key and the secret a valid pair? true or false once Tyler answered, null if unreachable.
   * Nothing is recorded: for a settings page, or a check at deployment.
   */
  async checkKeys(): Promise<boolean | null> {
    const [, status] = await this.#call("/api/login/result",
      { sk: this.#needSiteKey(), secret: this.#secret, ref: "check", result: "success" });
    return status === 200 ? true : status === 403 ? false : null;
  }

  /**
   * The value to send as "account": the internal id of an existing account, otherwise "h:" and the SHA-256 of the
   * identifier typed (trimmed, lower case), so that the identifier itself never leaves your server.
   */
  static async accountValue(internalId: string | number | null | undefined, typedLogin = ""): Promise<string> {
    if (internalId !== null && internalId !== undefined && String(internalId) !== "") return String(internalId);
    const bytes = new TextEncoder().encode(typedLogin.trim().toLowerCase());
    const digest = new Uint8Array(await globalThis.crypto.subtle.digest("SHA-256", bytes));
    return "h:" + Array.from(digest, (b) => b.toString(16).padStart(2, "0")).join("");
  }

  #refused(error: string, action: string): Verdict {
    if (!this.#strict) {
      this.#log("warning", `Tyler Captcha: "${action}" without a valid token (${error}), let through (strict off)`);
    }
    return Verdict.invalidToken(error, this.#strict);
  }

  async #call(path: string, body: Record<string, string>): Promise<[Answer | null, number]> {
    let response: Response;
    let text: string;
    try {
      response = await this.#fetch(this.#apiUrl + path, {
        method: "POST",
        headers: { "Content-Type": "application/json", "User-Agent": `tyler-captcha-node/${VERSION}` },
        body: JSON.stringify(body),
        signal: AbortSignal.timeout(this.#timeout),
        redirect: "error",
      });
      text = await response.text();
    } catch (e) {
      this.#log("warning", `Tyler Captcha unreachable: ${e instanceof Error ? e.message : String(e)}`);
      return [null, 0];
    }
    let answer: unknown;
    try {
      answer = JSON.parse(text);
    } catch {
      return [null, response.status];
    }
    const ok = response.status === 200 && typeof answer === "object" && answer !== null && !Array.isArray(answer);
    return [ok ? (answer as Answer) : null, response.status];
  }

  #needSiteKey(): string {
    if (this.#siteKey === null) throw new Error("Tyler Captcha: this call needs the site key (option siteKey)");
    return this.#siteKey;
  }
}
