import { formatDate } from "../../shared/format.js";

/** @typedef {import("../../model/eventRegistration/eventRegistration.js").Registrant} Registrant */
/** @typedef {import("../../model/event/event.js").Event} Event */

/**
 * Statistiques de billetterie d'un evenement payant (SCRUM-76) : champs ajoutes a l'evenement par ce ticket,
 * absents tant qu'il n'est pas fusionne.
 * @typedef {Event & { ticketClicksCount?: number, participationsEstimees?: number }} TicketedEvent
 */

/** @type {Record<string, string>} */
const PRESENCE_LABELS = { present: "Présent", absent: "Absent" };

const COLUMNS = ["Nom", "Prénom", "École", "Inscrit le"];

// BOM UTF-8 : Excel lit alors les accents correctement.
const BOM = String.fromCharCode(0xfeff);

/** Colonnes du tableau et de l'export ; « Présence » une fois l'evenement termine. @param {boolean} presenceRecorded */
export function registrantColumns(presenceRecorded) {
  return presenceRecorded ? [...COLUMNS, "Présence"] : COLUMNS;
}

/** Une ligne du tableau comme de l'export. @param {Registrant} registrant @param {boolean} presenceRecorded */
export function registrantCells({ lastName, firstName, school, registeredAt, presence }, presenceRecorded) {
  const cells = [lastName, firstName, school ?? "", formatDate(registeredAt)];
  return presenceRecorded ? [...cells, PRESENCE_LABELS[presence ?? ""] ?? ""] : cells;
}

/**
 * « 29 inscrits / 200 places », et apres l'evenement le nombre de presents.
 * @param {Event} event @param {Registrant[]} registrants @param {boolean} presenceRecorded
 */
export function registrantsSummary(event, registrants, presenceRecorded) {
  const places = event.capacity === null ? "" : ` / ${event.capacity} places`;
  const count = `${event.registeredCount} inscrit${event.registeredCount > 1 ? "s" : ""}${places}`;
  if (!presenceRecorded) return count;
  const present = registrants.filter((r) => r.presence === "present").length;
  return `${count} · ${present} présent${present > 1 ? "s" : ""}`;
}

/**
 * Evenement payant : pas d'inscription sur DayOut (billetterie externe), donc les clics vers la billetterie et les
 * participants estimes a la place de la liste.
 * @param {TicketedEvent} event
 */
export function ticketingSummary(event) {
  const { ticketClicksCount: clicks, participationsEstimees: estimated } = event;
  if (clicks === undefined || estimated === undefined) return "Statistiques de billetterie bientôt disponibles.";
  const participants = Math.round(estimated);
  return `${clicks} clic${clicks > 1 ? "s" : ""} vers la billetterie · environ ${participants} participant${participants > 1 ? "s" : ""} estimé${participants > 1 ? "s" : ""}`;
}

/**
 * Cellule CSV : neutralisee si elle commence par = + - @ (formule a l'ouverture dans un tableur),
 * entre guillemets si elle contient un separateur, un guillemet ou un retour a la ligne.
 * @param {string} value
 */
function csvCell(value) {
  const safe = /^[=+\-@\t\r]/.test(value) ? `'${value}` : value;
  return /[";\n\r]/.test(safe) ? `"${safe.replaceAll('"', '""')}"` : safe;
}

/**
 * Export des inscrits (separateur « ; » : s'ouvre tel quel dans Excel en francais).
 * @param {Registrant[]} registrants @param {boolean} presenceRecorded
 * @returns {string}
 */
export function registrantsCsv(registrants, presenceRecorded) {
  const rows = [registrantColumns(presenceRecorded), ...registrants.map((r) => registrantCells(r, presenceRecorded))];
  return `${BOM}${rows.map((row) => row.map(csvCell).join(";")).join("\r\n")}\r\n`;
}

/** Nom du fichier : inscrits-<slug de l'evenement>.csv. @param {{ slug: string }} event */
export function registrantsFileName(event) {
  return `inscrits-${event.slug || "evenement"}.csv`;
}
