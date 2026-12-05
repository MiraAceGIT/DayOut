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
    handlers: /** @type {any} */ ({}), mode: "", origin: "", schoolName: /** @type {string|null} */ (null), link: /** @type {string|null} */ (null),
    locating: /** @type {string|null} */ (null), route: /** @type {any} */ (null), error: /** @type {string|null} */ (null), calls: /** @type {string[]} */ ([]),
    bindRoutePlanner(handlers) { this.handlers = handlers; },
    showTravelMode(mode) { this.mode = mode; },
    showOrigin(kind, schoolName = null) { this.origin = kind; this.schoolName = schoolName; },
    showDirectionsLink(url) { this.link = url; },
    showLocating(state) { this.locating = state; },
    showRouteLoading() { this.calls.push("loading"); },
    showRoute(route) { this.route = route; this.error = null; this.calls.push(`route:${route.mode}`); },
    showRouteError(kind) { this.error = kind; this.calls.push(`error:${kind}`); },
  };
}

const school = { id: "s1", shortName: "ISEP", position: { lat: 48.8243, lng: 2.281 } };
const user = (s = school) => ({ id: "u1", firstName: "Test", role: "participant", creatorStatus: "none", school: s });

/** @param {{ user?: any, getPosition?: () => Promise<any>, loadRoute?: (...args: any[]) => Promise<any>, dto?: object }} [options] */
async function started({ user: sessionUser = null, getPosition = async () => ({ lat: 48.85, lng: 2.33 }),
  loadRoute = async (_id, mode) => toRoute(mode === "transit" ? transitDto() : { ...cyclingDto(), mode }), dto = {} } = {}) {
  const view = viewStub();
  /** @type {unknown[][]} */
  const requests = [];
  let located = 0;
  const planner = new RoutePlannerController({
    view: /** @type {any} */ (view),
    sessionStore: /** @type {any} */ ({ user: sessionUser }),
    getPosition: /** @type {any} */ (async () => { located++; return getPosition(); }),
    loadRoute: /** @type {any} */ (async (...args) => { requests.push(args.slice(0, 3)); return loadRoute(...args); }),
  });
  planner.bind();
  await planner.show(event(dto));
  return { view, planner, requests, located: () => located };
}

describe("bloc Y aller", () => {
  it("visiteur : ne lit pas la position au chargement et demande un point de depart", async () => {
    const { view, requests, located } = await started();
    assert.equal(located(), 0, "pas de geolocalisation sans action de l'utilisateur");
    assert.deepEqual(requests, []);
    assert.deepEqual([view.mode, view.origin, view.error], ["transit", "none", "noOrigin"]);
    assert.equal(new URL(/** @type {string} */ (view.link)).searchParams.has("origin"), false);
  });

  it("connecte : part de l'ecole et calcule en transports", async () => {
    const { view, requests } = await started({ user: user() });
    assert.deepEqual([view.origin, view.schoolName], ["school", "ISEP"]);
    assert.deepEqual(requests, [["1", "transit", school.position]]);
    assert.deepEqual(view.calls, ["loading", "route:transit"]);
    assert.equal(new URL(/** @type {string} */ (view.link)).searchParams.get("origin"), "48.8243,2.281");
  });

  it("ecole sans coordonnees : comme un visiteur", async () => {
    const { view, requests } = await started({ user: user({ ...school, position: null }) });
    assert.deepEqual([view.origin, requests.length], ["none", 0]);
  });

  it("utilise la position seulement sur demande, puis recalcule", async () => {
    const { view, requests, located } = await started();
    await view.handlers.onUseMyPosition();
    assert.equal(located(), 1);
    assert.deepEqual([view.origin, view.locating], ["located", null]);
    assert.deepEqual(requests, [["1", "transit", { lat: 48.85, lng: 2.33 }]]);
    assert.equal(new URL(/** @type {string} */ (view.link)).searchParams.get("origin"), "48.85,2.33");
  });

  it("position refusee : message, depart inchange", async () => {
    const { view, requests } = await started({ getPosition: async () => { throw { code: "denied" }; } });
    await view.handlers.onUseMyPosition();
    assert.deepEqual([view.locating, view.origin, requests.length], ["failed", "none", 0]);
  });

  it("change de mode : recalcule et met a jour le lien Google Maps", async () => {
    const { view, requests } = await started({ user: user() });
    await view.handlers.onTravelModeChange("cycling");
    await view.handlers.onTravelModeChange("cycling");
    await view.handlers.onTravelModeChange("driving");
    assert.deepEqual(requests.map((r) => r[1]), ["transit", "cycling", "driving"]);
    assert.equal(view.mode, "driving");
    assert.equal(view.route.mode, "driving");
    assert.equal(new URL(/** @type {string} */ (view.link)).searchParams.get("travelmode"), "driving");
  });

  it("lieu sans coordonnees : pas d'appel, seulement le lien Google Maps", async () => {
    const { view, requests } = await started({ user: user(), dto: { latitude: null, longitude: null } });
    assert.deepEqual([requests.length, view.error], [0, "noLocation"]);
    assert.ok(view.link);
  });

  it("traduit les erreurs de l'API en messages", async () => {
    const { view } = await started({ user: user(), loadRoute: async () => { throw new ApiError("x", { status: 503, code: "ROUTE_UNAVAILABLE" }); } });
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
