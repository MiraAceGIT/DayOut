import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { toRoute } from "../../src/model/route/routeMapper.js";
import { event } from "../fixtures.js";
import { cyclingDto, transitDto } from "./fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { RoutePlannerController, routeErrorKind } = await import("../../src/controller/event/RoutePlannerController.js");
const { ApiError } = await import("../../src/core/api.js");
delete globalThis.window;

function viewStub() {
  return {
    handlers: /** @type {any} */ ({}), mode: "", origin: "", label: /** @type {string|null} */ (null), link: /** @type {string|null} */ (null),
    locating: /** @type {string|null} */ (null), route: /** @type {any} */ (null), error: /** @type {string|null} */ (null), calls: /** @type {string[]} */ ([]),
    bindRoutePlanner(handlers) { this.handlers = handlers; },
    showTravelMode(mode) { this.mode = mode; },
    showOrigin(kind, label = null) { this.origin = kind; this.label = label; },
    showDirectionsLink(url) { this.link = url; },
    showLocating(state) { this.locating = state; },
    showRouteLoading() { this.calls.push("loading"); },
    showRoute(route) { this.route = route; this.error = null; this.calls.push(`route:${route.mode}`); },
    showRouteError(kind) { this.error = kind; this.calls.push(`error:${kind}`); },
  };
}

const school = { id: "s1", shortName: "ISEP", position: { lat: 48.8243, lng: 2.281 } };
const user = (s = school) => ({ id: "u1", firstName: "Test", role: "participant", creatorStatus: "none", school: s });
const here = { lat: 48.85, lng: 2.33 };
const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

/**
 * @param {{ user?: any, getPosition?: () => Promise<any>, canLocate?: boolean, address?: string|null,
 *   loadRoute?: (...args: any[]) => Promise<any>, dto?: object, session?: { origin: any } }} [options]
 */
async function started({ user: sessionUser = null, getPosition = async () => here, canLocate = true, address = "12 Rue de Rivoli 75004 Paris",
  loadRoute = async (_id, mode) => toRoute(mode === "transit" ? transitDto() : { ...cyclingDto(), mode }), dto = {}, session = { origin: null } } = {}) {
  const view = viewStub();
  /** @type {unknown[][]} */
  const requests = [];
  /** @type {unknown[]} */
  const named = [];
  let located = 0;
  const planner = new RoutePlannerController({
    view: /** @type {any} */ (view),
    sessionStore: /** @type {any} */ ({ user: sessionUser }),
    session,
    canLocate: async () => canLocate,
    getPosition: /** @type {any} */ (async () => { located++; return getPosition(); }),
    reverseGeocode: /** @type {any} */ (async (point) => { named.push(point); return address; }),
    loadRoute: /** @type {any} */ (async (...args) => { requests.push(args.slice(0, 3)); return loadRoute(...args); }),
  });
  planner.bind();
  await planner.show(event(dto));
  await settle();
  return { view, planner, requests, named, session, located: () => located };
}

describe("bloc Y aller", () => {
  it("part de la position de l'appareil et affiche son adresse", async () => {
    const { view, requests, session } = await started();
    assert.deepEqual([view.origin, view.label], ["device", "12 Rue de Rivoli 75004 Paris"]);
    assert.deepEqual(requests.at(-1), ["1", "transit", here]);
    assert.equal(session.origin.label, "12 Rue de Rivoli 75004 Paris", "gardee pour les autres pages");
    assert.equal(new URL(/** @type {string} */ (view.link)).searchParams.get("origin"), "48.85,2.33");
  });

  it("connecte : l'ecole en attendant la position, puis la position une fois arrivee", async () => {
    /** @type {(value: any) => void} */
    let arrive = () => {};
    const { view, requests } = await started({ user: user(), getPosition: () => new Promise((resolve) => { arrive = resolve; }) });
    assert.deepEqual([view.origin, view.label, view.locating], ["school", "ISEP", "locating"]);
    assert.deepEqual(requests, [["1", "transit", school.position]]);

    arrive(here);
    await settle();
    assert.deepEqual([view.origin, view.label, view.locating], ["device", "12 Rue de Rivoli 75004 Paris", null]);
    assert.deepEqual(requests.at(-1), ["1", "transit", here]);
  });

  it("reprend le point deja choisi sur l'accueil, sans relancer la geolocalisation", async () => {
    const chosen = { lat: 48.876, lng: 2.325, label: "Gare Saint-Lazare, 75008 Paris", source: "address" };
    const { view, requests, located, named } = await started({ user: user(), session: { origin: chosen } });
    assert.deepEqual([view.origin, view.label, located(), named.length], ["point", "Gare Saint-Lazare, 75008 Paris", 0, 0]);
    assert.deepEqual(requests, [["1", "transit", { lat: 48.876, lng: 2.325 }]]);
  });

  it("geolocalisation refusee : l'ecole reste, sans demande ni message d'erreur", async () => {
    const { view, requests, located } = await started({ user: user(), canLocate: false });
    assert.deepEqual([view.origin, view.locating, located()], ["school", null, 0]);
    assert.deepEqual(requests, [["1", "transit", school.position]]);
  });

  it("visiteur sans position : invitation, puis position sur demande", async () => {
    let fail = true;
    const { view, requests } = await started({ getPosition: async () => { if (fail) throw { code: "timeout" }; return here; } });
    assert.deepEqual([view.origin, view.error, view.locating, requests.length], ["none", "noOrigin", null, 0], "echec automatique silencieux");

    fail = false;
    await view.handlers.onUseMyPosition();
    await settle();
    assert.deepEqual([view.origin, view.label], ["device", "12 Rue de Rivoli 75004 Paris"]);
    assert.deepEqual(requests, [["1", "transit", here]]);
  });

  it("position refusee au clic : message, depart inchange", async () => {
    const { view } = await started({ user: user(), canLocate: false, getPosition: async () => { throw { code: "denied" }; } });
    await view.handlers.onUseMyPosition();
    assert.deepEqual([view.locating, view.origin], ["failed", "school"]);
  });

  it("sans adresse trouvee, garde « ta position »", async () => {
    const { view } = await started({ address: null });
    assert.deepEqual([view.origin, view.label], ["device", null]);
  });

  it("change de mode : recalcule et met a jour le lien Google Maps", async () => {
    const { view, requests } = await started({ user: user(), canLocate: false });
    await view.handlers.onTravelModeChange("cycling");
    await view.handlers.onTravelModeChange("cycling");
    await view.handlers.onTravelModeChange("driving");
    assert.deepEqual(requests.map((r) => r[1]), ["transit", "cycling", "driving"]);
    assert.equal(view.mode, "driving");
    assert.equal(view.route.mode, "driving");
    assert.equal(new URL(/** @type {string} */ (view.link)).searchParams.get("travelmode"), "driving");
  });

  it("lieu sans coordonnees : pas d'appel, seulement le lien Google Maps", async () => {
    const { view, requests } = await started({ user: user(), canLocate: false, dto: { latitude: null, longitude: null } });
    assert.deepEqual([requests.length, view.error], [0, "noLocation"]);
    assert.ok(view.link);
  });

  it("traduit les erreurs de l'API en messages", async () => {
    const { view } = await started({ user: user(), canLocate: false, loadRoute: async () => { throw new ApiError("x", { status: 503, code: "ROUTE_UNAVAILABLE" }); } });
    assert.equal(view.error, "unavailable");
    assert.equal(routeErrorKind(new ApiError("x", { status: 404, code: "ROUTE_NOT_FOUND" })), "notFound");
    assert.equal(routeErrorKind(new ApiError("x", { status: 422, code: "EVENT_LOCATION_MISSING" })), "noLocation");
    assert.equal(routeErrorKind(new ApiError("x", { type: "network" })), "unavailable");
    assert.equal(routeErrorKind(new ApiError("x", { status: 500 })), "failed");
    assert.equal(routeErrorKind(new Error("x")), "failed");
  });

  it("une reponse lente d'un ancien mode n'ecrase pas le mode courant", async () => {
    /** @type {(value: any) => void} */
    let releaseTransit = () => {};
    const view = viewStub();
    const planner = new RoutePlannerController({
      view: /** @type {any} */ (view),
      sessionStore: /** @type {any} */ ({ user: user() }),
      session: { origin: null },
      canLocate: async () => false,
      loadRoute: /** @type {any} */ (async (_id, mode) => mode === "transit"
        ? new Promise((resolve) => { releaseTransit = resolve; })
        : toRoute({ ...cyclingDto(), mode })),
    });
    planner.bind();
    const first = planner.show(event());
    await planner.changeMode("cycling");
    releaseTransit(toRoute(transitDto()));
    await first;
    assert.equal(view.route.mode, "cycling");
  });
});
