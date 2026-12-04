// Textes communs aux pages de compte (inscription, confirmation, connexion).

export const DEMO_LINK_INTRO = "Mode démo (aucun e-mail n'est réellement envoyé) : ";
export const DEMO_LINK_LABEL = "ouvrir le lien de confirmation";

/** 429 de l'API : attente annoncee par le serveur, arrondie a la minute superieure. @param {number|null} seconds */
export function rateLimitedText(seconds) {
  if (!Number.isFinite(seconds) || seconds === null || seconds <= 0) {
    return "Trop de tentatives depuis ce réseau. Réessaie un peu plus tard.";
  }
  const minutes = Math.ceil(seconds / 60);
  return `Trop de tentatives depuis ce réseau. Réessaie dans ${minutes} minute${minutes > 1 ? "s" : ""}.`;
}
