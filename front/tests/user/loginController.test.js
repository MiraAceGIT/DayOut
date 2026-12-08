import assert from "node:assert/strict";
import { describe, it } from "node:test";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { LoginController } = await import("../../src/controller/user/LoginController.js");
const { AppSessionController } = await import("../../src/controller/session/AppSessionController.js");
const { SessionStore } = await import("../../src/model/session/SessionStore.js");
const { ApiError } = await import("../../src/core/api.js");
const { visibleNavItems } = await import("../../src/view/layout/header/header.js");
delete globalThis.window;

/** @type {import("../../src/model/session/sessionMapper.js").Session} */
const session = { user: { id: "01a19467-ff70-7aaa-8aaa-000000000006", firstName: "Yovanne", role: "participant", creatorStatus: "none", school: null }, csrfToken: "c", expiresAt: "" };

function loginView(values = { email: "yovanne@isep.fr", password: "Password!2026" }) {
  return {
    isReady: true, values, handlers: null, errors: null, refusal: null, message: "", rateLimited: undefined,
    linkSent: null, alreadyVerified: false, busy: false,
    bind(handlers) { this.handlers = handlers; },
    readValues() { return this.values; },
    showFieldErrors(errors) { this.errors = errors; },
    showSubmitting() { this.busy = true; },
    showResending() { this.busy = true; },
    endSubmitting() { this.busy = false; },
    showError(message) { this.message = message; },
    showRefusal(code) { this.refusal = code; },
    showRateLimited(seconds) { this.rateLimited = seconds; },
    showLinkSent(email, demoUrl) { this.linkSent = { email, demoUrl }; },
    showAlreadyVerified() { this.alreadyVerified = true; },
    clearMessages() { this.errors = null; this.refusal = null; this.message = ""; },
  };
}

/** @param {object} [options] */
function started({ view = loginView(), login = async () => session, resend = async () => ({ demoConfirmationUrl: null }) } = {}) {
  const store = new SessionStore();
  /** @type {string[]} */
  const visited = [];
  const controller = new LoginController({ view, login, resend, session: store, go: (href) => visited.push(href) });
  controller.destination = () => "/next";
  controller.start();
  return { view, store, visited };
}

describe("connexion : controleur", () => {
  it("connecte, garde la session et quitte la page", async () => {
    const { view, store, visited } = started();
    await view.handlers.onSubmit();
    assert.equal(store.user?.firstName, "Yovanne");
    assert.deepEqual(visited, ["/next"]);
    assert.equal(view.busy, false);
  });

  it("bloque un formulaire vide sans appeler l'API", async () => {
    let calls = 0;
    const { view } = started({ view: loginView({ email: "", password: "" }), login: async () => { calls++; return session; } });
    await view.handlers.onSubmit();
    assert.equal(calls, 0);
    assert.deepEqual(view.errors, { email: "required", password: "required" });
  });

  it("affiche chaque refus du serveur", async () => {
    /** @type {Array<[any, (view: ReturnType<typeof loginView>) => unknown, unknown]>} */
    const cases = [
      [new ApiError("x", { status: 401, code: "INVALID_CREDENTIALS" }), (v) => v.refusal, "INVALID_CREDENTIALS"],
      [new ApiError("x", { status: 403, code: "ACCOUNT_SUSPENDED" }), (v) => v.refusal, "ACCOUNT_SUSPENDED"],
      [new ApiError("x", { status: 403, code: "EMAIL_NOT_VERIFIED" }), (v) => v.refusal, "EMAIL_NOT_VERIFIED"],
      [new ApiError("x", { status: 429, code: "TOO_MANY_REQUESTS", details: { retryAfter: 600 } }), (v) => v.rateLimited, 600],
      [new ApiError("x", { type: "network" }), (v) => v.message, "Impossible de joindre le serveur. Vérifiez votre connexion internet puis réessayez."],
    ];
    for (const [error, read, expected] of cases) {
      const { view, store, visited } = started({ login: async () => { throw error; } });
      await view.handlers.onSubmit();
      assert.equal(read(view), expected, String(error.code ?? error.type));
      assert.equal(store.user, null);
      assert.deepEqual(visited, []);
    }
  });

  it("renvoie un lien de confirmation avec les identifiants saisis", async () => {
    /** @type {any} */
    let sent = null;
    const { view } = started({ resend: async (values) => { sent = values; return { demoConfirmationUrl: "http://front/confirm-email?token=t" }; } });
    await view.handlers.onResend();
    assert.equal(sent.email, "yovanne@isep.fr");
    assert.deepEqual(view.linkSent, { email: "yovanne@isep.fr", demoUrl: "http://front/confirm-email?token=t" });

    const confirmed = started({ resend: async () => { throw new ApiError("x", { status: 409, code: "EMAIL_ALREADY_VERIFIED" }); } });
    await confirmed.view.handlers.onResend();
    assert.equal(confirmed.view.alreadyVerified, true);
  });
});

describe("session de l'application", () => {
  it("charge la session, sert le jeton CSRF et garde les pages", async () => {
    const store = new SessionStore();
    const app = new AppSessionController({ store, fetchSession: async () => session, logout: async () => {} });
    assert.equal(app.accessFor("user"), "login");
    await app.load();
    assert.equal(app.csrfToken, "c");
    assert.equal(app.accessFor("user"), "allow");
    assert.equal(app.accessFor("admin"), "forbidden");
    await app.signOut();
    assert.equal(app.user, null);
  });

  it("API injoignable : visiteur ; deconnexion en panne : l'onglet oublie quand meme", async () => {
    const store = new SessionStore();
    const warn = console.warn;
    console.warn = () => {};
    try {
      await new AppSessionController({ store, fetchSession: async () => { throw new Error("down"); } }).load();
    } finally {
      console.warn = warn;
    }
    assert.equal(store.user, null);

    store.set(session);
    const app = new AppSessionController({ store, logout: async () => { throw new Error("down"); } });
    await assert.rejects(() => app.signOut());
    assert.equal(store.user, null);
  });

  it("le menu ne montre un lien qu'a qui peut ouvrir la page", () => {
    const labels = (role) => visibleNavItems((access) => new AppSessionController({ store: Object.assign(new SessionStore(), {
      session: role ? { ...session, user: { ...session.user, role } } : null,
    }) }).accessFor(access) === "allow").map((item) => item.label);
    assert.deepEqual(labels(null), ["Carte", "Événements"], "visiteur ne voit pas Planning");
    assert.deepEqual(labels("participant"), ["Carte", "Événements", "Planning", "Mes inscriptions"]);
    assert.deepEqual(labels("creator"), ["Carte", "Événements", "Planning", "Mes inscriptions", "Mes événements"]);
    assert.deepEqual(labels("admin"), ["Carte", "Événements", "Planning", "Mes inscriptions", "Mes événements", "Administration"]);
  });
});
