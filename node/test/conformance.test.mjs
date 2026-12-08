import assert from "node:assert/strict";
import { test } from "node:test";
import { cases, run } from "./conformance.mjs";

for (const c of cases) {
  test(c.name, async () => assert.deepEqual(await run(c), []));
}
