/** @typedef {import("../../model/eventRegistration/eventRegistration.js").RegistrationState} RegistrationState */
/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {import("../components/dialog/dialog.js").DialogParagraph} DialogParagraph */

/**
 * Bandeau d'etat, couleur de la charte : vert (inscrit), rouge (complet), neutre (clos, reserve a une autre ecole).
 * @typedef {{ text: string, tone: "success" | "error" | "neutral" }} RegistrationBanner
 */

/**
 * Ce que le bloc d'inscription affiche pour un etat. Jamais de bouton grise : l'orange est reserve a une
 * action possible (charte) ; quand on ne peut pas s'inscrire, un bandeau explique pourquoi.
 * @typedef {object} RegistrationDisplay
 * @property {boolean} register    bouton « Je m’inscris »
 * @property {boolean} unregister  bouton « Me désinscrire »
 * @property {boolean} login       lien vers la connexion (visiteur)
 * @property {RegistrationBanner | null} banner
 * @property {string} help         explication sous le bouton
 */

/** Confirmation dans la page ; l'inscription, elle, est confirmee par une fenetre (registrationConfirmation). */
/** @typedef {"unregistered"} RegistrationSuccess */

const NOTHING = { register: false, unregister: false, login: false, banner: null };
const REGISTERED = /** @type {RegistrationBanner} */ ({ text: "Tu es inscrit à cet événement.", tone: "success" });

export const REGISTRATION_DISPLAYS = /** @type {Record<RegistrationState, RegistrationDisplay>} */ ({
  paid: { ...NOTHING, help: "Événement payant : l’inscription se fait sur la billetterie de l’organisateur." },
  visitor: { ...NOTHING, login: true, help: "Inscription gratuite, avec ton compte DayOut." },
  own: { ...NOTHING, help: "C’est ton événement : tu ne peux pas t’y inscrire." },
  admin: { ...NOTHING, help: "Ton compte administrateur sert à modérer : il ne peut pas s’inscrire aux événements." },
  open: { ...NOTHING, register: true, help: "Gratuit. Tu pourras te désinscrire jusqu’au début de l’événement." },
  full: { ...NOTHING, banner: { text: "Complet : il n’y a plus de place.", tone: "error" },
    help: "Une place peut se libérer si un participant se désinscrit." },
  closed: { ...NOTHING, banner: { text: "Inscriptions closes.", tone: "neutral" }, help: "L’événement a déjà commencé." },
  restricted: { ...NOTHING, banner: { text: "Réservé aux étudiants d’une autre école.", tone: "neutral" },
    help: "Les inscriptions sont ouvertes uniquement aux étudiants de cette école." },
  registered: { ...NOTHING, unregister: true, banner: REGISTERED,
    help: "Tu peux te désinscrire jusqu’au début de l’événement : ta place sera libérée." },
  registeredLocked: { ...NOTHING, banner: REGISTERED, help: "L’événement a commencé : la désinscription n’est plus possible." },
});

export const REGISTRATION_SUCCESS_MESSAGES = /** @type {Record<RegistrationSuccess, string>} */ ({
  unregistered: "Désinscription confirmée : ta place a été libérée.",
});

/** Fenetre ouverte apres une inscription : l'inscription est deja enregistree, l'e-mail n'est qu'un recapitulatif. */
/** Une ligne par paragraphe ; le nom de l'evenement en gras. */
/** @param {Event} event l'evenement renvoye par l'API @returns {{ title: string, message: DialogParagraph[] }} */
export function registrationConfirmation(event) {
  return {
    title: "Inscription confirmée",
    message: [
      ["Votre inscription à ", { strong: event.title }, " est confirmée."],
      "Un e-mail récapitulatif vous sera envoyé pour finaliser votre inscription.",
    ],
  };
}

/** Question posee avant une desinscription ; le focus part sur « Rester inscrit ». */
export const UNREGISTER_CONFIRMATION = {
  title: "Désinscription",
  message: "Veux-tu vraiment te désinscrire de cet événement ?",
  confirmLabel: "Me désinscrire",
  cancelLabel: "Rester inscrit",
};

/** Un message par refus de l'API ; les autres erreurs (reseau, serveur...) gardent le message generique. */
export const REGISTRATION_ERROR_MESSAGES = /** @type {Record<string, string>} */ ({
  EVENT_FULL: "Plus de place : l’événement vient d’être complet.",
  EVENT_STARTED: "L’événement a déjà commencé.",
  EVENT_SCHOOL_RESTRICTED: "Cet événement est réservé aux étudiants d’une autre école.",
  RELIABILITY_TOO_LOW: "Limite atteinte : ton score de fiabilité ne permet pas de nouvelle inscription pour le moment.",
  EMAIL_NOT_VERIFIED: "Confirme ton adresse e-mail pour pouvoir t’inscrire.",
  ALREADY_REGISTERED: "Tu es déjà inscrit à cet événement.",
  OWN_EVENT: "Tu ne peux pas t’inscrire à ton propre événement.",
  ADMIN_CANNOT_REGISTER: "Un compte administrateur ne peut pas s’inscrire aux événements.",
  USER_BANNED: "Ton compte est suspendu : tu ne peux pas t’inscrire.",
  EVENT_NOT_OPEN: "Cet événement n’est plus ouvert aux inscriptions.",
  EVENT_EXTERNAL_TICKETING: "Événement payant : l’inscription se fait sur la billetterie de l’organisateur.",
  EVENT_NOT_FOUND: "Cet événement n’existe plus ou n’est plus disponible.",
  REGISTRATION_NOT_FOUND: "Tu n’es plus inscrit à cet événement.",
});

/** @param {RegistrationState} state @returns {RegistrationDisplay} */
/**
 * « Réservé aux étudiants de l’ISEP », « … de CentraleSupélec » : « l’ » devant une voyelle ou un h.
 * @param {string} schoolName nom court de l'ecole
 */
export function schoolOnlyLabel(schoolName) {
  return `Réservé aux étudiants ${/^[aeiouyhàâäéèêëîïôöùûüÿ]/i.test(schoolName) ? "de l’" : "de "}${schoolName}`;
}

/**
 * @param {RegistrationState} state
 * @param {{ schoolName?: string | null }} [details] ecole de l'evenement, pour nommer l'ecole quand il est reserve
 * @returns {RegistrationDisplay}
 */
export function presentRegistration(state, { schoolName = null } = {}) {
  const display = REGISTRATION_DISPLAYS[state];
  if (state === "restricted" && schoolName) return { ...display, banner: { text: `${schoolOnlyLabel(schoolName)}.`, tone: "neutral" } };
  return display;
}

/**
 * hasOwn et non `in` : un code comme "constructor" ne doit pas tomber sur une propriete heritee.
 * @param {string|null} code @param {string} fallback message generique (messageFor)
 */
export function registrationErrorMessage(code, fallback) {
  return code !== null && Object.hasOwn(REGISTRATION_ERROR_MESSAGES, code) ? REGISTRATION_ERROR_MESSAGES[code] : fallback;
}

/**
 * Verifie si deux evenements se chevauchent dans le temps.
 * @param {Pick<Event, "startAt" | "endAt">} eventA
 * @param {Pick<Event, "startAt" | "endAt">} eventB
 * @returns {boolean}
 */
export function eventsOverlap(eventA, eventB) {
  const startA = new Date(eventA.startAt).getTime();
  const endA = new Date(eventA.endAt).getTime();
  const startB = new Date(eventB.startAt).getTime();
  const endB = new Date(eventB.endAt).getTime();
  // Chevauchement si A commence avant la fin de B ET B commence avant la fin de A
  return startA < endB && startB < endA;
}

/**
 * Trouve les evenements qui entrent en conflit avec l'evenement cible.
 * @param {Pick<Event, "startAt" | "endAt">} targetEvent
 * @param {Array<{ event: Pick<Event, "id" | "title" | "startAt" | "endAt"> }>} registrations
 * @returns {Array<{ event: Pick<Event, "id" | "title" | "startAt" | "endAt"> }>}
 */
export function findConflicts(targetEvent, registrations) {
  return registrations.filter((reg) => eventsOverlap(targetEvent, reg.event));
}

const dateTimeFormat = new Intl.DateTimeFormat("fr-FR", { dateStyle: "long", timeStyle: "short" });

/**
 * Popup de confirmation avant inscription, avec ou sans conflits.
 * @param {Event} event l'evenement auquel on veut s'inscrire
 * @param {Array<{ event: Pick<Event, "title" | "startAt" | "endAt"> }>} conflicts evenements en conflit
 * @returns {{ title: string, message: DialogParagraph[], confirmLabel: string, cancelLabel: string, danger: boolean }}
 */
export function registrationConfirmationPrompt(event, conflicts) {
  const baseMessage = ["Tu vas t'inscrire à ", { strong: event.title }, "."];

  if (conflicts.length === 0) {
    return {
      title: "Confirmer l'inscription",
      message: [baseMessage, "Tu pourras te désinscrire jusqu'au début de l'événement."],
      confirmLabel: "M'inscrire",
      cancelLabel: "Annuler",
      danger: false,
    };
  }

  const conflictLines = conflicts.map((c) => {
    const start = dateTimeFormat.format(new Date(c.event.startAt));
    return [`• `, { strong: c.event.title }, ` (${start})`];
  });

  return {
    title: "Conflit d'horaires",
    message: [
      baseMessage,
      conflicts.length === 1
        ? "Cet événement entre en conflit avec un autre auquel tu es inscrit :"
        : `Cet événement entre en conflit avec ${conflicts.length} autres événements auxquels tu es inscrit :`,
      ...conflictLines,
      "Veux-tu quand même t'inscrire ?",
    ],
    confirmLabel: "M'inscrire quand même",
    cancelLabel: "Annuler",
    danger: true,
  };
}
