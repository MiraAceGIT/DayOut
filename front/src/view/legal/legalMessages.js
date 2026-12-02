import { formatDate } from "../../shared/format.js";
import { LEGAL_LIMITS } from "../../model/domain/legalPage.js";

/** @typedef {import("../../model/domain/legalPage.js").LegalType} LegalType */

/** @type {Record<LegalType, string>} */
export const LEGAL_TAB_LABELS = { cgu: "CGU", mentions: "Mentions légales" };

/** @param {string} updatedAt ISO 8601 */
export function legalUpdatedLabel(updatedAt) {
  const date = formatDate(updatedAt, { options: { dateStyle: "long", timeStyle: "short" } });
  return date ? `Dernière mise à jour : ${date}` : "";
}

/** @param {string} updatedAt */
export function legalSavedMessage(updatedAt) {
  const label = legalUpdatedLabel(updatedAt);
  return label ? `Modifications enregistrées. ${label}.` : "Modifications enregistrées.";
}

/** @param {string} field `title` ou `body_md` @param {string} code */
export function legalFieldMessage(field, code) {
  const name = field === "title" ? "Le titre" : "Le contenu";
  if (code === "required") return `${name} ne peut pas être vide.`;
  if (code === "too_long") return `${name} dépasse ${LEGAL_LIMITS[field === "title" ? "title" : "body_md"].toLocaleString("fr-FR")} caractères.`;
  return `${name} a été refusé par le serveur. Vérifie-le puis réessaie.`;
}

/** @param {"login" | "forbidden"} reason */
export function legalAccessMessage(reason) {
  return reason === "login"
    ? "Connecte-toi avec un compte administrateur pour enregistrer ces modifications."
    : "Seuls les administrateurs peuvent modifier les pages légales.";
}
