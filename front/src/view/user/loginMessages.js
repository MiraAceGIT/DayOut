// Textes de la page de connexion. Codes des champs : model/domain/login.js ; codes de refus : API (POST /sessions).

/** @type {Record<string, Record<string, string>>} */
const FIELD_MESSAGES = {
  email: {
    required: "Indique ton adresse e-mail.",
    invalid: "Cette adresse e-mail n'est pas valide (exemple : prenom.nom@ecole.fr).",
  },
  password: {
    required: "Indique ton mot de passe.",
    too_long: "Ce mot de passe est trop long (72 octets au plus).",
  },
};

/** @param {Record<string, string>} errors champ -> code @returns {Record<string, string>} champ -> texte */
export function loginFieldMessages(errors) {
  return Object.fromEntries(Object.entries(errors).map(([field, code]) => [field, FIELD_MESSAGES[field]?.[code] ?? "Vérifie ce champ."]));
}

/** Refus du serveur -> message sous le formulaire. Identifiants faux : un seul message, sans dire lequel. */
const REFUSALS = {
  INVALID_CREDENTIALS: "Adresse e-mail ou mot de passe incorrect.",
  ACCOUNT_SUSPENDED: "Ce compte est suspendu. Contacte l'équipe DayOut si tu penses qu'il s'agit d'une erreur.",
  EMAIL_NOT_VERIFIED: "Ton adresse e-mail n'est pas encore confirmée : ouvre le lien reçu par mail, ou demande-en un nouveau.",
};

/** @typedef {keyof typeof REFUSALS} LoginRefusal */

/** @param {LoginRefusal} code */
export function refusalText(code) {
  return REFUSALS[code];
}

/** @param {string|null|undefined} code @returns {code is LoginRefusal} */
export function isLoginRefusal(code) {
  return typeof code === "string" && Object.prototype.hasOwnProperty.call(REFUSALS, code);
}

export const LOGIN_SUBMITTING = "Connexion…";
export const RESEND_SUBMITTING = "Envoi d'un nouveau lien…";
export const ALREADY_VERIFIED = "Ton adresse est déjà confirmée : tu peux te connecter.";

/** @param {string} email */
export function linkSentText(email) {
  return `Nouveau lien envoyé à ${email}. Ouvre-le pour confirmer ton adresse (valable 24 h), puis connecte-toi.`;
}
