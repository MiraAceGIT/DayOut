import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { event } from "../fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { PlanningController } = await import("../../src/controller/planning/PlanningController.js");
const { ApiError } = await import("../../src/core/api.js");
delete globalThis.window;

const flush = () => new Promise((resolve) => setImmediate(resolve));

/** @returns {import("../../src/model/planning/planning.js").PlanningLeg} */
const leg = (source, overrides = {}) => ({
  fromEventId: "1", toEventId: "2", gap: 2700, margin: 900, status: "ok", conflict: false,
  travel: { mode: "transit", duration: 1800, distance: 5600, source, path: [] }, ...overrides,
});

/** @returns {import("../../src/model/planning/planning.js").Planning} */
const planning = (overrides = {}) => ({
  id: "p1", name: "Samedi", day: "2027-01-16", travelMode: "transit",
  events: [event({ id: "1", title: "Brunch" }), event({ id: "2", title: "Baby-foot" })],
  legs: [leg("estimate")], ...overrides,
});

const summaries = [
  { id: "past", name: "Rentrée", day: "2026-11-07", travelMode: /** @type {const} */ ("transit"), eventCount: 1 },
  { id: "p1", name: "Samedi", day: "2027-01-16", travelMode: /** @type {const} */ ("transit"), eventCount: 2 },
];

function viewStub() {
  return {
    isReady: true, state: "idle", shown: null, legsShown: null, source: null, mode: null, busy: false,
    error: null, actionError: null, removed: null, confirm: true, confirmRemove: true,
    /** @type {any} */ handlers: null,
    bind(handlers) { this.handlers = handlers; },
    showLoading() { this.state = "loading"; },
    endLoading() {},
    showError(message) { this.state = "error"; this.error = message; },
    showEmpty() { this.state = "empty"; this.shown = null; },
    showPlanning(value, list, conflicts) { this.state = "planning"; this.shown = { planning: value, list, conflicts }; },
    showLegs(value, conflicts) { this.legsShown = { planning: value, conflicts }; },
    showTravelMode(mode) { this.mode = mode; },
    showLegsSource(source) { this.source = source; },
    setBusy(busy) { this.busy = busy; },
    announceRemoved(title) { this.removed = title; },
    showActionError(message) { this.actionError = message; },
    async confirmDelete() { return this.confirm; },
    async confirmRemoveEvent() { return this.confirmRemove; },
  };
}

/** @param {{ view?: ReturnType<typeof viewStub>, [service: string]: unknown }} [options] */
function setup({ view = viewStub(), ...services } = {}) {
  const params = {};
  const calls = [];
  const controller = new PlanningController({
    view,
    today: () => "2026-12-06",
    loadPlannings: async () => summaries,
    loadPlanning: async (id) => { calls.push(["get", id]); return planning({ id }); },
    loadLegs: async () => [leg("routing")],
    update: async (id, changes) => { calls.push(["update", id, changes]); return planning({ id, ...changes }); },
    removeEvent: async (id, eventId) => { calls.push(["remove", id, eventId]); return planning({ id, events: [event({ id: "1" })], legs: [] }); },
    destroy: async (id) => { calls.push(["delete", id]); },
    ...services,
  });
  return { controller, view, calls, params, setParam: (name, value) => { params[name] = value; } };
}

describe("page Mon planning", () => {
  it("ouvre le prochain planning et note son identifiant dans l'URL", async () => {
    const { controller, view, params, calls, setParam } = setup();
    await controller.start({ setParam });
    assert.equal(view.state, "planning");
    assert.equal(view.shown.planning.id, "p1");
    assert.deepEqual(calls, [["get", "p1"]]);
    assert.equal(params.id, "p1");
  });

  it("ouvre le planning demandé dans l'URL, sinon retombe sur le planning par défaut", async () => {
    const first = setup();
    await first.controller.start({ id: "past", setParam: first.setParam });
    assert.equal(first.view.shown.planning.id, "past");

    const missing = setup({ loadPlanning: async (id) => {
      if (id === "past") throw new ApiError("introuvable", { status: 404, code: "PLANNING_NOT_FOUND" });
      return planning({ id });
    } });
    await missing.controller.start({ id: "past", setParam: missing.setParam });
    await flush();
    assert.equal(missing.view.shown.planning.id, "p1");
    assert.deepEqual(missing.view.shown.list.map((p) => p.id), ["p1"], "le planning disparu sort du sélecteur");
  });

  it("sans planning, montre l'état vide", async () => {
    const { controller, view, params, setParam } = setup({ loadPlannings: async () => [] });
    await controller.start({ setParam });
    assert.equal(view.state, "empty");
    assert.equal(params.id, "");
  });

  it("affiche d'abord les estimations puis les trajets calculés", async () => {
    const { controller, view } = setup();
    await controller.start();
    assert.equal(view.shown.planning.legs[0].travel.source, "estimate");
    await flush();
    assert.equal(view.legsShown.planning.legs[0].travel.source, "routing");
    assert.equal(view.source, "routing");
  });

  it("garde les estimations si le calcul d'itinéraire échoue", async () => {
    const { controller, view } = setup({ loadLegs: async () => { throw new ApiError("indispo", { status: 503 }); } });
    await controller.start();
    await flush();
    assert.equal(view.legsShown, null);
    assert.equal(view.source, "estimate");
  });

  it("compte les conflits signalés par le serveur", async () => {
    const conflicted = planning({ legs: [leg("estimate", { status: "late", margin: -600, conflict: true })] });
    const { controller, view } = setup({ loadPlanning: async () => conflicted, loadLegs: async () => conflicted.legs });
    await controller.start();
    assert.equal(view.shown.conflicts, 1);
  });

  it("retire un événement apres confirmation et l'annonce", async () => {
    const { controller, view, calls } = setup();
    await controller.start();
    await view.handlers.onRemoveEvent("2");
    assert.deepEqual(calls.at(-1), ["remove", "p1", "2"]);
    assert.equal(view.removed, "Baby-foot");
    assert.deepEqual(view.shown.planning.events.map((e) => e.id), ["1"]);
    assert.equal(view.shown.list.find((p) => p.id === "p1").eventCount, 1, "le sélecteur suit");
    assert.equal(view.busy, false);
  });

  it("ne retire pas un événement si l'utilisateur annule la confirmation", async () => {
    const { controller, view, calls } = setup();
    await controller.start();
    view.confirmRemove = false;
    await view.handlers.onRemoveEvent("2");
    assert.equal(calls.some(([name]) => name === "remove"), false);
    assert.equal(view.removed, null);
    assert.deepEqual(view.shown.planning.events.map((e) => e.id), ["1", "2"]);
  });

  it("en cas d'échec d'une écriture, garde le planning affiché et montre l'erreur", async () => {
    const { controller, view } = setup({ update: async () => { throw new ApiError("panne", { status: 500 }); } });
    await controller.start();
    await view.handlers.onTravelModeChange("walking");
    assert.equal(view.mode, "transit", "le mode revient à celui enregistré");
    assert.match(view.actionError, /serveur/);
    assert.equal(view.state, "planning");
  });

  it("change le mode de transport", async () => {
    const { controller, view, calls } = setup();
    await controller.start();
    await view.handlers.onTravelModeChange("cycling");
    assert.deepEqual(calls.at(-1), ["update", "p1", { travelMode: "cycling" }]);
    assert.equal(view.shown.planning.travelMode, "cycling");
  });

  it("supprime le planning après confirmation puis ouvre le suivant", async () => {
    const { controller, view, calls } = setup();
    await controller.start();
    view.confirm = false;
    await view.handlers.onDelete();
    assert.equal(calls.some(([name]) => name === "delete"), false);

    view.confirm = true;
    await view.handlers.onDelete();
    assert.deepEqual(calls.find(([name]) => name === "delete"), ["delete", "p1"]);
    assert.equal(view.shown.planning.id, "past");
    assert.deepEqual(view.shown.list.map((p) => p.id), ["past"]);
  });
});
