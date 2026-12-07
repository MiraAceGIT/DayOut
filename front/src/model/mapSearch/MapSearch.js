import { categoriesIn } from "../category/category.js";
import { searchEvents } from "../event/eventSearch.js";
import { suggestEvents } from "../event/eventSuggestions.js";

/** @typedef {{ lat: number, lng: number, label?: string, source: string }} Origin */
/** @typedef {import("../event/event.js").Event} Event */

/** @type {Origin} */
export const DEFAULT_ORIGIN = Object.freeze({ lat: 48.8455, lng: 2.3275, label: "ISEP – Notre-Dame-des-Champs", source: "default" });
export const DEFAULT_RADIUS_KM = 3;

const FLAGS = new Set(["weekend", "free", "available"]);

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
      weekend: false,
      free: false,
      available: false,
      categories: /** @type {Set<string>} */ (new Set()),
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
    if (FLAGS.has(name)) this.criteria[/** @type {"weekend" | "free" | "available"} */ (name)] = Boolean(on);
    else console.warn(`MapSearch: filtre inconnu "${name}" (ajouter sa cle a FLAGS).`);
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
