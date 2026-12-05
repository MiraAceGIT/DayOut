import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { directionLinks, directionsUrl, eventDestination } from "../../src/model/transit/directions.js";
import { event, eventDto } from "../fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { EventDetailController } = await import("../../src/controller/event/EventDetailController.js");
delete globalThis.window;

describe("itineraire", () => {
  it("vise les coordonnees du lieu, une URL Google Maps par mode", () => {
    const links = directionLinks(event());
    assert.deepEqual(links.map((l) => l.mode), ["transit", "walking", "bicycling", "driving"]);
    const url = new URL(links[0].url);
    assert.equal(url.origin + url.pathname, "https://www.google.com/maps/dir/");
    assert.deepEqual(Object.fromEntries(url.searchParams), { api: "1", destination: "48.8689,2.341", travelmode: "transit" });
  });

  it("sans origine, laisse Google Maps partir de la position de l'appareil", () => {
    assert.equal(new URL(directionLinks(event())[1].url).searchParams.has("origin"), false);
  });

  it("arrondit la position de depart (~10 m) et la met en origine", () => {
    const url = new URL(directionsUrl("48.8689,2.341", { mode: "walking", origin: { lat: 48.845678912, lng: 2.328901234 } }));
    assert.equal(url.searchParams.get("origin"), "48.8457,2.3289");
  });

  it("se rabat sur l'adresse sans coordonnees, et n'en propose aucun sans adresse", () => {
    assert.equal(eventDestination(event({ latitude: null, longitude: null })), "Le Rooftop, 28 rue Notre-Dame-des-Victoires, 75002, Paris");
    const none = event({ latitude: null, longitude: null, venueName: null, addressLine: null, postalCode: null, city: null });
    assert.deepEqual(directionLinks(none), []);
  });

  it("encode l'adresse : un & ou un # ne casse pas l'URL", () => {
    const url = new URL(directionsUrl("Bar & Co #2, Paris", { mode: "transit" }));
    assert.equal(url.searchParams.get("destination"), "Bar & Co #2, Paris");
    assert.equal(url.searchParams.get("travelmode"), "transit");
  });
});

function viewStub() {
  return {
    isReady: true, event: null, links: [], origin: null, schoolName: null, locating: null,
    handlers: { onRetry: () => {}, onUseMyPosition: () => {} },
    bind(handlers) { this.handlers = handlers; },
    showLoading() {}, endLoading() {}, showNotFound() {}, showError() {},
    showEvent(e) { this.event = e; },
    showDirections(links, origin = "device", schoolName = null) { this.links = links; this.origin = origin; this.schoolName = schoolName; },
    showLocating(state) { this.locating = state; },
  };
}

/** Stub pour le SessionStore. */
function sessionStoreStub(user = null) {
  return { user, session: user ? { user } : null };
}

describe("section Y aller du detail", () => {
  const start = async ({ dto = eventDto(), getPosition = async () => ({ lat: 48.85, lng: 2.33 }), sessionStore = sessionStoreStub() } = {}) => {
    const view = viewStub();
    const controller = new EventDetailController({ view, loadEvent: async () => event(dto), getPosition, sessionStore });
    await controller.start({ id: "1" });
    return { view, controller };
  };

  it("affiche les itineraires Google Maps de l'evenement (visiteur)", async () => {
    const { view } = await start();
    assert.equal(view.links.length, 4);
    assert.equal(view.origin, "device");
  });

  it("part de l'ecole de l'utilisateur connecte si elle a des coordonnees", async () => {
    const user = { id: "u1", firstName: "Test", role: "participant", creatorStatus: "none", school: { id: 1, shortName: "ISEP", position: { lat: 48.8243, lng: 2.281 } } };
    const { view } = await start({ sessionStore: sessionStoreStub(user) });
    assert.equal(view.origin, "school");
    assert.equal(view.schoolName, "ISEP");
    assert.equal(new URL(view.links[0].url).searchParams.get("origin"), "48.8243,2.281");
  });

  it("sans ecole ou sans coordonnees, reste en mode device", async () => {
    const noSchool = { id: "u1", firstName: "Test", role: "participant", creatorStatus: "none", school: null };
    const { view: view1 } = await start({ sessionStore: sessionStoreStub(noSchool) });
    assert.equal(view1.origin, "device");

    const noCoords = { id: "u1", firstName: "Test", role: "participant", creatorStatus: "none", school: { id: 1, shortName: "ISEP", position: null } };
    const { view: view2 } = await start({ sessionStore: sessionStoreStub(noCoords) });
    assert.equal(view2.origin, "device");
  });

  it("part de la position de l'utilisateur seulement s'il le demande", async () => {
    let asked = 0;
    const { view } = await start({ getPosition: async () => { asked++; return { lat: 48.85, lng: 2.33 }; } });
    assert.equal(asked, 0, "pas de geolocalisation au chargement");

    await view.handlers.onUseMyPosition();
    assert.equal(asked, 1);
    assert.equal(view.origin, "located");
    assert.equal(new URL(view.links[0].url).searchParams.get("origin"), "48.85,2.33");
    assert.equal(view.locating, null);
  });

  it("position refusee : itineraire inchange et message", async () => {
    const { view } = await start({ getPosition: async () => { throw { code: "denied" }; } });
    await view.handlers.onUseMyPosition();
    assert.equal(view.locating, "failed");
    assert.equal(view.origin, "device");
    assert.equal(new URL(view.links[0].url).searchParams.has("origin"), false);
  });
});
