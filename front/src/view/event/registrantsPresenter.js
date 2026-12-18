import { formatDate } from "../../shared/format.js";

/** @typedef {import("../../model/eventRegistration/eventRegistration.js").Registrant} Registrant */

/** @type {Record<string, string>} */
const STATUS_LABELS = { registered: "Inscrit", attended: "Présent", no_show: "Absent" };

const HEADER = ["Nom", "Prénom", "École", "Inscrit le", "Statut"];

// BOM UTF-8 : Excel lit alors les accents correctement.
const BOM = String.fromCharCode(0xfeff);

/** @param {string} status */
export function registrantStatusLabel(status) {
  return STATUS_LABELS[status] ?? status;
}

/** Une ligne du tableau comme de l'export : memes colonnes, memes libelles. @param {Registrant} registrant */
export function registrantCells({ lastName, firstName, school, registeredAt, status }) {
  return [lastName, firstName, school ?? "", formatDate(registeredAt), registrantStatusLabel(status)];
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
 * @param {Registrant[]} registrants
 * @returns {string}
 */
export function registrantsCsv(registrants) {
  const lines = [HEADER, ...registrants.map(registrantCells)].map((row) => row.map(csvCell).join(";"));
  return `${BOM}${lines.join("\r\n")}\r\n`;
}

/** Nom du fichier : inscrits-<slug de l'evenement>.csv. @param {{ slug: string }} event */
export function registrantsFileName(event) {
  return `inscrits-${event.slug || "evenement"}.csv`;
}
