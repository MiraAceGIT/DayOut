import { pluralize } from "../../shared/format.js";

/**
 * @typedef {{ items: import("../../model/event/eventSearch.js").SearchItem[], inCircle: number, withoutPosition: number,
 *   loadedCap?: number, keyword?: string, total?: number }} SearchSummary
 */

/** @param {Omit<SearchSummary, "items"> & { items: readonly unknown[] }} summary */
export function resultsMessage({ items, inCircle, withoutPosition, loadedCap = 0, keyword = "", total = 0 }) {
  if (keyword && total === 0) {
    return `Aucun résultat pour « ${keyword} ». Élargis ta recherche : essaie un mot plus court, une autre orthographe ou le nom d'une catégorie.`;
  }
  let message;
  if (keyword) {
    message = inCircle === 0
      ? `Aucun résultat pour « ${keyword} » dans ce cercle`
      : `${pluralize(inCircle, "résultat")} pour « ${keyword} » dans ce cercle`;
    if (loadedCap === 0 && total > items.length) message += ` · ${total} au total`;
  } else {
    message = inCircle === 0
      ? "Aucun événement dans ce cercle"
      : `${pluralize(inCircle, "événement")} dans ce cercle`;
  }
  if (withoutPosition > 0) message += ` · ${withoutPosition} sans position sur la carte`;
  if (loadedCap > 0) message += ` · au moins ${loadedCap} événements chargés, liste peut-être incomplète`;
  if (items.length === 0) message += ". Élargis le rayon ou retire des filtres.";
  return message;
}

/** @param {{ activeFilters: number, widerRadiusKm: number | null }} state */
export function emptyMessage({ activeFilters, widerRadiusKm }) {
  if (activeFilters > 0 && widerRadiusKm !== null) return `Retire un filtre ou élargis la recherche à ${widerRadiusKm} km.`;
  if (activeFilters > 0) return "Retire un filtre pour voir plus d'événements.";
  if (widerRadiusKm !== null) return `Aucun événement dans ce rayon : élargis la recherche à ${widerRadiusKm} km.`;
  return "Aucun événement à venir ici pour le moment. Déplace le point sur la carte pour chercher ailleurs.";
}
