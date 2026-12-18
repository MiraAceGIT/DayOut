import { MAX_PAGE_LIMIT } from "../core/apiLimits.js";
import { isApiError, messageFor } from "../core/errors.js";
import { currentPosition, geolocationNotDenied } from "../core/geolocation.js";
import { COVERAGE_AREA } from "../model/address/coverageArea.js";
import { originSession } from "../model/address/originSession.js";
import { cleanKeyword } from "../model/common/keyword.js";
import { normalizePageLimit } from "../model/common/pageQueryMapper.js";
import { reverseGeocode as reverseGeocodeIgn, searchAddresses as searchAddressesInArea } from "../model/address/addressService.js";
import { fetchUpcomingEvents } from "../model/event/eventService.js";
import { filtersFromParams, filtersToParams } from "../model/event/eventFilterParams.js";
import { MAP_SORTS, MapSearch, widerRadiusKm } from "../model/mapSearch/MapSearch.js";
import { LatestTask } from "../shared/LatestTask.js";
import { AddressLookup } from "./AddressLookup.js";
import { OriginPicker } from "./OriginPicker.js";

const RADIUS_RELOAD_DELAY_MS = 220;

/** @typedef {import("../view/home/HomeView.js").HomeView} HomeView */
/** @typedef {import("../view/home/map/MapView.js").MapView} MapView */
/** @typedef {import("../view/components/searchBox/searchBox.js").SearchBox} SearchBox */

export class HomeController {
  /**
   * @param {{ view: HomeView, map: MapView, searchBox: SearchBox, state?: MapSearch,
   *   loadEvents?: typeof fetchUpcomingEvents, getPosition?: typeof currentPosition,
   *   searchAddresses?: typeof searchAddressesInArea, reverseGeocode?: typeof reverseGeocodeIgn, limit?: number,
   *   session?: typeof originSession, radiusReloadDelayMs?: number }} options
   */
  constructor({
    view,
    map,
    searchBox,
    state = new MapSearch(),
    loadEvents = fetchUpcomingEvents,
    getPosition = currentPosition,
    searchAddresses = searchAddressesInArea,
    reverseGeocode = reverseGeocodeIgn,
    limit = MAX_PAGE_LIMIT,
    session = originSession,
    radiusReloadDelayMs = RADIUS_RELOAD_DELAY_MS,
  }) {
    this.view = view;
    this.map = map;
    this.searchBox = searchBox;
    this.state = state;
    this.loadEvents = loadEvents;
    this.limit = normalizePageLimit(limit);
    this.radiusReloadDelayMs = radiusReloadDelayMs;
    this.searches = new LatestTask();
    this.reverseGeocode = reverseGeocode;
    this.session = session;
    this.namings = new LatestTask();
    this.origin = new OriginPicker({ map, getPosition, onOrigin: (point) => this.applyOrigin(point) });
    this.addresses = new AddressLookup({
      search: searchAddresses,
      onResults: (items, text) => this.view.showAddressSuggestions(items, text),
      onError: () => this.view.showAddressError(),
    });
    this.keyword = "";
    this.started = false;
    /** @type {ReturnType<typeof setTimeout>|null} */
    this.reloadTimer = null;
    /** @type {(name: string, value: string) => void} */
    this.setParam = () => {};
  }

  /** @param {{ query?: string, params?: URLSearchParams, signal?: AbortSignal,
   *   setParam?: (name: string, value: string) => void }} [options] */
  async start({ query = "", params, signal, setParam = () => {} } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.setParam = setParam;
    this.keyword = cleanKeyword(query);
    if (params) this.state.setFilters(filtersFromParams(params, MAP_SORTS));
    const remembered = this.session.origin;
    if (remembered) this.state.setOrigin(remembered);
    const { origin, radiusKm } = this.state.criteria;

    this.view.bind({
      onRadius: (km) => this.setRadius(km),
      onFilter: (name, on) => this.setFlag(name, on),
      onPeriod: (period) => this.changeFilters(() => this.state.setPeriod(period)),
      onDates: (start, end) => this.changeFilters(() => this.state.setDates(start, end)),
      onSort: (sort) => this.changeFilters(() => this.state.setSort(sort)),
      onResetFilters: () => this.changeFilters(() => this.state.resetFilters()),
      onCategory: (slug, on) => this.toggleCategory(slug, on),
      onSelect: (id) => this.select(id, { from: "list" }),
      onAddressInput: (text) => this.addresses.input(text, this.state.criteria.origin),
      onAddressChoose: (item) => this.origin.pick({ lat: item.lat, lng: item.lng, label: item.label, source: "address" }),
      onAddressCancel: () => this.addresses.cancel(),
    }, signal);
    this.searchBox.bindSubmit((q) => this.search(q), { signal });
    const mapReady = this.map.init({
      origin,
      radiusKm,
      area: COVERAGE_AREA,
      signal,
      handlers: {
        onPick: (point) => this.origin.pick(point),
        onSelect: (id) => this.select(id, { from: "map" }),
        onLocate: () => this.origin.locate(),
      },
    });
    void Promise.resolve(mapReady).then(() => {
      if (!signal?.aborted) this.syncMap();
    });
    signal?.addEventListener("abort", () => {
      this.origin.cancel();
      this.addresses.cancel();
      this.namings.cancel();
      this.searches.cancel();
      this.cancelPendingReload();
      this.map.destroy();
    });
    this.searchBox.setQuery(this.keyword);
    this.view.setOrigin(origin);
    this.view.setRadius(radiusKm);

    await this.load();
    if (!remembered) void this.maybeAutoLocate();
  }

  async maybeAutoLocate() {
    if (await geolocationNotDenied()) this.origin.locate();
  }

  async load() {
    this.cancelPendingReload();
    const search = this.searches.start();
    const keyword = this.keyword;
    const { origin, radiusKm } = this.state.criteria;

    this.view.showLoading();
    try {
      const events = await this.loadEvents({
        limit: this.limit, query: keyword, origin, radiusKm, signal: search.signal,
      });
      if (!search.isCurrent()) return;
      this.state.load(events, { limit: this.limit, keyword });
      const { categories } = this.state;
      this.view.renderCategoryFilters(categories, this.state.criteria.categories);
      this.map.renderLegend(categories);
      this.render();
    } catch (err) {
      if (!search.isCurrent()) return;
      if (!isApiError(err)) console.error(err);
      this.state.fail();
      this.view.showError(messageFor(err));
    } finally {
      if (search.isCurrent()) this.view.endLoading();
    }
  }

  syncMap() {
    if (!this.map.isAvailable) return;
    this.map.setOrigin(this.state.criteria.origin, this.state.criteria.radiusKm);
    if (this.state.isReady) this.map.showEvents(this.state.results().items, this.state.selectedId);
  }

  render() {
    if (!this.state.isReady) return;
    const result = this.state.results();
    const activeFilters = this.state.activeFilters;
    this.view.showResults(result, this.state.selectedId);
    this.view.showFilters(this.state.filters, this.state.filterCounts(), activeFilters);
    this.view.showEmpty({
      shown: result.items.length === 0, activeFilters, widerRadiusKm: widerRadiusKm(this.state.criteria.radiusKm),
    });
    this.view.showSuggestions(this.state.suggestions());
    this.map.showEvents(result.items, this.state.selectedId);
  }

  /** @param {string} query */
  search(query) {
    const keyword = cleanKeyword(query);
    if (keyword === this.keyword && this.state.isReady) return Promise.resolve();
    this.keyword = keyword;
    this.setParam("q", keyword);
    return this.load();
  }

  /** @param {number} km */
  setRadius(km) {
    this.state.setRadius(km);
    this.view.setRadius(km);
    this.map.setRadius(km);
    this.render();
    this.scheduleReload();
  }

  scheduleReload() {
    this.cancelPendingReload();
    const delay = Math.max(0, this.radiusReloadDelayMs);
    if (delay === 0) {
      void this.load();
      return;
    }
    this.reloadTimer = setTimeout(() => {
      this.reloadTimer = null;
      void this.load();
    }, delay);
  }

  cancelPendingReload() {
    if (this.reloadTimer !== null) {
      clearTimeout(this.reloadTimer);
      this.reloadTimer = null;
    }
  }

  /** @param {() => void} change */
  changeFilters(change) {
    change();
    this.render();
    for (const [name, value] of filtersToParams(this.state.filters, MAP_SORTS)) this.setParam(name, value);
  }

  /** @param {string} name @param {boolean} on */
  setFlag(name, on) {
    this.changeFilters(() => this.state.setFlag(name, on));
  }

  /** @param {string} slug @param {boolean} on */
  toggleCategory(slug, on) {
    this.changeFilters(() => this.state.toggleCategory(slug, on));
  }

  /** @param {string} id @param {{ from: string }} options */
  select(id, { from }) {
    this.state.select(id);
    this.view.markSelected(id, { scroll: from === "map" });
    this.map.select(id, { openPopup: true });
  }

  /** @param {{ lat: number, lng: number, label?: string, source?: string }} point */
  applyOrigin(point) {
    const origin = this.state.setOrigin(point);
    this.session.origin = origin;
    this.view.setOrigin(origin);
    this.map.setOrigin(origin, this.state.criteria.radiusKm);
    this.render();
    void this.load();
    if (origin.label) this.namings.cancel();
    else void this.nameOrigin(origin);
  }

  /** @param {import("../model/mapSearch/MapSearch.js").Origin} origin */
  async nameOrigin(origin) {
    const task = this.namings.start();
    const label = await this.reverseGeocode(origin, { signal: task.signal }).catch(() => null);
    if (!label || !task.isCurrent() || this.state.criteria.origin !== origin) return;
    const named = this.state.setOrigin({ ...origin, label });
    this.session.origin = named;
    this.view.setOrigin(named);
  }
}
