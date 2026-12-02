// Export CSV lisible par Excel en francais : separateur `;`, fins de ligne CRLF, BOM UTF-8 ajoute au fichier.

const NEEDS_QUOTES = /[";\r\n]/;
// Une cellule qui commence par = + - @ (ou une tabulation / un retour) serait executee comme formule par le tableur.
const FORMULA_START = /^[=+\-@\t\r]/;

/** @param {string|number|null|undefined} value */
function cell(value) {
  let text = value === null || value === undefined ? "" : String(value);
  if (FORMULA_START.test(text)) text = `'${text}`;
  return NEEDS_QUOTES.test(text) ? `"${text.replaceAll('"', '""')}"` : text;
}

/**
 * @param {Array<Array<string|number|null|undefined>>} rows premiere ligne = en-tetes
 * @returns {string}
 */
export function toCsv(rows) {
  return rows.map((row) => row.map(cell).join(";")).join("\r\n") + "\r\n";
}

/** Contenu du fichier : le BOM fait reconnaitre l'UTF-8 (accents) par Excel. */
export const CSV_BOM = "﻿";
