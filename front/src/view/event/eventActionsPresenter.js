/** Textes des fenetres et des messages du createur : formulaire d'evenement et « Mes evenements ». */

/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {"published" | "cancelled" | "deleted"} EventAction */

/** @param {Event} event */
export function publishConfirmation(event) {
  return {
    title: "Publier l’événement ?",
    message: [[{ strong: event.title }, " apparaîtra sur la carte et les étudiants pourront s’y inscrire."]],
    confirmLabel: "Publier",
    cancelLabel: "Pas maintenant",
    danger: false,
  };
}

/** @param {Event} event */
export function cancelConfirmation(event) {
  return {
    title: "Annuler l’événement ?",
    message: [["Les inscrits verront que ", { strong: event.title }, " n’a plus lieu."], "Cette action est définitive."],
    confirmLabel: "Annuler l’événement",
    cancelLabel: "Garder l’événement",
  };
}

/** @param {Event} event */
export function deleteConfirmation(event) {
  return {
    title: "Supprimer le brouillon ?",
    message: [[{ strong: event.title }, " sera supprimé."], "Cette action est définitive."],
    confirmLabel: "Supprimer",
    cancelLabel: "Garder le brouillon",
  };
}

/** Fenetre apres l'enregistrement du formulaire, avant le retour a « Mes evenements ». @param {Event} event @param {boolean} created */
export function savedConfirmation(event, created) {
  if (!created) {
    return { title: "Modifications enregistrées", message: [[{ strong: event.title }, " a bien été mis à jour."]], okLabel: "Voir mes événements" };
  }
  return {
    title: "Événement créé",
    message: [["Ton événement ", { strong: event.title }, " est enregistré en brouillon."],
      "Publie-le depuis « Mes événements » pour qu’il apparaisse sur la carte."],
    okLabel: "Voir mes événements",
  };
}

/** Message dans la page une fois l'action confirmee faite. @type {Record<EventAction, string>} */
export const EVENT_ACTION_DONE = {
  published: "Événement publié : il est maintenant visible sur la carte.",
  cancelled: "Événement annulé : les inscrits verront qu’il n’a plus lieu.",
  deleted: "Brouillon supprimé.",
};
