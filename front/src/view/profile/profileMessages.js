import { ownValue } from "../../shared/lookup.js";

/** @typedef {"info" | "avatar" | "email" | "password" | "creator" | "delete"} ProfileForm */

const ROLES = { participant: "Participant", creator: "Créateur", admin: "Administrateur" };

const CREATOR_STATUSES = {
  none: "Aucune demande",
  pending: "Demande en cours d'examen",
  approved: "Validé",
  rejected: "Demande refusée",
};

const DEFAULT_MESSAGE = "Vérifie ce champ.";

const FIELD_MESSAGES = {
  firstName: { required: "Indique ton prénom.", too_long: "Ton prénom doit faire 80 caractères au plus." },
  lastName: { required: "Indique ton nom.", too_long: "Ton nom doit faire 80 caractères au plus." },
  interests: { required: "Choisis au moins un centre d'intérêt.", rejected: "Une catégorie n'existe plus : recharge la page." },
  searchRadiusKm: { out_of_range: "Choisis un rayon entre 1 et 20 km." },
  avatar: {
    required: "Choisis une image.",
    invalid_type: "Choisis une image JPEG, PNG ou WebP.",
    too_large: "Ton image doit faire 2 Mo au plus.",
    rejected: "Cette image n'est pas acceptée : JPEG, PNG ou WebP, 2 Mo et 4000 pixels de côté au plus.",
  },
  email: {
    required: "Indique ta nouvelle adresse e-mail.",
    invalid: "Cette adresse e-mail n'est pas valide (exemple : prenom.nom@ecole.fr).",
    too_long: "Cette adresse e-mail est trop longue.",
    same: "C'est déjà ton adresse actuelle.",
    domain_not_allowed: "Cette adresse n'appartient à aucune école partenaire : utilise l'e-mail fourni par ton école.",
    rejected: "Cette adresse n'est pas acceptée : vérifie qu'elle correspond bien à une école partenaire.",
  },
  currentPassword: { required: "Indique ton mot de passe actuel.", wrong: "Ce mot de passe n'est pas le bon." },
  newPassword: {
    required: "Choisis un nouveau mot de passe.",
    too_short: "Ton mot de passe doit faire au moins 12 caractères.",
    too_long: "Ton mot de passe est trop long (72 octets au plus).",
    missing_uppercase: "Ajoute au moins une lettre majuscule.",
    missing_digit: "Ajoute au moins un chiffre.",
    same: "Choisis un mot de passe différent de l'actuel.",
    rejected: "Ce mot de passe n'est pas accepté : 12 caractères minimum, dont une majuscule et un chiffre.",
  },
  newPasswordConfirm: { required: "Confirme ton nouveau mot de passe.", mismatch: "Les deux mots de passe ne sont pas identiques." },
  organizationName: {
    required: "Indique le nom de ton association, club ou BDE, ou coche « à titre individuel ».",
    too_long: "Ce nom doit faire 120 caractères au plus.",
  },
  password: { required: "Indique ton mot de passe pour confirmer.", wrong: "Ce mot de passe n'est pas le bon." },
};

const REFUSALS = {
  CREATOR_REQUEST_NOT_ALLOWED: "Une demande est déjà en cours ou ton compte est déjà créateur.",
  ACCOUNT_HAS_EVENTS: "Tu as encore des événements : supprime-les ou confie-les à quelqu'un avant de supprimer ton compte.",
  ADMIN_ACCOUNT: "Un compte administrateur se supprime par un autre administrateur.",
  EMAIL_DOMAIN_NOT_ALLOWED: "Cette adresse n'appartient à aucune école partenaire.",
};

/** @type {Record<ProfileForm, string>} */
const SAVED = {
  info: "Modifications enregistrées.",
  avatar: "Photo enregistrée.",
  email: "",
  password: "Mot de passe changé : reconnecte-toi avec le nouveau.",
  creator: "Demande envoyée : un administrateur va l'examiner.",
  delete: "",
};

export const PROFILE_LOADING = "Chargement de ton profil…";
export const SENDING = "Envoi…";
export const DELETE_CONFIRMATION = {
  title: "Supprimer ton compte ?",
  message: "Ton compte DayOut et tes données seront supprimés définitivement. Cette action ne peut pas être annulée.",
  confirmLabel: "Supprimer mon compte",
  cancelLabel: "Garder mon compte",
};
export const DEMO_LINK_LABEL = "Mode démo : ouvrir le lien de confirmation";
export const NO_SCHOOL = "Aucune";
export const NONE = "Aucun";
export const AVATAR_ALT = "Ta photo de profil";
export const AVATAR_REMOVED = "Photo retirée.";

/** @param {string} role */
export function roleLabel(role) {
  return ownValue(ROLES, role) ?? role;
}

/** @param {string} status */
export function creatorStatusLabel(status) {
  return ownValue(CREATOR_STATUSES, status) ?? status;
}

/** @param {string} status */
export function creatorRequestText(status) {
  if (status === "pending") return "Ta demande est en cours d'examen par un administrateur.";
  if (status === "rejected") return "Ta dernière demande a été refusée. Tu peux en envoyer une nouvelle.";
  return "Tu organises des événements avec une association, un club ou un BDE de ton école ? Demande le statut créateur.";
}

/** @param {number} km */
export function radiusText(km) {
  return `${km} km`;
}

/** @param {string} email */
export function emailPendingText(email) {
  return `Lien envoyé à ${email} : ouvre-le (valable 24 h) pour utiliser cette adresse.`;
}

/** @param {string} email @param {string} pending */
export function emailWithPendingText(email, pending) {
  return `${email} (en attente de confirmation : ${pending})`;
}

/** @param {Record<string, string>} errors @returns {Record<string, string>} */
export function fieldMessages(errors) {
  return Object.fromEntries(Object.entries(errors).map(([field, code]) => {
    const messages = ownValue(FIELD_MESSAGES, field);
    const message = messages ? ownValue(messages, code) ?? ownValue(messages, "rejected") : undefined;
    return [field, message ?? DEFAULT_MESSAGE];
  }));
}

/** @param {string} code @returns {string|null} */
export function refusalText(code) {
  return ownValue(REFUSALS, code) ?? null;
}

/** @param {ProfileForm} form */
export function savedText(form) {
  return SAVED[form];
}
