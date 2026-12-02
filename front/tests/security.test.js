// Garde-fous de securite du front : h() / isSafeUrl (XSS, URL dangereuses), images https, tables de codes,
// et client API (delai, annulation, 401, CSRF, reponses vides ou invalides).
import assert from "node:assert/strict";
import { afterEach, beforeEach, describe, it } from "node:test";

// DOM minimal : h() n'a besoin que de createElement, setAttribute, append, dataset et addEventListener.
class FakeNode {}
class FakeElement extends FakeNode {
  constructor(tag) {
    super();
    this.tagName = tag.toUpperCase();
    this.attributes = {};
    this.children = [];
    this.dataset = {};
    this.className = "";
    this.listeners = {};
  }
  setAttribute(name, value) { this.attributes[name] = value; }
  append(...nodes) { this.children.push(...nodes); }
  addEventListener(type, fn) { this.listeners[type] = fn; }
}
globalThis.Node = /** @type {any} */ (FakeNode);
globalThis.document = /** @type {any} */ ({
  baseURI: "https://dayout.example/",
  createElement: (tag) => new FakeElement(tag),
});
globalThis.window = /** @type {any} */ ({});
globalThis.location = /** @type {any} */ (new URL("https://dayout.example/"));

const { h, isSafeUrl } = await import("../src/shared/dom.js");
const { isSecureImageUrl } = await import("../src/view/components/cover/cover.js");
const { ownValue } = await import("../src/shared/lookup.js");
const { api, setCsrfTokenProvider, setUnauthorizedHandler } = await import("../src/core/api.js");

describe("isSafeUrl / h()", () => {
  it("refuse javascript:, data: et leurs variantes, accepte http(s) et les chemins relatifs", () => {
    for (const url of ["javascript:alert(1)", "JAVASCRIPT:alert(1)", "java\tscript:alert(1)", " javascript:alert(1)",
      "data:text/html,<script>alert(1)</script>", "vbscript:msgbox(1)"]) {
      assert.equal(isSafeUrl(url), false, url);
    }
    for (const url of ["https://dayout.example/event?id=1", "http://localhost:8000/x", "/register", "event?id=2"]) {
      assert.equal(isSafeUrl(url), true, url);
    }
  });

  it("n'ecrit jamais de HTML brut, de handler en chaine ni d'URL dangereuse", () => {
    const warn = console.warn;
    console.warn = () => {};
    try {
      const el = /** @type {any} */ (h("a", {
        innerHTML: "<img src=x onerror=alert(1)>",
        onclick: "alert(1)",
        href: "javascript:alert(1)",
        title: "<b>ok</b>",
      }, "<script>alert(1)</script>"));
      assert.equal(el.innerHTML, undefined);
      assert.equal(el.listeners.click, undefined);
      assert.equal(el.attributes.href, undefined);
      assert.equal(el.attributes.title, "<b>ok</b>"); // attribut texte, jamais interprete
      assert.deepEqual(el.children, ["<script>alert(1)</script>"]); // noeud texte
    } finally {
      console.warn = warn;
    }
  });
});

describe("isSecureImageUrl", () => {
  it("n'accepte que les images en https", () => {
    assert.equal(isSecureImageUrl("https://cdn.example/a.jpg"), true);
    for (const url of ["http://cdn.example/a.jpg", "javascript:alert(1)", "data:image/png;base64,AAAA", "", null, undefined]) {
      assert.equal(isSecureImageUrl(url), false, String(url));
    }
  });
});

describe("ownValue", () => {
  it("ignore les cles heritees du prototype", () => {
    const table = Object.freeze({ EXPIRED: "expired" });
    assert.equal(ownValue(table, "EXPIRED"), "expired");
    for (const key of ["constructor", "toString", "__proto__", "hasOwnProperty", 42, null]) {
      assert.equal(ownValue(table, key), undefined, String(key));
    }
  });
});

describe("client API", () => {
  const realFetch = globalThis.fetch;
  /** @type {{ url: string, init: any }[]} */
  let calls;

  /** @param {(url: string, init: any) => Promise<any>} impl */
  function mockFetch(impl) {
    calls = [];
    globalThis.fetch = /** @type {any} */ (async (url, init) => {
      calls.push({ url: String(url), init });
      return impl(String(url), init);
    });
  }

  function response(status, body, { contentType = "application/json", requestId = "req-1" } = {}) {
    /** @type {Map<string, string>} */
    const headers = new Map([["content-type", contentType]]);
    if (requestId) headers.set("x-request-id", requestId);
    return {
      status,
      ok: status >= 200 && status < 300,
      headers: { get: (name) => headers.get(name.toLowerCase()) ?? null },
      text: async () => (typeof body === "string" ? body : JSON.stringify(body)),
    };
  }

  beforeEach(() => {
    setCsrfTokenProvider(null);
    setUnauthorizedHandler(null);
  });
  afterEach(() => {
    globalThis.fetch = realFetch;
  });

  it("transforme un delai depasse en erreur de type timeout", async () => {
    mockFetch((_url, init) => new Promise((_resolve, reject) => {
      init.signal.addEventListener("abort", () => reject(init.signal.reason));
    }));
    // AbortSignal.timeout ne retient pas la boucle d'evenements de Node : un minuteur la garde active.
    const keepAlive = setTimeout(() => {}, 1000);
    try {
      await assert.rejects(api.get("/slow", { timeout: 10 }), { name: "ApiError", type: "timeout" });
    } finally {
      clearTimeout(keepAlive);
    }
  });

  it("distingue une annulation volontaire et un serveur injoignable", async () => {
    const controller = new AbortController();
    mockFetch((_url, init) => new Promise((_resolve, reject) => {
      init.signal.addEventListener("abort", () => reject(new DOMException("Aborted", "AbortError")));
    }));
    const pending = api.get("/x", { signal: controller.signal });
    controller.abort();
    await assert.rejects(pending, { type: "abort" });

    mockFetch(async () => { throw new TypeError("Failed to fetch"); });
    await assert.rejects(api.get("/x"), { type: "network" });
  });

  it("appelle le gestionnaire 401 une seule fois et relaie l'erreur", async () => {
    let handled = 0;
    setUnauthorizedHandler(() => { handled += 1; });
    mockFetch(async () => response(401, { type: "about:blank", title: "Unauthorized", status: 401, code: "UNAUTHENTICATED",
      detail: "Login required" }, { contentType: "application/problem+json" }));
    await assert.rejects(api.get("/me"), { status: 401, code: "UNAUTHENTICATED", requestId: "req-1" });
    assert.equal(handled, 1);
  });

  it("n'envoie le jeton CSRF que sur les methodes qui modifient", async () => {
    setCsrfTokenProvider(() => "csrf-123");
    mockFetch(async () => response(200, { data: {} }));
    await api.get("/x");
    await api.post("/x", { a: 1 });
    assert.equal(calls[0].init.headers["X-CSRF-Token"], undefined);
    assert.equal(calls[1].init.headers["X-CSRF-Token"], "csrf-123");
    assert.equal(calls[1].init.credentials, "include");
  });

  it("prefixe /v1 et lit un Problem Details : detail, code, errors[] par champ, extensions", async () => {
    mockFetch(async () => response(422, {
      type: "about:blank", title: "Unprocessable Content", status: 422, detail: "Validation failed", instance: "/v1/users",
      code: "VALIDATION_ERROR", requestId: "req-9", errors: [{ field: "email", message: "Invalid" }, { field: "__proto__", message: "x" }],
    }, { contentType: "application/problem+json", requestId: null }));
    const error = await api.post("/users", {}).catch((e) => e);
    assert.equal(new URL(calls[0].url).pathname, "/v1/users");
    assert.equal(error.message, "Validation failed");
    assert.equal(error.code, "VALIDATION_ERROR");
    assert.equal(error.requestId, "req-9", "requestId du corps si l'en-tete manque");
    assert.equal(error.isValidation, true);
    assert.equal(error.details.email, "Invalid");
    assert.equal(Object.getPrototypeOf(error.details), null, "pas de pollution de prototype");

    mockFetch(async () => response(429, { type: "about:blank", title: "Too Many Requests", status: 429, code: "RATE_LIMITED",
      detail: "Too many requests", retryAfter: 900 }, { contentType: "application/problem+json" }));
    const limited = await api.get("/events").catch((e) => e);
    assert.equal(limited.details.retryAfter, 900);
    assert.equal(limited.details.title, undefined, "les membres reserves ne sont pas des extensions");
  });

  it("renvoie null sur 204 et refuse un JSON invalide", async () => {
    mockFetch(async () => response(204, ""));
    assert.equal(await api.del("/x"), null);
    mockFetch(async () => response(200, "{pas du json"));
    await assert.rejects(api.get("/x"), { type: "parse" });
  });
});
