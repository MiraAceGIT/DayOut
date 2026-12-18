import { isPeriod, parseDay } from "./eventFilters.js";

/** @typedef {import("./eventFilters.js").Period} Period */
/**
 * Une periode et une plage de jours s'excluent : choisir l'une efface l'autre.
 * @typedef {{ period: Period | null, startDate: string | null, endDate: string | null, free: boolean, available: boolean,
 *   categories: Set<string>, sort: string }} FilterState
 */

const SLUG = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;

/** Le premier tri de la liste est celui par defaut. @param {readonly string[]} sorts @returns {FilterState} */
export function emptyFilters(sorts) {
  return { period: null, startDate: null, endDate: null, free: false, available: false, categories: new Set(), sort: sorts[0] };
}

/** @param {URLSearchParams} params @param {readonly string[]} sorts @returns {FilterState} */
export function filtersFromParams(params, sorts) {
  const period = params.get("period");
  const sort = params.get("sort");
  const dates = isPeriod(period) ? { startDate: null, endDate: null } : dayRange(params.get("start"), params.get("end"));
  return {
    period: isPeriod(period) ? period : null,
    ...dates,
    free: params.get("free") === "1",
    available: params.get("available") === "1",
    categories: new Set((params.get("categories") ?? "").split(",").filter((slug) => SLUG.test(slug))),
    sort: sort && sorts.includes(sort) ? sort : sorts[0],
  };
}

/** Une paire [cle, valeur] par cle de l'adresse ; une valeur vide retire la cle. @param {FilterState} filters @param {readonly string[]} sorts */
export function filtersToParams(filters, sorts) {
  return [
    ["period", filters.period ?? ""],
    ["start", filters.startDate ?? ""],
    ["end", filters.endDate ?? ""],
    ["free", filters.free ? "1" : ""],
    ["available", filters.available ? "1" : ""],
    ["categories", [...filters.categories].join(",")],
    ["sort", filters.sort === sorts[0] ? "" : filters.sort],
  ];
}

/** Le tri ne compte pas : il ne retire aucun resultat. @param {FilterState} filters */
export function activeFilterCount(filters) {
  return (filters.period || filters.startDate || filters.endDate ? 1 : 0) + Number(filters.free) + Number(filters.available) + filters.categories.size;
}

/**
 * Plage de jours valide : les jours inexistants sont ignores et des bornes inversees remises dans l'ordre.
 * @param {unknown} start @param {unknown} end @returns {{ startDate: string | null, endDate: string | null }}
 */
export function dayRange(start, end) {
  const first = parseDay(start) ? /** @type {string} */ (start) : null;
  const last = parseDay(end) ? /** @type {string} */ (end) : null;
  return first && last && last < first ? { startDate: last, endDate: first } : { startDate: first, endDate: last };
}
