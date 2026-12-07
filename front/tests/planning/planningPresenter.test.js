import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { addedMessage, defaultPlanningName, formatPlanningDay, planningSummaryText, presentLeg, stopPlace, stopTime }
  from "../../src/view/planning/planningPresenter.js";
import { spaces } from "../fixtures.js";

/** @returns {import("../../src/model/planning/planning.js").PlanningLeg} */
const leg = (overrides = {}) => ({
  fromEventId: "1", toEventId: "2", gap: 2700, margin: 900, status: "ok", conflict: false,
  travel: { mode: "transit", duration: 1800, distance: 5629, source: "estimate", path: [] },
  ...overrides,
});

describe("textes du planning", () => {
  it("formate le jour du planning sans décalage de fuseau", () => {
    assert.equal(formatPlanningDay("2027-01-16"), "Samedi 16 janvier 2027");
    assert.equal(defaultPlanningName("2027-01-16"), "Ma journée du samedi 16 janvier");
  });

  it("décrit un trajet à l'heure, juste, en retard ou en chevauchement", () => {
    const ok = presentLeg(leg());
    assert.equal(ok.label, "À l’heure");
    assert.equal(spaces(ok.travel), "Transports · 30 min · 5,6 km · estimation");
    assert.equal(ok.message, "15 min de marge à l’arrivée.");

    assert.equal(presentLeg(leg({ status: "tight", margin: 300 })).message, "Seulement 5 min de marge à l’arrivée.");

    const late = presentLeg(leg({ status: "late", margin: -1500, conflict: true }));
    assert.equal(late.label, "Conflit");
    assert.equal(late.conflict, true);
    assert.match(late.message, /environ 25 min après le début/);

    const overlap = presentLeg(leg({ status: "overlap", gap: -1800, margin: null, travel: null, conflict: true }));
    assert.equal(overlap.travel, "");
    assert.match(overlap.message, /commence 30 min avant la fin/);

    assert.match(presentLeg(leg({ status: "unknown", travel: null, margin: null })).message, /Lieu non renseigné/);
  });

  it("un trajet calculé n'est pas marqué comme estimation, un même lieu n'a pas de distance", () => {
    assert.equal(spaces(presentLeg(leg({ travel: { mode: "walking", duration: 600, distance: 800, source: "routing", path: [] } })).travel),
      "À pied · 10 min · 800 m");
    assert.equal(presentLeg(leg({ gap: 0, margin: 0, travel: { mode: "walking", duration: 0, distance: 0, source: "estimate", path: [] } })).message,
      "Les deux événements s’enchaînent sur place.");
  });

  it("précise le jour d'un horaire qui sort de la journée du planning", () => {
    assert.equal(spaces(stopTime({ startAt: "2027-01-16T09:00:00Z", endAt: "2027-01-16T11:00:00Z" }, "2027-01-16")), "10 h – 12 h");
    assert.equal(spaces(stopTime({ startAt: "2027-01-16T20:00:00Z", endAt: "2027-01-17T02:30:00Z" }, "2027-01-16")), "21 h – dim. 17 janv. 3 h 30");
    assert.equal(stopPlace({ venueName: "Péniche", city: "Paris" }), "Péniche, Paris");
  });

  it("résume le planning et prévient des conflits à l'ajout", () => {
    const planning = (n) => ({ events: Array.from({ length: n }) });
    assert.equal(planningSummaryText(/** @type {any} */ (planning(0)), 0), "Aucun événement");
    assert.equal(planningSummaryText(/** @type {any} */ (planning(4)), 2), "4 événements · 2 conflits d’horaire");
    assert.equal(planningSummaryText(/** @type {any} */ (planning(3)), 0), "3 événements · aucun conflit d’horaire");
    assert.equal(addedMessage({ name: "Samedi", conflicts: 0 }), "Ajouté à « Samedi ».");
    assert.match(addedMessage({ name: "Samedi", conflicts: 1 }), /Attention : 1 conflit d’horaire/);
  });
});
