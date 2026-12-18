import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { SessionStore } from "../../src/model/session/SessionStore.js";
import { event } from "../fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { PlanningPickerController, pickerErrorKind } = await import("../../src/controller/event/PlanningPickerController.js");
const { ApiError } = await import("../../src/core/api.js");
delete globalThis.window;

/** @type {any} */
const user = { id: "u", firstName: "Yovanne", lastName: "P", email: "y@isep.fr", role: "participant" };

/** @param {object|null} sessionUser */
const store = (sessionUser) => Object.assign(new SessionStore(), { session: sessionUser ? { user: sessionUser, csrfToken: "c", expiresAt: "" } : null });

function viewStub() {
  return {
    state: "idle", choices: null, added: null, error: null,
    /** @type {any} */ handlers: null,
    bind(handlers) { this.handlers = handlers; },
    hide() { this.state = "hidden"; },
    showSignIn() { this.state = "signIn"; },
    showClosed() { this.state = "closed"; },
    showLoading() { this.state = "loading"; },
    showChoices(options) { this.state = "choices"; this.choices = options; },
    showSaving() { this.state = "saving"; },
    showAdded(added) { this.state = "added"; this.added = added; },
    showError(kind) { this.state = "error"; this.error = kind; },
  };
}

const saturday = event({ id: "e1", startAt: "2026-11-07T20:00:00Z", endAt: "2026-11-08T02:00:00Z" });

/** @param {{ sessionUser?: object|null, [service: string]: unknown }} [options] */
function setup({ sessionUser = user, ...services } = {}) {
  const view = viewStub();
  const calls = [];
  const sessionStore = store(sessionUser);
  const controller = new PlanningPickerController({
    view,
    sessionStore,
    loadPlannings: async () => [
      { id: "a", name: "Vendredi", day: "2026-11-06", travelMode: "transit", eventCount: 1 },
      { id: "b", name: "Samedi", day: "2026-11-07", travelMode: "transit", eventCount: 3 },
      { id: "c", name: "Dimanche", day: "2026-11-08", travelMode: "transit", eventCount: 8 },
    ],
    create: async (body) => { calls.push(["create", body]); return /** @type {any} */ ({ id: "new", name: body.name, legs: [] }); },
    addEvent: async (planningId, eventId) => {
      calls.push(["add", planningId, eventId]);
      return /** @type {any} */ ({ id: planningId, name: "Samedi", legs: [{ conflict: true }] });
    },
    ...services,
  });
  controller.bind();
  controller.show(saturday);
  return { controller, view, calls, sessionStore };
}

describe("ajout d'un événement à un planning", () => {
  it("un visiteur est invité à se connecter, et le bloc suit la connexion", () => {
    const { view, sessionStore } = setup({ sessionUser: null });
    assert.equal(view.state, "signIn");
    sessionStore.set({ user, csrfToken: "c", expiresAt: "" });
    assert.equal(view.state, "closed");
  });

  it("un admin n'a pas de planning : le bloc est masque", () => {
    const { view } = setup({ sessionUser: { ...user, role: "admin" } });
    assert.equal(view.state, "hidden");
  });

  it("propose les plannings des jours de l'événement, en signalant ceux qui sont complets", async () => {
    const { view } = setup();
    await view.handlers.onOpen();
    assert.deepEqual(view.choices, {
      choices: [{ id: "b", name: "Samedi", eventCount: 3, full: false }, { id: "c", name: "Dimanche", eventCount: 8, full: true }],
      days: ["2026-11-07", "2026-11-08"],
    });
  });

  it("ajoute à un planning existant et annonce les conflits", async () => {
    const { view, calls } = setup();
    await view.handlers.onSubmit({ planningId: "b" });
    assert.deepEqual(calls, [["add", "b", "e1"]]);
    assert.deepEqual(view.added, { id: "b", name: "Samedi", conflicts: 1 });
  });

  it("crée un nouveau planning puis y ajoute l'événement", async () => {
    const { view, calls } = setup();
    await view.handlers.onSubmit({ name: "Ma soirée", day: "2026-11-07" });
    assert.deepEqual(calls, [["create", { name: "Ma soirée", day: "2026-11-07" }], ["add", "new", "e1"]]);
    assert.equal(view.state, "added");
  });

  it("refuse un nom vide sans appeler l'API", async () => {
    const { view, calls } = setup();
    await view.handlers.onSubmit({ name: "   ", day: "2026-11-07" });
    assert.equal(view.error, "nameRequired");
    assert.deepEqual(calls, []);
  });

  it("traduit les refus du serveur en messages compréhensibles", async () => {
    const { view } = setup({ addEvent: async () => { throw new ApiError("complet", { status: 409, code: "PLANNING_FULL" }); } });
    await view.handlers.onSubmit({ planningId: "b" });
    assert.equal(view.error, "full");

    const cases = [
      [new ApiError("x", { status: 422, code: "PLANNING_EVENT_OUTSIDE_DAY" }), "outsideDay"],
      [new ApiError("x", { status: 404, code: "EVENT_NOT_FOUND" }), "eventGone"],
      [new ApiError("x", { status: 401, code: "UNAUTHORIZED" }), "signedOut"],
      [new ApiError("x", { type: "network" }), "unavailable"],
      [new ApiError("x", { status: 503 }), "unavailable"],
      [new Error("bug"), "failed"],
    ];
    for (const [error, kind] of cases) assert.equal(pickerErrorKind(error), kind, kind);
  });
});
