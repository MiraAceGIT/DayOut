import { formatDate, pluralize } from "../../../shared/format.js";

/** @typedef {import("../../../model/mappers/event/eventRegistrationsMapper.js").EventRegistrations} EventRegistrations */

/** « 3 inscrits / 80 places », « 1 inscrit / 1 place », « 0 inscrit · places illimitées ». @param {EventRegistrations} page */
export function registrationsCounter(page) {
  const registered = `${page.registeredCount} inscrit${page.registeredCount > 1 ? "s" : ""}`;
  return page.capacity === null ? `${registered} · places illimitées` : `${registered} / ${pluralize(page.capacity, "place")}`;
}

/** Event payant : billetterie externe, donc pas de presence scannee. @param {EventRegistrations} page */
export function ticketSummary(page) {
  if (page.ticketClicks === null) return "";
  const clicks = pluralize(page.ticketClicks, "clic");
  const estimated = page.estimatedParticipants ?? 0;
  return `${clicks} vers la billetterie · environ ${estimated} participant${estimated > 1 ? "s" : ""} estimé${estimated > 1 ? "s" : ""} (1 clic = 0,5 participant)`;
}

/** Ligne d'etat sous le titre. @param {EventRegistrations} page */
export function registrationsStatus(page) {
  if (page.status === "cancelled") return "Événement annulé : il n'y a pas de présence à afficher.";
  if (page.isPaid) return "Événement payant : la présence n'est pas scannée, la billetterie est celle de l'organisateur.";
  if (page.ended) return "Événement terminé : la présence vient du scan des QR codes à l'entrée.";
  return "La présence s'affichera une fois l'événement terminé.";
}

/** @param {string} registeredAt ISO 8601 */
export function registeredAtLabel(registeredAt) {
  return formatDate(registeredAt, { options: { dateStyle: "short", timeStyle: "short" } });
}

export const EMPTY_REGISTRATIONS = "Personne n'est encore inscrit à cet événement.";
export const NO_SCHOOL = "Non renseignée";
export const FORBIDDEN_MESSAGE = "Seuls l'organisateur de cet événement et les administrateurs peuvent voir ses inscrits.";
export const NOT_FOUND_MESSAGE = "Cet événement n'existe pas ou n'est pas accessible.";
