import assert from "node:assert/strict";
import { describe, it } from "node:test";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { fetchAllFaq } = await import("../src/model/faq/faqAdminService.js");
const { AdminFaqController } = await import("../src/controller/admin/AdminFaqController.js");
const { ApiError } = await import("../src/core/api.js");
delete globalThis.window;

const entries = [
  { id: "a", question: "Q1", answer: "R1", sortOrder: 1, active: true },
  { id: "b", question: "Q2", answer: "R2", sortOrder: 4, active: false },
];

function viewStub(answer = true) {
  return {
    isReady: true, shown: 0, form: null, errors: null, error: "", handlers: null,
    bind({ onSubmit }) { this.submit = onSubmit; },
    editForm(entry, nextOrder) { this.form = { entry, nextOrder }; },
    showEntries(_entries, handlers) { this.shown += 1; this.handlers = handlers; },
    showFieldErrors(errors) { this.errors = errors; },
    async confirmDelete(_entry) { return answer; },
    showLoading() {}, endLoading() {}, showError(message) { this.error = message; },
  };
}

function controller(view, overrides = {}) {
  const calls = [];
  const api = {
    fetchAll: async () => entries,
    save: async (id, input) => { calls.push(["save", id, input]); return entries[0]; },
    remove: async (id) => { calls.push(["remove", id]); },
    ...overrides,
  };
  return { calls, ctrl: new AdminFaqController({ view, api }) };
}

describe("back-office FAQ", () => {
  it("lit toutes les questions, masquees comprises", async (t) => {
    t.mock.method(globalThis, "fetch", async (url) => {
      assert.equal(new URL(url).pathname, "/v1/admin/faq");
      return Response.json({ data: { items: entries } });
    });
    assert.deepEqual((await fetchAllFaq()).map((e) => e.active), [true, false]);
  });

  it("propose l'ordre suivant pour un ajout, puis cree et relit", async () => {
    const view = viewStub();
    const { ctrl, calls } = controller(view);
    await ctrl.start();
    assert.deepEqual(view.form, { entry: null, nextOrder: 5 });
    const input = { question: "Q3", answer: "R3", sortOrder: 5, active: true };
    await Promise.all([view.submit(input), view.submit(input)]);
    assert.deepEqual(calls, [["save", null, { question: "Q3", answer: "R3", sortOrder: 5, active: true }]]);
    assert.equal(view.shown, 2);
  });

  it("modifie la question choisie, masque sans confirmation, supprime apres confirmation", async () => {
    const view = viewStub();
    const { ctrl, calls } = controller(view);
    await ctrl.start();
    view.handlers.onEdit(entries[1]);
    await view.submit({ question: "Q2 bis", answer: "R2", sortOrder: 0, active: true });
    await view.handlers.onToggle(entries[0]);
    await view.handlers.onDelete(entries[1]);
    assert.deepEqual(calls, [
      ["save", "b", { question: "Q2 bis", answer: "R2", sortOrder: 0, active: true }],
      ["save", "a", { active: false }],
      ["remove", "b"],
    ]);
  });

  it("ne supprime rien sans confirmation et affiche les erreurs du serveur sous les champs", async () => {
    const view = viewStub(false);
    const refused = new ApiError("invalid", { status: 422, code: "VALIDATION_ERROR", details: { question: "This field cannot be empty" } });
    const { ctrl, calls } = controller(view, { save: async () => { throw refused; } });
    await ctrl.start();
    await view.handlers.onDelete(entries[0]);
    assert.deepEqual(calls, []);
    await view.submit({ question: "", answer: "R", sortOrder: 1, active: true });
    assert.deepEqual(view.errors, { question: "This field cannot be empty" });
  });
});
