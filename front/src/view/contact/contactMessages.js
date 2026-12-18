import { ownValue } from "../../shared/lookup.js";

const DEFAULT_MESSAGE = "Vérifie ce champ.";

/** @type {Record<string, Record<string, string>>} */
const FIELD_MESSAGES = {
  name: { required: "Indique ton nom.", too_long: "Ton nom doit faire 100 caractères au plus." },
  email: {
    required: "Indique ton adresse e-mail.",
    invalid: "Cette adresse e-mail n'est pas valide (exemple : prenom.nom@ecole.fr).",
    too_long: "Cette adresse e-mail est trop longue.",
  },
  subject: { required: "Choisis un sujet." },
  message: {
    required: "Écris ton message.",
    too_short: "Ton message doit faire au moins 10 caractères.",
    too_long: "Ton message doit faire 5000 caractères au plus.",
  },
};

/** @param {Record<string, string>} errors champ -> code @returns {Record<string, string>} champ -> texte */
export function contactFieldMessages(errors) {
  return Object.fromEntries(Object.entries(errors).map(([field, code]) =>
    [field, ownValue(ownValue(FIELD_MESSAGES, field) ?? {}, code) ?? DEFAULT_MESSAGE]));
}

export const CONTACT_SENDING = "Envoi du message…";

/** @param {string} email */
export function contactSentText(email) {
  return `Merci, ton message est bien envoyé. L'équipe DayOut te répondra à ${email}.`;
}
