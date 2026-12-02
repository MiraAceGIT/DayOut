import { ownValue } from "../../shared/lookup.js";

// Textes du formulaire d'inscription. Les codes viennent de model/domain/registration.js ;
// "rejected" = champ refuse par le serveur sans regle cote navigateur (ex. ecole desactivee entre-temps).

/** @type {Record<string, Record<string, string>>} */
const FIELD_MESSAGES = {
  firstName: { required: "Indique ton prénom.", too_long: "Ton prénom doit faire 80 caractères au plus." },
  lastName: { required: "Indique ton nom.", too_long: "Ton nom doit faire 80 caractères au plus." },
  email: {
    required: "Indique l'adresse e-mail fournie par ton école.",
    invalid: "Cette adresse e-mail n'est pas valide (exemple : prenom.nom@ecole.fr).",
    too_long: "Cette adresse e-mail est trop longue.",
    domain_not_allowed: "Cette adresse n'appartient à aucune école partenaire : utilise l'e-mail fourni par ton école.",
    school_mismatch: "Cette adresse ne correspond pas à l'école choisie.",
    rejected: "Cette adresse n'est pas acceptée : vérifie qu'elle correspond bien à ton école.",
  },
  schoolId: {
    required: "Choisis ton école.",
    rejected: "Cette école n'accepte plus d'inscriptions : recharge la page et choisis-en une autre.",
  },
  password: {
    required: "Choisis un mot de passe.",
    too_short: "Ton mot de passe doit faire au moins 8 caractères.",
    too_long: "Ton mot de passe est trop long (72 octets au plus).",
    missing_uppercase: "Ajoute au moins une lettre majuscule.",
    missing_digit: "Ajoute au moins un chiffre.",
    rejected: "Ce mot de passe n'est pas accepté : 8 caractères minimum, dont une majuscule et un chiffre.",
  },
  passwordConfirm: {
    required: "Confirme ton mot de passe.",
    mismatch: "Les deux mots de passe ne sont pas identiques.",
  },
  termsAccepted: { required: "Tu dois accepter les conditions générales d'utilisation." },
  interests: {
    required: "Choisis au moins un centre d'intérêt.",
    rejected: "Une catégorie choisie n'existe plus : recharge la page puis choisis à nouveau.",
  },
  searchRadiusKm: { out_of_range: "Choisis un rayon entre 1 et 20 km." },
  organizationName: {
    required: "Indique le nom de ton association, club ou BDE, ou coche « à titre individuel ».",
    too_long: "Ce nom doit faire 120 caractères au plus.",
  },
};

const DEFAULT_MESSAGE = "Vérifie ce champ.";

/** @param {string} field @param {string} code */
export function fieldMessage(field, code) {
  const messages = ownValue(FIELD_MESSAGES, field);
  return (messages && (ownValue(messages, code) ?? ownValue(messages, "rejected"))) ?? DEFAULT_MESSAGE;
}

/** @param {Record<string, string>} errors champ -> code @returns {Record<string, string>} champ -> texte */
export function fieldMessages(errors) {
  return Object.fromEntries(Object.entries(errors).map(([field, code]) => [field, fieldMessage(field, code)]));
}

const STRENGTH_LABELS = ["", "Force : faible", "Force : moyenne", "Force : bonne", "Force : excellente"];

/** @param {number} level 0 a 4 */
export function passwordStrengthLabel(level) {
  return STRENGTH_LABELS[level] ?? "";
}

/** @param {number} km */
export function radiusLabel(km) {
  return `${km} km`;
}

export const REGISTER_LOADING = "Chargement du formulaire…";
export const REGISTER_SUBMITTING = "Création de ton compte…";
export const REGISTER_INVALID = "Certains champs sont à corriger : ils sont signalés sous chaque champ.";

/** @param {string} email */
export function successText(email) {
  // Meme texte que l'adresse ait deja un compte ou non : l'API ne le revele pas (le titulaire recoit un mail dedie).
  return `C'est noté. Un e-mail a été envoyé à ${email} : ouvre le lien de confirmation pour activer ton compte (valable 24 h, il ne sert qu'une fois). Si tu as déjà un compte avec cette adresse, le mail te l'indique.`;
}

export const SUCCESS_CREATOR =
  "Une fois ton adresse confirmée, ta demande de compte créateur sera examinée par un administrateur. Tu pourras publier des événements dès qu'elle sera validée.";

export const DEMO_LINK_INTRO = "Mode démo (aucun e-mail n'est réellement envoyé) : ";
export const DEMO_LINK_LABEL = "ouvrir le lien de confirmation";

/** @param {string|null} schoolName */
export function creatorSchoolText(schoolName) {
  return schoolName ?? "celle choisie plus haut";
}

/**
 * 429 de l'API : attente annoncee par le serveur (Retry-After), arrondie a la minute superieure.
 * Partage avec la page de confirmation. @param {number|null} seconds
 */
export function rateLimitedText(seconds) {
  if (!Number.isFinite(seconds) || seconds === null || seconds <= 0) {
    return "Trop de tentatives depuis ce réseau. Réessaie un peu plus tard.";
  }
  const minutes = Math.ceil(seconds / 60);
  return `Trop de tentatives depuis ce réseau. Réessaie dans ${minutes} minute${minutes > 1 ? "s" : ""}.`;
}

/** École choisie d'après le domaine de l'adresse e-mail. @param {string} schoolName */
export function schoolDetectedText(schoolName) {
  return schoolName ? `École sélectionnée d'après ton adresse : ${schoolName}.` : "";
}
