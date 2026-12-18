import { pluralize } from "../../shared/format.js";

/** @param {number} count */
const shown = (count) => `${pluralize(count, "événement")} à venir affiché${count > 1 ? "s" : ""}.`;

/** @param {number} total @param {boolean} filtered */
function totalHead(total, filtered) {
  if (total === 0) return filtered ? "Aucun événement ne correspond à ta recherche" : "Aucun événement à venir";
  return filtered
    ? `${pluralize(total, "événement")} correspond${total > 1 ? "ent" : ""} à ta recherche`
    : `${pluralize(total, "événement")} à venir`;
}

/**
 * Avec le total de l'API : combien correspondent, et combien sont deja affiches s'il en reste.
 * @param {number} count
 * @param {{ hasMore: boolean, limitReached?: boolean, total?: number | null, filtered?: boolean }} pagination
 */
export function paginationStatus(count, { hasMore, limitReached = false, total = null, filtered = false }) {
  if (total !== null && !limitReached) {
    const head = totalHead(total, filtered);
    return hasMore && count > 0 ? `${head} · ${count} affiché${count > 1 ? "s" : ""}.` : `${head}.`;
  }
  const base = count === 0 ? "Aucun événement à venir." : shown(count);
  if (limitReached) return `${base} La limite de consultation est atteinte.`;
  return !hasMore && count > 0 ? `${base} Tous les événements ont été affichés.` : base;
}

/** @param {number} count */
export function errorStatus(count) {
  return count ? `${pluralize(count, "événement")} déjà affiché${count > 1 ? "s" : ""}.` : "";
}
