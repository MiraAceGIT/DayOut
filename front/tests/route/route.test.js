import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { directionsUrl, eventDestination } from "../../src/model/route/directions.js";
import { toRoute } from "../../src/model/route/routeMapper.js";
import { formatMinutes, presentRoute, presentRouteSection, routeSteps } from "../../src/view/event/routePresenter.js";
import { event } from "../fixtures.js";
import { cyclingDto, transitDto } from "./fixtures.js";

describe("itineraire : mapping de la reponse", () => {
  it("garde les sections connues et ignore les valeurs invalides", () => {
    const route = toRoute(transitDto());
    assert.deepEqual(route.sections.map((s) => s.type), ["walk", "transit", "wait"]);
    assert.deepEqual(route.sections[0].path[0], { lat: 48.8606, lng: 2.3364 });
    assert.equal(route.sections[0].distance, 310);
    assert.equal(route.sections[2].color, null, "couleur invalide ignoree");
    assert.equal(route.distance, null);
    assert.throws(() => toRoute(/** @type {any} */ ({ sections: [] })), TypeError, "mode obligatoire");
  });
});

describe("itineraire : presentation", () => {
  it("en transports : horaires, correspondances et une etape par section", () => {
    const route = toRoute(transitDto());
    assert.deepEqual(presentRoute(route), { icon: "train-front", duration: "29 min", detail: "13:15 → 13:44 · 1 correspondance" });
    const steps = routeSteps(route);
    assert.equal(steps.length, 3);
    assert.deepEqual(presentRouteSection(route.sections[1]), {
      type: "transit", color: "#FFBE00", textColor: "#000000", icon: "train-front", badge: "Métro 1",
      title: "Palais Royal - Musée du Louvre → Nation", detail: "Direction Château de Vincennes · 8 arrêts", duration: "12 min",
    });
    assert.deepEqual([steps[0].icon, steps[0].title], ["footprints", "Marche jusqu’à Palais Royal - Musée du Louvre"]);
    assert.deepEqual([steps[2].icon, steps[2].title], ["clock", "Attente"]);
  });

  it("a pied, a velo ou en voiture : duree et distance, sans etapes", () => {
    const route = toRoute(cyclingDto());
    assert.deepEqual(presentRoute(route), { icon: "bike", duration: "25 min", detail: "5,2 km" });
    assert.deepEqual(routeSteps(route), []);
    assert.equal(formatMinutes(20), "1 min");
    assert.equal(formatMinutes(5400), "1 h 30 min");
  });
});

describe("lien Google Maps", () => {
  it("vise les coordonnees du lieu pour le mode choisi (velo = bicycling)", () => {
    const url = new URL(/** @type {string} */ (directionsUrl(event(), { mode: "cycling" })));
    assert.equal(url.origin + url.pathname, "https://www.google.com/maps/dir/");
    assert.deepEqual(Object.fromEntries(url.searchParams), { api: "1", destination: "48.8689,2.341", travelmode: "bicycling" });
  });

  it("arrondit la position de depart (~10 m)", () => {
    const url = new URL(/** @type {string} */ (directionsUrl(event(), { mode: "walking", origin: { lat: 48.845678912, lng: 2.328901234 } })));
    assert.equal(url.searchParams.get("origin"), "48.8457,2.3289");
  });

  it("se rabat sur l'adresse sans coordonnees, et ne propose rien sans adresse", () => {
    const noCoords = event({ latitude: null, longitude: null, venueName: "Bar & Co #2" });
    assert.equal(eventDestination(noCoords), "Bar & Co #2, 28 rue Notre-Dame-des-Victoires, 75002, Paris");
    assert.equal(new URL(/** @type {string} */ (directionsUrl(noCoords, { mode: "transit" }))).searchParams.get("destination"), eventDestination(noCoords));
    const none = event({ latitude: null, longitude: null, venueName: null, addressLine: null, postalCode: null, city: null });
    assert.equal(directionsUrl(none, { mode: "transit" }), null);
  });
});
