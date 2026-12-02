// Suivi des inscrits d'un event (D5) : page reservee au createur de l'event et aux administrateurs.
import { formatDate } from "../../../shared/format.js";

/** @typedef {import("../../mappers/event/eventRegistrationsMapper.js").EventRegistrations} EventRegistrations */

// Un seul segment, comme toutes les routes : index.html charge ses fichiers en relatif.
export const EVENT_REGISTRATIONS_PATH = "/event-registrations";

/**
 * Colonne « Présent / Absent » : une fois un event gratuit termine (scan des QR codes), jamais pour un event annule.
 * Meme regle que le back (EventRegistrationService).
 * @param {EventRegistrations} page
 */
export function showsPresence(page) {
  return page.ended && !page.isPaid && page.status !== "cancelled";
}

/** @type {Record<"present"|"absent", string>} */
export const PRESENCE_LABELS = { present: "Présent", absent: "Absent" };

/** Cellule de presence : une par ligne des que la colonne existe, pour que les colonnes restent alignees. @param {"present"|"absent"|null} presence */
export function presenceLabel(presence) {
  return presence ? PRESENCE_LABELS[presence] : "—";
}

/**
 * Lignes de l'export CSV, dans l'ordre du tableau ; la date d'inscription est en heure de Paris.
 * @param {EventRegistrations} page
 * @returns {string[][]}
 */
export function registrationsCsvRows(page) {
  const withPresence = showsPresence(page);
  const header = ["Nom", "Prénom", "École", "Date d'inscription", ...(withPresence ? ["Présence"] : [])];
  return [header, ...page.registrations.map((r) => [
    r.lastName,
    r.firstName,
    r.school ?? "",
    formatDate(r.registeredAt, { options: { dateStyle: "short", timeStyle: "short" } }),
    ...(withPresence ? [presenceLabel(r.presence)] : []),
  ])];
}

/** Nom du fichier : `inscrits-<id>-<titre-sans-accents>.csv`. @param {EventRegistrations} page */
export function registrationsCsvName(page) {
  const slug = page.title.normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase()
    .replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, "").slice(0, 60);
  return `inscrits-${page.eventId}${slug ? `-${slug}` : ""}.csv`;
}
