import assert from "node:assert/strict";
import { describe, it } from "node:test";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { errorReportingOptions, startErrorReporting } = await import("../src/core/errorReporting.js");

const DSN = "https://abc123@o4501.ingest.de.sentry.io/4502";

/** Document minimal : garde les scripts ajoutes a <head>. */
function fakeDocument() {
  /** @type {any[]} */
  const appended = [];
  return {
    appended,
    querySelector: () => null,
    createElement: () => ({}),
    head: { append: (/** @type {any} */ node) => appended.push(node) },
  };
}

describe("remontee des erreurs (Sentry)", () => {
  it("desactivee sans DSN", () => {
    assert.equal(errorReportingOptions(undefined), null);
    assert.equal(errorReportingOptions({ sentryDsn: "  " }), null);
  });

  it("refuse un DSN hors des hotes d'ingestion Sentry ouverts par la CSP", () => {
    assert.equal(errorReportingOptions({ sentryDsn: "pas une url" }), null);
    assert.equal(errorReportingOptions({ sentryDsn: "http://abc@o1.ingest.sentry.io/2" }), null);
    assert.equal(errorReportingOptions({ sentryDsn: "https://abc@evil.example/2" }), null);
    assert.equal(errorReportingOptions({ sentryDsn: "https://abc@o1.ingest.sentry.io.evil.example/2" }), null);
  });

  it("accepte les regions de Sentry, environnement dev par defaut", () => {
    assert.deepEqual(errorReportingOptions({ sentryDsn: DSN }), { dsn: DSN, environment: "dev" });
    const us = "https://k@o1.ingest.us.sentry.io/2";
    assert.deepEqual(errorReportingOptions({ sentryDsn: us, environment: "prod" }), { dsn: us, environment: "prod" });
  });

  it("ne charge rien sans DSN", () => {
    const doc = fakeDocument();
    globalThis.document = /** @type {any} */ (doc);
    startErrorReporting({});
    assert.equal(doc.appended.length, 0);
    delete globalThis.document;
  });

  it("charge le SDK servi par le site, avec son empreinte, puis l'initialise sans donnees personnelles", () => {
    const doc = fakeDocument();
    globalThis.document = /** @type {any} */ (doc);
    /** @type {any[]} */
    const inits = [];
    window.Sentry = { init: (options) => inits.push(options) };

    startErrorReporting({ sentryDsn: DSN, environment: "prod" });
    const [script] = doc.appended;
    assert.match(script.src, /\/assets\/vendor\/sentry\/bundle\.min\.js$/);
    assert.match(script.integrity, /^sha256-/);
    script.onload();
    assert.deepEqual(inits, [{ dsn: DSN, environment: "prod", sendDefaultPii: false }]);

    delete window.Sentry;
    delete globalThis.document;
  });
});
