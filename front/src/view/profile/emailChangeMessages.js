export const EMAIL_CHANGE_LOADING = "Confirmation de ta nouvelle adresse…";

/** @typedef {"confirmed" | "invalid" | "expired" | "taken"} EmailChangeOutcome */

/** @type {Record<EmailChangeOutcome, { title: string, text: string }>} */
const OUTCOMES = {
  confirmed: {
    title: "Ta nouvelle adresse est confirmée",
    text: "C'est maintenant l'adresse de ton compte DayOut, et ton école suit cette adresse.",
  },
  invalid: {
    title: "Lien de confirmation invalide",
    text: "Ce lien est incomplet, a déjà servi ou n'existe pas. Refais la demande depuis ton profil si besoin.",
  },
  expired: {
    title: "Lien de confirmation expiré",
    text: "Ce lien n'était valable que 24 h : ton adresse n'a pas changé. Refais la demande depuis ton profil.",
  },
  taken: {
    title: "Adresse déjà utilisée",
    text: "Un autre compte utilise maintenant cette adresse : ton adresse n'a pas changé.",
  },
};

/** @param {EmailChangeOutcome} outcome */
export function emailChangeOutcome(outcome) {
  return OUTCOMES[outcome];
}
