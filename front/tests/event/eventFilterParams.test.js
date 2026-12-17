import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { event } from "../fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { activeFilterCount, emptyFilters, filtersFromParams, filtersToParams } = await import("../../src/model/event/eventFilterParams.js");
const { dateRangeOf, periodRange } = await import("../../src/model/event/eventFilters.js");
const { LIST_SORTS, toEventQuery } = await import("../../src/model/event/eventRequestMapper.js");
const { searchEvents } = await import("../../src/model/event/eventSearch.js");
const { MAP_SORTS, MapSearch, widerRadiusKm } = await import("../../src/model/mapSearch/MapSearch.js");
const { EventsController } = await import("../../src/controller/event/EventsController.js");
const { paginationStatus } = await import("../../src/view/event/eventsMessages.js");
delete globalThis.window;

const NOW = new Date(2026, 11, 17, 15);

describe("filtres : periodes", () => {
  it("couvre des jours entiers a partir d'aujourd'hui", () => {
    const today = new Date(2026, 11, 17);
    assert.deepEqual(periodRange("today", NOW), { start: today, end: new Date(2026, 11, 18) });
    assert.deepEqual(periodRange("week", NOW), { start: today, end: new Date(2026, 11, 24) });
    assert.deepEqual(periodRange("month", NOW), { start: today, end: new Date(2027, 0, 16) });
    assert.deepEqual(periodRange("weekend", NOW), { start: new Date(2026, 11, 19), end: new Date(2026, 11, 21) });
  });
});

describe("filtres : adresse de la page", () => {
  it("relit l'adresse en ignorant les valeurs inconnues", () => {
    const params = new URLSearchParams("period=week&free=1&available=0&categories=soiree,Mal%20forme,sport&sort=price");
    assert.deepEqual(filtersFromParams(params, LIST_SORTS), {
      period: "week", startDate: null, endDate: null, free: true, available: false, categories: new Set(["soiree", "sport"]), sort: "price",
    });
    assert.deepEqual(filtersFromParams(new URLSearchParams("period=demain&sort=hasard"), LIST_SORTS), emptyFilters(LIST_SORTS));
  });

  it("ecrit chaque cle, vide pour la retirer, et ne compte pas le tri comme un filtre", () => {
    const filters = { ...emptyFilters(LIST_SORTS), free: true, categories: new Set(["sport"]) };
    assert.deepEqual(filtersToParams(filters, LIST_SORTS),
      [["period", ""], ["start", ""], ["end", ""], ["free", "1"], ["available", ""], ["categories", "sport"], ["sort", ""]]);
    assert.equal(activeFilterCount({ ...filters, sort: "price" }), 2);
  });
});

describe("filtres : plage de dates", () => {
  it("relit une plage valide, remet des bornes inversees dans l'ordre et ignore un jour inexistant", () => {
    const read = (query) => {
      const { period, startDate, endDate } = filtersFromParams(new URLSearchParams(query), LIST_SORTS);
      return { period, startDate, endDate };
    };
    assert.deepEqual(read("start=2026-12-20&end=2026-12-24"), { period: null, startDate: "2026-12-20", endDate: "2026-12-24" });
    assert.deepEqual(read("start=2026-12-24&end=2026-12-20"), { period: null, startDate: "2026-12-20", endDate: "2026-12-24" });
    assert.deepEqual(read("start=2026-02-30&end=2026-12-24"), { period: null, startDate: null, endDate: "2026-12-24" });
    assert.deepEqual(read("period=week&start=2026-12-20"), { period: "week", startDate: null, endDate: null }, "la periode passe avant");
  });

  it("inclut le dernier jour et laisse ouverte une borne absente", () => {
    assert.deepEqual(dateRangeOf({ startDate: "2026-12-20", endDate: "2026-12-24" }),
      { start: new Date(2026, 11, 20), end: new Date(2026, 11, 25) });
    assert.deepEqual(dateRangeOf({ startDate: null, endDate: "2026-12-24" }), { start: null, end: new Date(2026, 11, 25) });
    assert.equal(dateRangeOf({ startDate: null, endDate: null }), null);
    const query = toEventQuery({ filters: { ...emptyFilters(LIST_SORTS), startDate: "2026-12-20" } });
    assert.deepEqual([query.get("startFrom"), query.has("startTo")], [new Date(2026, 11, 20).toISOString(), false]);
    assert.equal(activeFilterCount({ ...emptyFilters(LIST_SORTS), startDate: "2026-12-20", endDate: "2026-12-24" }), 1);
  });

  it("sur la carte, choisir des dates retire la periode, et inversement", () => {
    const state = new MapSearch();
    state.setPeriod("week");
    state.setDates("2026-12-28", null);
    assert.deepEqual([state.criteria.period, state.criteria.startDate], [null, "2026-12-28"]);
    state.setPeriod("today");
    assert.deepEqual([state.criteria.period, state.criteria.startDate], ["today", null]);
  });
});

describe("filtres : requete de la liste", () => {
  it("traduit periode, prix, places, categories et tri en parametres de l'API", () => {
    const query = toEventQuery({
      filters: { ...emptyFilters(LIST_SORTS), period: "today", free: true, available: true, categories: new Set(["soiree", "sport"]), sort: "recent" },
      now: NOW,
    });
    assert.equal(query.get("startFrom"), new Date(2026, 11, 17).toISOString());
    assert.equal(query.get("startTo"), new Date(2026, 11, 18).toISOString());
    assert.deepEqual([query.get("isFree"), query.get("available"), query.get("categories")], ["true", "true", "soiree,sport"]);
    assert.deepEqual([query.get("sortBy"), query.get("sortDir")], ["createdAt", "desc"]);
    const plain = toEventQuery({ filters: emptyFilters(LIST_SORTS) });
    assert.deepEqual(["startFrom", "isFree", "available", "categories", "sortBy"].map((key) => plain.has(key)), [false, false, false, false, false]);
  });
});

describe("filtres : carte", () => {
  const ORIGIN = { lat: 48.8455, lng: 2.3275 };
  const near = event({ id: 1, startAt: "2026-12-30T20:00:00Z", endAt: "2026-12-30T23:00:00Z", isPaid: true });
  const far = event({ id: 2, startAt: "2026-12-18T20:00:00Z", endAt: "2026-12-18T23:00:00Z", latitude: 48.87, longitude: 2.36, isPaid: false });

  it("trie par distance, les plus proches d'abord", () => {
    const ids = (sort) => searchEvents([near, far], { origin: ORIGIN, radiusKm: 20, sort, now: NOW }).items.map((i) => i.event.id);
    assert.deepEqual(ids("date"), [2, 1]);
    assert.deepEqual(ids("distance"), [1, 2]);
  });

  it("compte les resultats de chaque filtre et efface les filtres sans toucher au tri", () => {
    const state = new MapSearch({ radiusKm: 20 });
    state.load([near, far], { limit: 100 });
    state.setSort("distance");
    state.setFlag("free", true);
    state.setPeriod("demain");
    assert.equal(state.criteria.period, null);
    const counts = state.filterCounts({ now: NOW });
    assert.equal(counts.free, 1);
    assert.equal(counts.periods.week, 1, "7 jours ET gratuit");
    assert.equal(state.activeFilters, 1);
    state.resetFilters();
    assert.deepEqual([state.activeFilters, state.criteria.sort, state.criteria.radiusKm], [0, "distance", 20]);
    assert.equal(MAP_SORTS[0], "date");
  });

  it("propose un rayon plus large, jusqu'au maximum", () => {
    assert.deepEqual([widerRadiusKm(3), widerRadiusKm(5), widerRadiusKm(12), widerRadiusKm(20)], [5, 10, 20, null]);
  });
});

describe("filtres : page des evenements", () => {
  function viewStub() {
    return {
      isReady: true, items: [], cleared: 0,
      bind(handlers) { this.handlers = handlers; },
      showLoading() {}, endLoading() {}, showError() {},
      appendEvents(items) { this.items.push(...items); },
      showPagination(value) { this.pagination = value; },
      clear() { this.items = []; this.cleared += 1; },
      showFilters(filters, keyword, active) { this.shown = { filters, keyword, active }; },
      renderCategories(categories) { this.categories = categories; },
    };
  }

  it("part des filtres de l'adresse, recharge depuis le debut a chaque changement et met l'adresse a jour", async () => {
    const view = viewStub();
    const calls = [];
    const params = [];
    const controller = new EventsController({
      view, loadCategories: async () => [{ slug: "sport", label: "Sport" }],
      loadEvents: async (options) => {
        calls.push(options);
        return { items: [event({ id: calls.length })], offset: options.offset, limit: 20, hasMore: false, total: 1 };
      },
    });
    await controller.start({ params: new URLSearchParams("free=1&q=jazz"), setParam: (name, value) => params.push([name, value]) });
    assert.deepEqual([calls[0].filters.free, calls[0].query], [true, "jazz"]);
    assert.deepEqual([view.shown.active, view.pagination.filtered], [2, true]);

    await view.handlers.onPeriod("weekend");
    assert.deepEqual([calls[1].offset, calls[1].filters.period, calls[1].filters.free], [0, "weekend", true]);
    assert.deepEqual(params.filter(([, value]) => value), [["period", "weekend"], ["free", "1"], ["q", "jazz"]]);
    assert.equal(view.items.length, 1, "la liste repart de zero");

    view.handlers.onReset();
    await new Promise((resolve) => setImmediate(resolve));
    assert.deepEqual([calls[2].filters.period, calls[2].filters.free, calls[2].query], [null, false, ""]);
    assert.equal(view.shown.active, 0);
  });

  it("annule la recherche en cours quand un filtre change", async () => {
    const view = viewStub();
    const signals = [];
    const controller = new EventsController({
      view, loadCategories: async () => [],
      loadEvents: (options) => {
        signals.push(options.signal);
        return signals.length === 1 ? new Promise(() => {}) : Promise.resolve({ items: [], offset: 0, limit: 20, hasMore: false, total: 0 });
      },
    });
    void controller.start();
    await view.handlers.onFilter("available", true);
    assert.equal(signals[0].aborted, true);
    assert.equal(view.pagination.total, 0);
  });

  it("annonce le total de l'API, avec ou sans recherche", () => {
    assert.equal(paginationStatus(20, { hasMore: true, total: 42 }), "42 événements à venir · 20 affichés.");
    assert.equal(paginationStatus(3, { hasMore: false, total: 3, filtered: true }), "3 événements correspondent à ta recherche.");
    assert.equal(paginationStatus(0, { hasMore: false, total: 0, filtered: true }), "Aucun événement ne correspond à ta recherche.");
  });
});
