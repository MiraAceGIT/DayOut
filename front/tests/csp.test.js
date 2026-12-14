import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { describe, it } from "node:test";

const read = (file) => readFileSync(new URL(`../${file}`, import.meta.url), "utf8");

const metaPolicy = read("index.html").match(/http-equiv="Content-Security-Policy"\s+content="([^"]+)"/)?.[1] ?? "";
const serverPolicy = read("README.md").match(/`(default-src [^`]*frame-ancestors 'none')`/)?.[1] ?? "";

function directives(policy) {
  return new Map(policy.split(";").map((d) => d.trim()).filter(Boolean).map((d) => {
    const [name, ...sources] = d.split(/\s+/);
    return [name, sources];
  }));
}

describe("CSP", () => {
  it("les scripts et les styles ne viennent que du site lui-meme", () => {
    const meta = directives(metaPolicy);
    assert.deepEqual(meta.get("script-src"), ["'self'"]);
    assert.deepEqual(meta.get("style-src"), ["'self'"]);
    assert.deepEqual(meta.get("object-src"), ["'none'"]);
  });

  it("l'en-tete du serveur (README) reprend la balise meta, plus frame-ancestors", () => {
    assert.notEqual(serverPolicy, "", "politique du serveur introuvable dans le README");
    const server = directives(serverPolicy.replaceAll("<API_URL>", "http://localhost:8000"));
    assert.deepEqual(server.get("frame-ancestors"), ["'none'"]);
    server.delete("frame-ancestors");
    assert.deepEqual(server, directives(metaPolicy));
  });
});
