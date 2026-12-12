export type Decision = "allow" | "challenge" | "block";

/** Tyler's answer to /api/verify, as received. Never send it to the visitor. */
export type Answer = Record<string, unknown>;

/**
 * What to do with a submission. Only the decision is for the visitor: never send them the reasons, the score or
 * wouldAction (a bot would read what gave it away). Same neutral message for a refusal, whatever the cause.
 */
export class Verdict {
  /** allow, challenge or block. */
  readonly decision: Decision;
  /** For your logs: why there is no verdict of Tyler (missing_token, token_already_used, unreachable…). */
  readonly error: string | null;
  /** Tyler could not be reached, or did not answer with a verdict: the request was let through. */
  readonly unavailable: boolean;
  /** Tyler's answer as received (empty without one). Never for the visitor. */
  readonly raw: Readonly<Answer>;

  private constructor(decision: Decision, error: string | null, raw: Answer, unavailable = false) {
    this.decision = decision;
    this.error = error;
    this.raw = raw;
    this.unavailable = unavailable;
  }

  /** @internal a successful answer of /api/verify */
  static fromAnswer(answer: Answer): Verdict {
    // An action this version does not know: let through, like an outage, rather than refuse everyone
    const action = answer.action === "challenge" || answer.action === "block" ? answer.action : "allow";
    return new Verdict(action, null, answer);
  }

  /** @internal */
  static invalidToken(error: string, strict: boolean): Verdict {
    return new Verdict(strict ? "block" : "allow", error, {});
  }

  /** @internal */
  static unavailable(error: string): Verdict {
    return new Verdict("allow", error, {}, true);
  }

  /** Process the request. */
  get allowed(): boolean {
    return this.decision === "allow";
  }

  /** Tyler hesitates: offer the challenge, or refuse. A proof of the challenge, sent back, turns it into allow. */
  get needsChallenge(): boolean {
    return this.decision === "challenge";
  }

  /** Refuse (HTTP 403), with a neutral message. */
  get blocked(): boolean {
    return this.decision === "block";
  }

  /** The plan's quota is used up for the month: the submission was let through without being checked. */
  get quotaExceeded(): boolean {
    return this.raw.status === "quota_exceeded";
  }

  /** observe or enforce, the setting of this form in the console; null without a verdict. */
  get mode(): string | null {
    return typeof this.raw.mode === "string" ? this.raw.mode : null;
  }

  /** Can Tyler refuse this form? false in observation, with the test key and with score_only; null without a verdict. */
  get enforced(): boolean | null {
    if (this.mode === null) return null;
    return this.mode === "enforce" && !this.test && this.raw.decision !== "score_only";
  }

  /** The test key verified this token: it never blocks. */
  get test(): boolean {
    return Boolean(this.raw.test);
  }

  /**
   * Reference of the visit (8 characters): the only field you may show a refused visitor, who gives it to you when
   * contacting you; you find the visit in the console with it. Null without a verdict of Tyler.
   */
  get reference(): string | null {
    const value = this.raw.reference;
    return typeof value === "string" && /^[0-9a-f]{8}$/.test(value) ? value : null;
  }

  /** Signed reference of this verification, for loginResult() within 10 minutes. */
  get ref(): string | null {
    return typeof this.raw.ref === "string" ? this.raw.ref : null;
  }

  /** The decision Tyler would take with protection on: for your logs during observation, never for the visitor. */
  get wouldAction(): string | null {
    return typeof this.raw.would_action === "string" ? this.raw.would_action : null;
  }

  /** Risk score, 0 (human) to 100 (automated): trusted accounts only, null otherwise. Never for the visitor. */
  get score(): number | null {
    return Number.isInteger(this.raw.score) ? (this.raw.score as number) : null;
  }

  /** Families of the signals that weighed, for your logs only. */
  get reasons(): string[] {
    return Array.isArray(this.raw.reasons) ? this.raw.reasons.filter((r): r is string => typeof r === "string") : [];
  }

  /** true when a challenge proof was sent and is valid, null when none was sent. */
  get challengePassed(): boolean | null {
    return "challenge_passed" in this.raw ? Boolean(this.raw.challenge_passed) : null;
  }
}
