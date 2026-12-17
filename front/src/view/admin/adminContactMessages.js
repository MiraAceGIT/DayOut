import { ownValue } from "../../shared/lookup.js";

/** @typedef {import("../../model/contact/contactMapper.js").ContactMessage} ContactMessage */

const SUBJECT_LABELS = {
  question: "Question",
  technical: "Problème technique",
  report: "Signalement",
  partnership: "Partenariat",
  other: "Autre",
};

/** @param {string} subject */
export function subjectLabel(subject) {
  return ownValue(SUBJECT_LABELS, subject) ?? subject;
}

/** @param {ContactMessage} message */
export function handledLabel(message) {
  return message.handled ? "Traité" : "À traiter";
}

/** Apercu d'une ligne de la liste. @param {string} text @param {number} [max] */
export function excerpt(text, max = 80) {
  const chars = [...text.replace(/\s+/g, " ").trim()];
  return chars.length > max ? `${chars.slice(0, max - 1).join("")}…` : chars.join("");
}

/** @param {number} offset @param {number} shown @param {number} total */
export function messagesRange(offset, shown, total) {
  if (total === 0) return "Aucun message reçu.";
  if (shown === 0) return `Aucun message sur cette page (${total} message${total > 1 ? "s" : ""} en tout).`;
  return `${offset + 1}–${offset + shown} sur ${total} message${total > 1 ? "s" : ""}`;
}

export const MESSAGES_LOADING = "Chargement des messages…";
export const MESSAGE_LOADING = "Chargement du message…";
export const MESSAGE_HANDLING = "Enregistrement…";
export const MESSAGE_HANDLED = "Message marqué comme traité.";
export const MESSAGE_NOT_FOUND = "Ce message n'existe pas ou plus.";
