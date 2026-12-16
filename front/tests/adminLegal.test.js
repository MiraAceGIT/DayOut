import assert from "node:assert/strict";
import { describe, it } from "node:test";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { updateLegalPage } = await import("../src/model/legal/legalService.js");
const { editableLegalSlug, LEGAL_LIMITS, validateLegalUpdate } = await import("../src/model/legal/legalRules.js");
const { AdminLegalController } = await import("../src/controller/admin/AdminLegalController.js");
const { ADMIN_NAV } = await import("../src/view/admin/adminNav.js");
const { ROUTES } = await import("../src/app/appRoutes.js");
const { ApiError } = await import("../src/core/api.js");
delete globalThis.window;

const cgu = { slug: "cgu", title: "CGU", content: "# CGU", updatedAt: new Date("2026-12-01T10:00:00Z") };
const saved = { ...cgu, content: "# CGU v2", updatedAt: new Date("2026-12-16T09:00:00Z") };

function viewStub() {
  return {
    isReady: true, values: { title: "CGU", content: "# CGU" }, tabs: [], page: null, publicPath: "", previews: [], fieldErrors: [],
    saved: null, error: "", loading: 0, submitting: 0, edited: 0,
    bind(handlers) { this.handlers = handlers; },
    showTabs(tabs) { this.tabs = tabs; },
    readValues() { return { ...this.values }; },
    showPage(page, publicPath) { this.page = page; this.publicPath = publicPath; },
    showPreview(values) { this.previews.push(values); },
    showFieldErrors(errors) { this.fieldErrors.push(errors); },
    showEdited() { this.edited += 1; },
    showSubmitting() { this.submitting += 1; }, endSubmitting() {},
    showSaved(page, options) { this.saved = { page, ...options }; },
    showSubmitError(message) { this.error = message; },
    showLoading() { this.loading += 1; }, endLoading() {}, showError(message) { this.error = message; },
  };
}

/** @param {ReturnType<typeof viewStub>} view @param {{ page?: string, [api: string]: unknown }} [options] */
function controller(view, { page = "cgu", ...overrides } = {}) {
  const calls = [];
  const api = {
    fetch: async (slug) => { calls.push(["fetch", slug]); return cgu; },
    update: async (slug, input) => { calls.push(["update", slug, input]); return saved; },
    ...overrides,
  };
  return { calls, ctrl: new AdminLegalController({ view, params: new URLSearchParams({ page }), api }) };
}

describe("back-office des pages legales (SCRUM-80 / SCRUM-48)", () => {
  it("est une page admin du back-office, listee dans son menu", () => {
    assert.equal(ROUTES.find((r) => r.path === "/admin/legal")?.access, "admin");
    assert.ok(ADMIN_NAV.some((entry) => entry.path === "/admin/legal"));
  });

  it("envoie titre et contenu en PATCH /v1/legal/{slug} et renvoie la page avec sa nouvelle date", async (t) => {
    t.mock.method(globalThis, "fetch", async (url, init) => {
      assert.equal(new URL(url).pathname, "/v1/legal/mentions-legales");
      assert.equal(init.method, "PATCH");
      assert.deepEqual(JSON.parse(init.body), { title: "Mentions", content: "Hébergeur" });
      return Response.json({ data: { slug: "mentions-legales", title: "Mentions", content: "Hébergeur", updatedAt: "2026-12-16T09:00:00+00:00" } });
    });
    const page = await updateLegalPage("mentions-legales", { title: "Mentions", content: "Hébergeur" });
    assert.equal(page.content, "Hébergeur");
    assert.equal(page.updatedAt.toISOString(), "2026-12-16T09:00:00.000Z");
  });

  it("refuse comme le back un champ vide, fait d'espaces insecables ou trop long (en caracteres)", () => {
    assert.deepEqual(validateLegalUpdate({ title: "CGU", content: "# CGU" }), {});
    assert.deepEqual(Object.keys(validateLegalUpdate({ title: "", content: "\u00A0\u00A0\u200B" })), ["title", "content"]);
    assert.deepEqual(validateLegalUpdate({ title: "é".repeat(LEGAL_LIMITS.title), content: "😀".repeat(LEGAL_LIMITS.content) }), {});
    assert.deepEqual(Object.keys(validateLegalUpdate({ title: "a".repeat(161), content: "x" })), ["title"]);
    assert.deepEqual(validateLegalUpdate({ title: "CGU", content: "\u00A0Texte" }), {});
  });

  it("n'edite que les CGU ou les mentions legales, CGU par defaut", () => {
    assert.equal(editableLegalSlug("mentions-legales"), "mentions-legales");
    for (const slug of [null, "", "privacy", "CGU"]) assert.equal(editableLegalSlug(slug), "cgu");
  });

  it("charge la page demandee, marque son onglet et donne le lien vers la page publique", async () => {
    const view = viewStub();
    const { ctrl, calls } = controller(view, { page: "mentions-legales" });
    await ctrl.start();
    assert.deepEqual(calls, [["fetch", "mentions-legales"]]);
    assert.deepEqual(view.tabs.map((tab) => [tab.label, tab.current, new URL(tab.href).searchParams.get("page")]),
      [["CGU", false, "cgu"], ["Mentions légales", true, "mentions-legales"]]);
    assert.equal(view.page, cgu);
    assert.equal(view.publicPath, "/legal-notice");
  });

  it("met l'apercu a jour a chaque saisie, et ne montre les erreurs en direct qu'apres un premier envoi", async () => {
    const view = viewStub();
    const { ctrl } = controller(view);
    await ctrl.start();
    view.values = { title: "CGU", content: "" };
    view.handlers.onInput();
    assert.deepEqual(view.previews.at(-1), { title: "CGU", content: "" });
    assert.deepEqual(view.fieldErrors, []);
    await view.handlers.onSubmit();
    view.handlers.onInput();
    assert.deepEqual(view.fieldErrors.map(Object.keys), [["content"], ["content"]]);
    assert.equal(view.edited, 2);
  });

  it("n'envoie rien d'invalide, et un double clic n'envoie qu'une fois", async () => {
    const view = viewStub();
    const { ctrl, calls } = controller(view);
    await ctrl.start();
    view.values = { title: "  ", content: "# CGU" };
    await view.handlers.onSubmit();
    assert.deepEqual(calls, [["fetch", "cgu"]]);

    view.values = { title: "CGU", content: "# CGU v2" };
    await Promise.all([view.handlers.onSubmit(), view.handlers.onSubmit()]);
    assert.deepEqual(calls.slice(1), [["update", "cgu", { title: "CGU", content: "# CGU v2" }]]);
    assert.deepEqual(view.saved, { page: saved, stale: false });
    assert.equal(view.submitting, 1);
  });

  it("previent quand le texte a change pendant l'envoi : la version affichee n'est pas celle enregistree", async () => {
    const view = viewStub();
    /** @type {(page: typeof saved) => void} */
    let release = () => {};
    const { ctrl } = controller(view, { update: () => new Promise((resolve) => { release = resolve; }) });
    await ctrl.start();
    view.values = { title: "CGU", content: "# CGU v2" };
    const sending = view.handlers.onSubmit();
    view.values = { title: "CGU", content: "# CGU v3" };
    release(saved);
    await sending;
    assert.deepEqual(view.saved, { page: saved, stale: true });
  });

  it("place les erreurs 422 du serveur sous les champs, les autres erreurs dans l'alerte", async () => {
    const view = viewStub();
    const invalid = new ApiError("invalid", { status: 422, code: "VALIDATION_ERROR", details: { content: "This field cannot be empty" } });
    const { ctrl } = controller(view, { update: async () => { throw invalid; } });
    await ctrl.start();
    await view.handlers.onSubmit();
    assert.deepEqual(view.fieldErrors.at(-1), { content: "This field cannot be empty" });
    assert.equal(view.saved, null);

    const forbidden = new ApiError("forbidden", { status: 403, code: "ROLE_REQUIRED" });
    ctrl.api.update = async () => { throw forbidden; };
    await view.handlers.onSubmit();
    assert.equal(view.error, "Vous n'avez pas les droits nécessaires pour cette action.");
  });

  it("affiche l'erreur de chargement et recharge sur Reessayer", async () => {
    const view = viewStub();
    let attempts = 0;
    const { ctrl } = controller(view, { fetch: async () => {
      attempts += 1;
      if (attempts === 1) throw new ApiError("down", { status: 503, code: "SERVICE_UNAVAILABLE" });
      return cgu;
    } });
    await ctrl.start();
    assert.ok(view.error);
    assert.equal(view.page, null);
    await view.handlers.onRetry();
    assert.equal(view.page, cgu);
    assert.equal(view.loading, 2);
  });
});
