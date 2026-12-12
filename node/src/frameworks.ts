import type { TylerClient, VerifyOptions } from "./client.js";
import { CHALLENGE_FIELD, CHALLENGE_HEADER, TOKEN_FIELD, TOKEN_HEADER } from "./constants.js";
import type { Verdict } from "./verdict.js";

type Fields = Record<string, unknown>;

export interface RequestOptions extends Omit<VerifyOptions, "subject" | "challengeToken"> {
  /** The field of the request whose value is sent as subject (e-mail, domain…). */
  subjectField?: string;
  /** Or the subject itself. */
  subject?: string | null;
}

export interface MiddlewareOptions<Reject> {
  /** The form's data-tyler-action. */
  action: string;
  /** The field of the request whose value is sent as subject (e-mail, domain…). */
  subjectField?: string;
  /** Send the visitor's address (req.ip): only if it is reliable (trust proxy set up). */
  sendRemoteIp?: boolean;
  /** Pass challenge verdicts on to your route instead of answering for you (see the README). */
  allowChallenge?: boolean;
  /** Answer a refusal yourself; by default, HTTP 403 with tyler.refusal(verdict): {"error": "refused", "reference",
   *  "contact", "help"}. */
  onReject?: Reject;
}

const isObject = (v: unknown): v is Fields => typeof v === "object" && v !== null && !Array.isArray(v);
const str = (v: unknown): string | null => (typeof v === "string" && v !== "" ? v : null);
const first = (v: unknown): string | null => str(Array.isArray(v) ? v[0] : v);

interface Read {
  token: string | null;
  fromHeader: boolean;
  challenge: string | null;
  subject: string | null;
}

function read(fields: unknown, header: (name: string) => string | null, subjectField?: string): Read {
  const body = isObject(fields) ? fields : {};
  const field = str(body[TOKEN_FIELD]);
  const fromHeader = header(TOKEN_HEADER);
  return {
    token: field ?? fromHeader,
    fromHeader: field === null && fromHeader !== null,
    challenge: str(body[CHALLENGE_FIELD]) ?? header(CHALLENGE_HEADER),
    subject: subjectField ? first(body[subjectField]) : null,
  };
}

/** The fields of a web-standard Request (JSON or form), read from a copy: the body stays readable. */
async function webFields(request: Request): Promise<Fields> {
  const type = request.headers.get("content-type") ?? "";
  try {
    if (type.includes("application/json")) {
      const data: unknown = await request.clone().json();
      return isObject(data) ? data : {};
    }
    if (type.includes("application/x-www-form-urlencoded") || type.includes("multipart/form-data")) {
      const out: Fields = {};
      for (const [name, value] of await request.clone().formData()) {
        if (typeof value === "string" && !(name in out)) out[name] = value;
      }
      return out;
    }
  } catch {
    // unreadable or already used body: only the headers count
  }
  return {};
}

export async function verifyRequest(tyler: TylerClient, request: Request, options: RequestOptions): Promise<Verdict> {
  const { subjectField, ...rest } = options;
  const r = read(await webFields(request), (name) => str(request.headers.get(name)), subjectField);
  return tyler.verify(r.token, { ...rest, subject: options.subject ?? r.subject, challengeToken: r.challenge });
}

// Express (4 and 5) and Fastify, described by the little this module uses of them

export interface ExpressRequest {
  body?: unknown;
  headers: Record<string, string | string[] | undefined>;
  ip?: string;
}
export interface ExpressResponse {
  locals: Record<string, unknown>;
  status(code: number): { json(body: unknown): unknown };
}
export type ExpressNext = (error?: unknown) => void;
export type ExpressReject = (verdict: Verdict, req: ExpressRequest, res: ExpressResponse, next: ExpressNext) => unknown;

export interface FastifyRequest {
  body?: unknown;
  headers: Record<string, string | string[] | undefined>;
  ip?: string;
}
export interface FastifyReply {
  code(status: number): { send(body: unknown): unknown };
}
export type FastifyReject = (verdict: Verdict, request: FastifyRequest, reply: FastifyReply) => unknown;

type Outcome = "next" | "challenge" | "reject";

async function decide(tyler: TylerClient, req: ExpressRequest | FastifyRequest,
                      options: MiddlewareOptions<unknown>): Promise<[Verdict, Outcome]> {
  const r = read(req.body, (name) => first(req.headers[name]), options.subjectField);
  const verdict = await tyler.verify(r.token, {
    action: options.action, subject: r.subject, challengeToken: r.challenge,
    remoteIp: options.sendRemoteIp ? req.ip : null,
  });
  if (verdict.allowed) return [verdict, "next"];
  if (verdict.needsChallenge) {
    if (options.allowChallenge) return [verdict, "next"];
    // Sent by window.tyler.fetch(): it opens the challenge on this answer, then sends the request again
    if (r.fromHeader) return [verdict, "challenge"];
  }
  return [verdict, "reject"];
}

export function expressMiddleware(tyler: TylerClient, options: MiddlewareOptions<ExpressReject>) {
  return async (req: ExpressRequest, res: ExpressResponse, next: ExpressNext): Promise<void> => {
    try {
      const [verdict, outcome] = await decide(tyler, req, options);
      res.locals.tyler = verdict;
      if (outcome === "next") next();
      else if (outcome === "challenge") res.status(409).json({ challenge: true });
      else if (options.onReject) await options.onReject(verdict, req, res, next);
      else res.status(403).json(tyler.refusal(verdict));
    } catch (e) {
      next(e);
    }
  };
}

export function fastifyPreHandler(tyler: TylerClient, options: MiddlewareOptions<FastifyReject>) {
  return async (request: FastifyRequest, reply: FastifyReply): Promise<unknown> => {
    const [verdict, outcome] = await decide(tyler, request, options);
    (request as FastifyRequest & { tyler?: Verdict }).tyler = verdict;
    if (outcome === "next") return undefined;
    if (outcome === "challenge") return reply.code(409).send({ challenge: true });
    if (options.onReject) return options.onReject(verdict, request, reply);
    return reply.code(403).send(tyler.refusal(verdict));
  };
}
