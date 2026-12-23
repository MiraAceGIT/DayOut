import { formatDate } from "../../shared/format.js";
import { LEVEL_LABELS, LEVEL_TONES } from "../reliability/reliabilityPresenter.js";

/** @typedef {import("../../model/eventRegistration/eventRegistration.js").Registrant} Registrant */
/** @typedef {import("../../model/event/event.js").Event} Event */

/** @type {Record<string, string>} */
const PRESENCE_LABELS = { present: "Présent", absent: "Absent" };

const COLUMNS = ["Nom", "Prénom", "École", "Inscrit le"];

// BOM UTF-8 : Excel lit alors les accents correctement.
const BOM = String.fromCharCode(0xfeff);

/** Colonnes du tableau et de l'export ; « Présence » une fois l'evenement termine. @param {boolean} presenceRecorded */
function registrantColumns(presenceRecorded) {
  return presenceRecorded ? [...COLUMNS, "Présence"] : COLUMNS;
}

/** Place de la colonne « Fiabilité » dans le tableau : apres l'ecole. */
export const RELIABILITY_COLUMN = 3;

/**
 * Colonnes du tableau a l'ecran : celles de l'export, plus « Fiabilité » (niveau et score, D14). L'export CSV ne
 * la reprend pas : la fiabilite reste sur DayOut, elle ne circule pas dans des fichiers.
 * @param {boolean} presenceRecorded
 */
export function registrantTableColumns(presenceRecorded) {
  const columns = [...registrantColumns(presenceRecorded)];
  columns.splice(RELIABILITY_COLUMN, 0, "Fiabilité");
  return columns;
}

/**
 * Fiabilite d'un inscrit : libelle et couleur de la pastille, score « 62/100 » ; null si inconnue.
 * @param {Registrant} registrant
 * @returns {{ label: string, tone: string, score: string } | null}
 */
export function registrantReliability({ reliabilityLevel, reliabilityScore }) {
  if (reliabilityLevel === null) return null;
  return { label: LEVEL_LABELS[reliabilityLevel], tone: LEVEL_TONES[reliabilityLevel],
    score: reliabilityScore === null ? "" : `${reliabilityScore}/100` };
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
