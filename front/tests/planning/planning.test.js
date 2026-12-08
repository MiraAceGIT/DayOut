import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { conflictCount, defaultPlanning, eventDays, isFull, isRouted, parisDay, planningsForEvent } from "../../src/model/planning/planning.js";
import { toPlanning, toPlanningCreateDto, toPlanningLeg, toTravelTime } from "../../src/model/planning/planningMapper.js";
import { eventDto } from "../fixtures.js";

/** @returns {import("../../src/model/planning/planningDto.js").PlanningLegDto} */
const legDto = (overrides = {}) => ({
  fromEventId: "1", toEventId: "2", gapSeconds: 3600, marginSeconds: 1800, status: "ok", conflict: false,
  travel: { mode: "transit", durationSeconds: 1800, distanceMeters: 5629, source: "estimate", path: [] },
  ...overrides,
});

const summary = (overrides = {}) => ({ id: "p1", name: "Samedi", day: "2027-01-16", travelMode: /** @type {const} */ ("transit"), eventCount: 2, ...overrides });

describe("journée d'un planning (heure de Paris)", () => {
  it("calcule le jour à Paris, pas en UTC", () => {
    assert.equal(parisDay("2027-01-15T23:30:00Z"), "2027-01-16", "minuit passé à Paris en hiver");
    assert.equal(parisDay("2027-07-15T22:30:00Z"), "2027-07-16", "UTC+2 en été");
    assert.equal(parisDay("2027-07-15T21:30:00Z"), "2027-07-15");
  });

  it("une soirée qui finit après minuit compte pour les deux jours, une qui finit à minuit pile pour un seul", () => {
    assert.deepEqual(eventDays({ startAt: "2026-11-07T20:00:00Z", endAt: "2026-11-08T02:00:00Z" }), ["2026-11-07", "2026-11-08"]);
    assert.deepEqual(eventDays({ startAt: "2027-01-16T18:00:00Z", endAt: "2027-01-16T23:00:00Z" }), ["2027-01-16"]);
    assert.deepEqual(eventDays({ startAt: "2027-01-16T09:00:00Z", endAt: "2027-01-16T11:00:00Z" }), ["2027-01-16"]);
  });

  it("un festival couvre chaque jour, changement d'heure compris, dans la limite de 14 jours", () => {
    assert.deepEqual(eventDays({ startAt: "2027-03-27T10:00:00Z", endAt: "2027-03-29T10:00:00Z" }), ["2027-03-27", "2027-03-28", "2027-03-29"]);
    assert.equal(eventDays({ startAt: "2027-01-01T10:00:00Z", endAt: "2027-03-01T10:00:00Z" }).length, 14);
    assert.deepEqual(eventDays({ startAt: "pas une date", endAt: "2027-01-16T10:00:00Z" }), []);
  });

  it("propose les plannings du jour de l'événement, pleins compris (désactivés par la view)", () => {
    const plannings = [summary({ id: "a", day: "2026-11-07" }), summary({ id: "b", day: "2026-11-08", eventCount: 8 }), summary({ id: "c", day: "2026-11-09" })];
    const found = planningsForEvent(plannings, { startAt: "2026-11-07T20:00:00Z", endAt: "2026-11-08T02:00:00Z" });
    assert.deepEqual(found.map((p) => p.id), ["a", "b"]);
    assert.deepEqual(found.map(isFull), [false, true]);
  });

  it("ouvre par défaut le prochain planning, sinon le plus récent", () => {
    const plannings = [summary({ id: "old", day: "2026-10-01" }), summary({ id: "next", day: "2027-01-16" }), summary({ id: "later", day: "2027-02-01" })];
    assert.equal(defaultPlanning(plannings, "2026-12-06")?.id, "next");
    assert.equal(defaultPlanning(plannings, "2027-03-01")?.id, "later");
    assert.equal(defaultPlanning([], "2026-12-06"), null);
  });
});

describe("mapper des plannings", () => {
  it("convertit le détail : événements, trajets, itinéraire en positions", () => {
    const planning = toPlanning({
      id: "p1", name: "Samedi", day: "2027-01-16", travelMode: "cycling",
      events: [eventDto({ id: "1" }), eventDto({ id: "2" })],
      legs: [legDto({ travel: { mode: "cycling", durationSeconds: 900, distanceMeters: 4000, source: "routing", path: [[48.8, 2.3], [48.9, 2.4]] } })],
    });
    assert.deepEqual(planning.events.map((e) => e.id), ["1", "2"]);
    assert.deepEqual(planning.legs[0].travel, {
      mode: "cycling", duration: 900, distance: 4000, source: "routing", path: [{ lat: 48.8, lng: 2.3 }, { lat: 48.9, lng: 2.4 }],
    });
    assert.equal(isRouted(planning), true);
    assert.equal(conflictCount(planning), 0);
  });

  it("reste robuste face à une réponse inattendue", () => {
    const leg = toPlanningLeg(legDto({ status: /** @type {any} */ ("bizarre"), marginSeconds: null, travel: null, conflict: true }));
    assert.equal(leg.status, "unknown");
    assert.equal(leg.margin, null);
    assert.equal(leg.travel, null);
    assert.equal(toTravelTime({ mode: /** @type {any} */ ("teleport"), durationSeconds: -5, distanceMeters: 0, source: "estimate",
      path: [[NaN, 2], [48, 2]] }).mode, "transit");
    assert.equal(toPlanning({ id: "p", name: "n", day: "2027-01-16", travelMode: "transit", events: null, legs: undefined }).events.length, 0);
    assert.equal(conflictCount({ legs: [leg, toPlanningLeg(legDto({ status: "overlap", conflict: true }))] }), 2);
  });

  it("le corps de création nettoie le nom et choisit les transports par défaut", () => {
    assert.deepEqual(toPlanningCreateDto({ name: "  Samedi  ", day: "2027-01-16" }), { name: "Samedi", day: "2027-01-16", travelMode: "transit" });
  });
});
