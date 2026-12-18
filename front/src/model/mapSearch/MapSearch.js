import { categoriesIn } from "../category/category.js";
import { activeFilterCount, dayRange, emptyFilters } from "../event/eventFilterParams.js";
import { isPeriod, PERIODS } from "../event/eventFilters.js";
import { searchEvents } from "../event/eventSearch.js";
import { suggestEvents } from "../event/eventSuggestions.js";

/** @typedef {{ lat: number, lng: number, label?: string, source: string }} Origin */
/** @typedef {import("../event/event.js").Event} Event */
/** @typedef {import("../event/eventFilterParams.js").FilterState} FilterState */
/** @typedef {import("../event/eventFilters.js").Period} Period */
/**
 * Nombre de resultats si l'on activait chaque filtre, les autres restant tels quels.
 * @typedef {{ periods: Record<string, number>, free: number, available: number, categories: Record<string, number> }} FilterCounts
 */

/** @type {Origin} */
export const DEFAULT_ORIGIN = Object.freeze({ lat: 48.8455, lng: 2.3275, label: "ISEP – Notre-Dame-des-Champs", source: "default" });
export const DEFAULT_RADIUS_KM = 3;

const FLAGS = new Set(["free", "available"]);
export const MAP_SORTS = Object.freeze(["date", "distance"]);
const RADIUS_STEPS_KM = [5, 10, 20];

/** Rayon propose quand le cercle est vide ; null au maximum. @param {number} km */
export function widerRadiusKm(km) {
  return RADIUS_STEPS_KM.find((step) => step > km) ?? null;
}

export class MapSearch {
  /** @param {{ origin?: Origin, radiusKm?: number }} [options] */
  constructor({ origin = DEFAULT_ORIGIN, radiusKm = DEFAULT_RADIUS_KM } = {}) {
    this.status = "loading";
    /** @type {Event[]} */
    this.events = [];
    this.keyword = "";
    this.truncated = false;
    /** @type {string|null} */
    this.selectedId = null;
    this.criteria = {
      origin: { ...origin },
      radiusKm,
      ...emptyFilters(MAP_SORTS),
    };
  }

  get isReady() {
    return this.status === "ready";
  }

  /** @param {Event[]} events @param {{ limit: number, keyword?: string }} options */
  load(events, { limit, keyword = "" }) {
    this.events = events;
    this.keyword = keyword;
    this.truncated = events.length >= limit;
    this.status = "ready";
    const present = new Set(categoriesIn(events).map((c) => c.slug));
    this.criteria.categories = new Set([...this.criteria.categories].filter((slug) => present.has(slug)));
  }

  fail() {
    this.status = "error";
  }

  get categories() {
    return categoriesIn(this.events);
  }

  /** @param {number} km */
  setRadius(km) {
    this.criteria.radiusKm = km;
  }

  /** @param {string} name @param {unknown} on */
  setFlag(name, on) {
    if (FLAGS.has(name)) this.criteria[/** @type {"free" | "available"} */ (name)] = Boolean(on);
    else console.warn(`MapSearch: filtre inconnu "${name}" (ajouter sa cle a FLAGS).`);
  }

  /** @param {string | null} period une periode inconnue retire le filtre */
  setPeriod(period) {
    this.criteria.period = isPeriod(period) ? period : null;
    if (this.criteria.period) Object.assign(this.criteria, { startDate: null, endDate: null });
  }

  /** @param {string | null} start @param {string | null} end jours "AAAA-MM-JJ" */
  setDates(start, end) {
    Object.assign(this.criteria, dayRange(start, end), { period: null });
  }

  /** @param {string} sort */
  setSort(sort) {
    if (MAP_SORTS.includes(sort)) this.criteria.sort = sort;
  }

  /** @param {Partial<FilterState>} filters */
  setFilters(filters) {
    Object.assign(this.criteria, filters);
  }

  resetFilters() {
    this.criteria = { ...this.criteria, ...emptyFilters(MAP_SORTS), sort: this.criteria.sort };
  }

  /** @returns {FilterState} */
  get filters() {
    const { period, startDate, endDate, free, available, categories, sort } = this.criteria;
    return { period, startDate, endDate, free, available, categories, sort };
  }

  get activeFilters() {
    return activeFilterCount(this.filters);
  }

  /** @returns {FilterCounts} */
  filterCounts({ now = new Date() } = {}) {
    const count = (/** @type {Partial<FilterState>} */ change) => searchEvents(this.events, { ...this.criteria, ...change, now }).items.length;
    return {
      periods: Object.fromEntries(PERIODS.map((period) => [period, count({ period, startDate: null, endDate: null })])),
      free: count({ free: true }),
      available: count({ available: true }),
      categories: Object.fromEntries(this.categories.map(({ slug }) => [slug, count({ categories: new Set([slug]) })])),
    };
  }

  /** @param {string} slug @param {boolean} on */
  toggleCategory(slug, on) {
    const categories = new Set(this.criteria.categories);
    if (on) categories.add(slug);
    else categories.delete(slug);
    this.criteria.categories = categories;
  }

  /** @param {{ lat: number, lng: number, label?: string, source?: string }} point @returns {Origin} */
  setOrigin(point) {
    this.criteria.origin = { lat: point.lat, lng: point.lng, label: point.label ?? "", source: point.source ?? "map" };
    return this.criteria.origin;
  }

  /** @param {string|null} id */
  select(id) {
    this.selectedId = id;
  }

  results({ now = new Date() } = {}) {
    const result = searchEvents(this.events, { ...this.criteria, now });
    if (!result.items.some((item) => item.event.id === this.selectedId)) this.selectedId = null;
    return { ...result, loadedCap: this.truncated ? this.events.length : 0, keyword: this.keyword, total: this.events.length };
  }

  suggestions({ now = new Date() } = {}) {
    return suggestEvents(this.events, { now });
  }
}
