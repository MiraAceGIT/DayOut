import assert from "node:assert/strict";
import { beforeEach, describe, it } from "node:test";
import { event } from "./fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { HomeController, homeSession } = await import("../src/controller/HomeController.js");
const { ApiError } = await import("../src/core/api.js");
delete globalThis.window;

// Le point de la session est partage entre controleurs : chaque test repart de zero.
beforeEach(() => { homeSession.origin = null; });

/** @returns {{ view: any, map: any, searchBox: any }} */
function stubs() {
  const view = {
    isReady: true, error: null, loading: false,
    bind() {}, setOrigin() {}, setRadius() {}, renderCategoryFilters() {}, showResults() {}, showSuggestions() {},
    showLoading() { this.loading = true; this.error = null; },
    endLoading() { this.loading = false; },
    showError(message) { this.error = message; },
  };
  const map = { init() {}, destroy() {}, renderLegend() {}, showEvents() {} };
  const searchBox = { queries: [], setQuery(q) { this.queries.push(q); }, bindSubmit(onQuery) { this.submit = onQuery; } };
  return { view, map, searchBox };
}

describe("HomeController : recherche par mot-cle", () => {
  it("n'affiche pas d'erreur quand on quitte la carte pendant le chargement", async () => {
    const { view, map, searchBox } = stubs();
    const page = new AbortController();
    const loadEvents = ({ signal }) => new Promise((_, reject) => {
      signal.addEventListener("abort", () => reject(new ApiError("Requete annulee", { type: "abort" })));
    });
    const controller = new HomeController({ view, map, searchBox, loadEvents });

    const started = controller.start({ signal: page.signal });
    page.abort();
    await started;

    assert.equal(view.error, null);
    assert.equal(controller.state.status, "loading", "l'etat n'est pas passe en erreur");
  });

  it("transmet le mot-cle a l'API, ignore une recherche identique et vide la recherche", async () => {
    const { view, map, searchBox } = stubs();
    const calls = [];
    const loadEvents = async (options) => { calls.push(options.query); return [event({ id: 1 })]; };
    const controller = new HomeController({ view, map, searchBox, loadEvents });
    const params = [];
    await controller.start({ query: "  jazz ", setParam: (name, value) => params.push([name, value]) });
    await searchBox.submit("jazz");
    await searchBox.submit("rock");
    await searchBox.submit("");
    assert.deepEqual(calls, ["jazz", "rock", ""]);
    assert.deepEqual(params, [["q", "rock"], ["q", ""]], "l'adresse suit la recherche, par le routeur");
  });

  it("ne demarre qu'une fois", async () => {
    const { view, map, searchBox } = stubs();
    let loads = 0;
    const controller = new HomeController({ view, map, searchBox, loadEvents: async () => { loads += 1; return []; } });
    await controller.start();
    await controller.start();
    assert.equal(loads, 1);
  });

  it("ne garde que le resultat de la recherche la plus recente", async () => {
    const { view, map, searchBox } = stubs();
    const resolvers = [];
    const loadEvents = ({ signal }) => new Promise((resolve, reject) => {
      signal.addEventListener("abort", () => reject(new ApiError("Requete annulee", { type: "abort" })));
      resolvers.push(resolve);
    });
    const controller = new HomeController({ view, map, searchBox, loadEvents });

    const first = controller.start({ query: "a" });
    const second = controller.search("b");
    resolvers[1]([event({ id: 2 })]);
    await Promise.all([first, second]);

    assert.equal(view.error, null);
    assert.deepEqual(controller.state.events.map((e) => e.id), [2]);
    assert.equal(controller.state.keyword, "b");
  });
});

describe("HomeController : changer le point par adresse", () => {
  it("place le point sur l'adresse choisie, avec son libelle, et recharge les evenements", async () => {
    const { view, map, searchBox } = stubs();
    view.bind = function bind(handlers) { this.handlers = handlers; };
    view.origins = [];
    view.setOrigin = function setOrigin(point) { this.origins.push(point); };
    map.origins = [];
    map.setOrigin = function setOrigin(point) { this.origins.push(point); };
    map.clearMessage = () => {};
    let loads = 0;
    const controller = new HomeController({ view, map, searchBox, loadEvents: async () => { loads += 1; return []; } });
    await controller.start();
    const before = loads;

    view.handlers.onAddressChoose({ label: "40 Boulevard Haussmann 75009 Paris", lat: 48.873199, lng: 2.332434 });
    await new Promise((resolve) => setTimeout(resolve, 0));

    const expected = { lat: 48.873199, lng: 2.332434, label: "40 Boulevard Haussmann 75009 Paris", source: "address" };
    assert.deepEqual(view.origins.at(-1), expected);
    assert.deepEqual(map.origins.at(-1), expected);
    assert.equal(loads, before + 1);
  });
});

describe("HomeController : adresse d'un point sans libelle", () => {
  /** @param {(point: any, options: any) => Promise<string|null>} reverseGeocode */
  async function started(reverseGeocode) {
    const { view, searchBox } = stubs();
    /** @type {any} */
    const map = stubs().map;
    view.bind = function bind(handlers) { this.handlers = handlers; };
    view.origins = [];
    view.setOrigin = function setOrigin(point) { this.origins.push(point); };
    map.setOrigin = () => {};
    map.clearMessage = () => {};
    map.init = (options) => { map.handlers = options.handlers; };
    const controller = new HomeController({ view, map, searchBox, reverseGeocode, loadEvents: async () => [] });
    await controller.start();
    return { view, map, controller };
  }

  it("remplace les coordonnees d'un point glisse par l'adresse la plus proche", async () => {
    const { view, controller } = await started(async () => "77 Rue de Provence 75009 Paris");
    controller.applyOrigin({ lat: 48.8738, lng: 2.332, source: "map" });
    await new Promise((resolve) => setTimeout(resolve, 0));
    assert.equal(view.origins.at(-2).label, "");
    assert.equal(view.origins.at(-1).label, "77 Rue de Provence 75009 Paris");
    assert.equal(controller.state.criteria.origin.label, "77 Rue de Provence 75009 Paris");
  });

  it("n'envoie la position de l'appareil a l'IGN qu'apres un clic sur Me localiser", async () => {
    const asked = [];
    const { view, map, controller } = await started(async (point) => { asked.push(point); return "77 Rue de Provence 75009 Paris"; });
    controller.applyOrigin({ lat: 48.8738, lng: 2.332, source: "device" }); // geolocalisation automatique
    await new Promise((resolve) => setTimeout(resolve, 0));
    assert.equal(asked.length, 0);
    assert.equal(view.origins.at(-1).label, "");

    controller.origin.locate = async () => {}; // pas de vraie geolocalisation dans le test
    map.handlers.onLocate();
    controller.applyOrigin({ lat: 48.8738, lng: 2.332, source: "device" });
    await new Promise((resolve) => setTimeout(resolve, 0));
    assert.equal(asked.length, 1);
    assert.equal(view.origins.at(-1).label, "77 Rue de Provence 75009 Paris");
  });

  it("reprend le point de la session au retour sur la carte, sans relancer la geolocalisation", async () => {
    homeSession.origin = { lat: 48.87, lng: 2.33, label: "Gare Saint-Lazare, 75008 Paris", source: "address" };
    const { view, controller } = await started(async () => assert.fail("pas de geocodage attendu"));
    assert.equal(controller.state.criteria.origin.label, "Gare Saint-Lazare, 75008 Paris");
    assert.equal(view.origins.at(-1).label, "Gare Saint-Lazare, 75008 Paris");
  });

  it("ignore une adresse arrivee apres un autre choix de point", async () => {
    /** @type {(label: string) => void} */
    let resolve = () => {};
    const { view, controller } = await started(() => new Promise((done) => { resolve = done; }));
    controller.applyOrigin({ lat: 48.8738, lng: 2.332, source: "map" });
    controller.applyOrigin({ lat: 48.87, lng: 2.33, label: "Gare Saint-Lazare, 75008 Paris", source: "address" });
    resolve("77 Rue de Provence 75009 Paris");
    await new Promise((done) => setTimeout(done, 0));
    assert.equal(view.origins.at(-1).label, "Gare Saint-Lazare, 75008 Paris");
    assert.equal(controller.state.criteria.origin.label, "Gare Saint-Lazare, 75008 Paris");
  });
});
