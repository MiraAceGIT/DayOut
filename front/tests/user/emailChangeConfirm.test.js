import assert from "node:assert/strict";
import { describe, it } from "node:test";

// Faux DOM minimal : la vue ne lit que ces proprietes.
class FakeElement {
  constructor() {
    this.textContent = "";
    this.hidden = true;
    this.href = "";
    this.focused = false;
    /** @type {Record<string, () => void>} */
    this.listeners = {};
  }
  addEventListener(/** @type {string} */ type, /** @type {() => void} */ fn) { this.listeners[type] = fn; }
  focus() { this.focused = true; }
}
const g = /** @type {any} */ (globalThis);
g.window = {};
g.document = { title: "" };
const { ApiError } = await import("../../src/core/api.js");
const { EmailChangeConfirmController } = await import("../../src/controller/profile/EmailChangeConfirmController.js");
const { EmailChangeConfirmView } = await import("../../src/view/profile/EmailChangeConfirmView.js");
const { EMAIL_CHANGE_LOADING, emailChangeOutcome } = await import("../../src/view/profile/emailChangeMessages.js");
const { mountConfirmEmailChange } = await import("../../src/pages/user/confirmEmailChange.js");
delete g.window;

const IDS = ["email-change-title", "email-change-status", "email-change-error", "email-change-text", "email-change-retry",
  "email-change-profile"];

function setup() {
  /** @type {Record<string, FakeElement>} */
  const els = Object.fromEntries(IDS.map((id) => [id, new FakeElement()]));
  const root = /** @type {any} */ ({ querySelector: (/** @type {string} */ sel) => els[sel.slice(1)] ?? null });
  return { els, view: new EmailChangeConfirmView(root) };
}

/** Vue espionne pour le controleur. */
function spyView() {
  return {
    isReady: true, outcome: "", error: "", rateLimited: /** @type {number|null|undefined} */ (undefined),
    /** @type {(() => void) | null} */ retry: null,
    bind(/** @type {{ onRetry: () => void }} */ h) { this.retry = h.onRetry; },
    showLoading() {}, endLoading() {},
    showError(/** @type {string} */ m) { this.error = m; },
    showRateLimited(/** @type {number|null} */ s) { this.rateLimited = s; },
    showOutcome(/** @type {string} */ o) { this.outcome = o; },
  };
}

describe("confirmation du changement d'e-mail : controleur", () => {
  it("confirme avec le jeton du lien", async () => {
    const view = spyView();
    /** @type {string[]} */
    const asked = [];
    await new EmailChangeConfirmController({ view, confirm: async (token) => { asked.push(token); } }).start({ token: "abc" });
    assert.deepEqual([asked, view.outcome], [["abc"], "confirmed"]);
  });

  it("sans jeton, le lien est invalide et rien n'est envoye", async () => {
    const view = spyView();
    let calls = 0;
    await new EmailChangeConfirmController({ view, confirm: async () => { calls += 1; } }).start({ token: "" });
    assert.deepEqual([view.outcome, calls], ["invalid", 0]);
  });

  it("traduit chaque refus de l'API en issue, et propose de reessayer sinon", async () => {
    for (const [code, outcome] of [["EMAIL_CHANGE_TOKEN_INVALID", "invalid"], ["EMAIL_CHANGE_TOKEN_EXPIRED", "expired"],
      ["EMAIL_TAKEN", "taken"], ["CONFLICT", "taken"]]) {
      const view = spyView();
      const confirm = async () => { throw new ApiError("refus", { status: 409, code }); };
      await new EmailChangeConfirmController({ view, confirm }).start({ token: "t" });
      assert.equal(view.outcome, outcome, code);
    }

    const limited = spyView();
    const tooMany = async () => { throw new ApiError("limite", { status: 429, code: "TOO_MANY_REQUESTS", details: { retryAfter: 120 } }); };
    await new EmailChangeConfirmController({ view: limited, confirm: tooMany }).start({ token: "t" });
    assert.equal(limited.rateLimited, 120);

    const down = spyView();
    let attempts = 0;
    const flaky = async () => {
      attempts += 1;
      if (attempts === 1) throw new ApiError("panne", { status: 500, code: "INTERNAL_ERROR" });
    };
    await new EmailChangeConfirmController({ view: down, confirm: flaky }).start({ token: "t" });
    assert.notEqual(down.error, "");
    await down.retry?.();
    assert.deepEqual([attempts, down.outcome], [2, "confirmed"]);
  });

  it("ne demarre qu'une fois, et pas sans sa page", async () => {
    const view = spyView();
    const controller = new EmailChangeConfirmController({ view, confirm: async () => {} });
    await controller.start({ token: "t" });
    view.outcome = "";
    await controller.start({ token: "t" });
    assert.equal(view.outcome, "");
    const missing = { ...spyView(), isReady: false };
    await new EmailChangeConfirmController({ view: missing, confirm: async () => {} }).start({ token: "t" });
    assert.equal(missing.outcome, "");
  });
});

describe("confirmation du changement d'e-mail : vue", () => {
  it("annonce le chargement, une erreur avec Reessayer, puis l'issue", () => {
    const { els, view } = setup();
    assert.equal(view.isReady, true);
    let retries = 0;
    view.bind({ onRetry: () => { retries += 1; } });
    els["email-change-retry"].listeners.click();
    assert.equal(retries, 1);
    assert.match(els["email-change-profile"].href, /profile$/);

    view.showLoading();
    assert.equal(els["email-change-status"].textContent, EMAIL_CHANGE_LOADING);
    view.endLoading();
    assert.equal(els["email-change-status"].textContent, "");

    view.showError("Serveur indisponible.");
    assert.deepEqual([els["email-change-error"].textContent, els["email-change-retry"].hidden], ["Serveur indisponible.", false]);
    view.showRateLimited(null);
    assert.match(els["email-change-error"].textContent, /Trop de tentatives/);

    view.showOutcome("expired");
    const { title, text } = emailChangeOutcome("expired");
    assert.deepEqual([els["email-change-title"].textContent, els["email-change-text"].textContent], [title, text]);
    assert.deepEqual([els["email-change-retry"].hidden, els["email-change-profile"].hidden, els["email-change-title"].focused],
      [true, false, true]);
    assert.equal(g.document.title, `${title} — DayOut`);
  });

  it("n'est prete que si tous ses elements sont dans la page", () => {
    assert.equal(new EmailChangeConfirmView(/** @type {any} */ ({ querySelector: () => null })).isReady, false);
  });
});

describe("confirmation du changement d'e-mail : point d'entree", () => {
  it("lit le jeton dans le fragment et l'efface de l'adresse", async () => {
    /** @type {any[]} */
    const replaced = [];
    g.location = { hash: "#token=abc&token=def", pathname: "/confirm-email-change", search: "" };
    g.history = { state: null, replaceState: (/** @type {any[]} */ ...args) => replaced.push(args) };
    try {
      await mountConfirmEmailChange(/** @type {any} */ ({ root: { querySelector: () => null }, signal: new AbortController().signal }));
      assert.deepEqual(replaced, [[null, "", "/confirm-email-change"]]);
    } finally {
      delete g.location;
      delete g.history;
    }
  });
});
