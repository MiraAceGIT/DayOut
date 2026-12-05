import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { toJourney } from "../../src/model/transit/journeyMapper.js";
import { formatMinutes, presentJourney, presentJourneySection } from "../../src/view/event/transitPresenter.js";
import { event } from "../fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { EventDetailController, ROUTE_ERRORS } = await import("../../src/controller/event/EventDetailController.js");
delete globalThis.window;

/** @returns {import("../../src/model/transit/journeyDto.js").JourneyDto} */
const journeyDto = () => ({
  durationSeconds: 1722,
  departureAt: "2026-12-05T13:15:19+01:00",
  arrivalAt: "2026-12-05T13:44:01+01:00",
  transfers: 1,
  sections: [
    { type: "walk", durationSeconds: 476, mode: null, line: null, color: null, textColor: null, direction: null,
      from: "Place du Carrousel", to: "Palais Royal - Musée du Louvre", stopCount: 0, path: [[48.8606, 2.3364], [48.8622, 2.3367]] },
    { type: "transit", durationSeconds: 749, mode: "metro", line: "1", color: "#FFBE00", textColor: "#000000", direction: "Château de Vincennes",
      from: "Palais Royal - Musée du Louvre", to: "Nation", stopCount: 8, path: [[48.8622, 2.3367], [48.8483, 2.3959]] },
    { type: /** @type {any} */ ("teleport"), durationSeconds: 1, mode: null, line: null, color: null, textColor: null, direction: null, from: null, to: null, stopCount: 0, path: [] },
    { type: "wait", durationSeconds: 166, mode: null, line: null, color: "red", textColor: null, direction: null, from: null, to: null, stopCount: 0, path: [] },
  ],
});

describe("itineraire en transports en commun", () => {
  it("garde les sections connues et met leurs traces bout a bout", () => {
    const journey = toJourney(journeyDto());
    assert.deepEqual(journey.sections.map((s) => s.type), ["walk", "transit", "wait"]);
    assert.equal(journey.geometry.length, 4);
    assert.deepEqual(journey.geometry[0], { lat: 48.8606, lng: 2.3364 });
    assert.equal(journey.sections[2].color, null, "couleur invalide ignoree");
    assert.throws(() => toJourney(/** @type {any} */ ({})), TypeError);
  });

  it("presente le resume et chaque section en francais", () => {
    const journey = toJourney(journeyDto());
    assert.deepEqual(presentJourney(journey), { duration: "29 min", schedule: "13:15 → 13:44 · 1 correspondance" });
    assert.deepEqual(presentJourneySection(journey.sections[1]), {
      icon: "train-front", badge: "Métro 1", title: "Palais Royal - Musée du Louvre → Nation", detail: "Direction Château de Vincennes · 8 arrêts", duration: "12 min",
    });
    assert.equal(presentJourneySection(journey.sections[0]).title, "Marche jusqu’à Palais Royal - Musée du Louvre");
    assert.equal(presentJourneySection(journey.sections[0]).icon, "footprints");
    assert.deepEqual([presentJourneySection(journey.sections[2]).icon, presentJourneySection(journey.sections[2]).title], ["clock", "Attente"]);
    assert.equal(formatMinutes(20), "1 min");
    assert.equal(formatMinutes(5400), "1 h 30 min");
  });
});

function viewStub() {
  return {
    isReady: true, calls: /** @type {string[]} */ ([]), mode: "", journey: null, route: null, routeMode: null, error: null,
    handlers: /** @type {any} */ ({}),
    bind(handlers) { this.handlers = handlers; },
    showLoading() {}, endLoading() {}, showEvent() {}, showNotFound() {}, showError() {},
    showDirections() {}, showLocating() {},
    showTravelMode(mode) { this.mode = mode; },
    showRouteLoading() { this.calls.push("loading"); },
    showJourney(journey) { this.journey = journey; this.calls.push("journey"); },
    showRoute(route, origin, mode) { this.route = route; this.routeMode = mode; this.calls.push(`route:${mode}`); },
    showRouteError(message) { this.error = message; this.calls.push("error"); },
  };
}

const position = { lat: 48.8606, lng: 2.3364 };

async function started({ loadJourney = async () => toJourney(journeyDto()), loadRoute = async () => ({ distance: 1, duration: 60, geometry: [] }) } = {}) {
  const view = viewStub();
  /** @type {string[]} */
  const profiles = [];
  const controller = new EventDetailController(/** @type {any} */ ({
    view, loadEvent: async () => event(), getPosition: async () => position, loadJourney,
    loadRoute: async (origin, destination, options) => { profiles.push(options.profile); return loadRoute(); },
  }));
  await controller.start({ id: "1" });
  await new Promise((resolve) => setTimeout(resolve, 0));
  return { view, controller, profiles };
}

describe("choix du mode de transport", () => {
  it("propose d'abord les transports en commun, calcules par l'API depuis la position", async () => {
    /** @type {unknown[]} */
    const asked = [];
    const { view } = await started({ loadJourney: async (id, origin) => { asked.push(id, origin); return toJourney(journeyDto()); } });
    assert.equal(view.mode, "transit");
    assert.deepEqual(asked, [1, position]);
    assert.deepEqual(view.calls.slice(-1), ["journey"]);
  });

  it("recalcule avec le bon profil OSRM quand on change de mode", async () => {
    const { view, controller, profiles } = await started();
    await controller.changeTravelMode("bicycling");
    await controller.changeTravelMode("driving");
    await controller.changeTravelMode("walking");
    assert.deepEqual(profiles, ["bike", "car", "foot"]);
    assert.equal(view.mode, "walking");
    assert.equal(view.routeMode, "walking");
  });

  it("propose les autres modes si le calculateur de transports est indisponible", async () => {
    const { view } = await started({ loadJourney: async () => { throw new Error("503"); } });
    assert.equal(view.error, ROUTE_ERRORS.transit);
  });
});
