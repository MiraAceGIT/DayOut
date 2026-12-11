import { isApiError, messageFor } from "../../core/errors.js";

/** @typedef {import("../../model/admin/adminService.js").AdminUser} AdminUser */
/** @typedef {import("../../model/admin/adminService.js").Role} Role */

export const ROLE_LABELS = { participant: "Participant", creator: "Créateur", admin: "Administrateur" };

/** @param {AdminUser} user @param {Role} role */
export function roleQuestion(user, role) {
  return `Passer ${user.firstName} ${user.lastName} en « ${ROLE_LABELS[role]} » ?`;
}

/** @param {AdminUser} user */
export function suspendQuestion(user) {
  return user.suspended
    ? `Réactiver le compte de ${user.firstName} ${user.lastName} ?`
    : `Suspendre le compte de ${user.firstName} ${user.lastName} ? Il sera déconnecté et ne pourra plus se connecter.`;
}

/** @param {AdminUser} user */
export function deleteQuestion(user) {
  return `Supprimer définitivement le compte de ${user.firstName} ${user.lastName} ? Cette action est irréversible.`;
}

/** @param {unknown} error */
export function adminErrorMessage(error) {
  return (isApiError(error) && adminRefusal(error.code)) || messageFor(error);
}

/** Refus de l'API sur une action du back-office (codes : back/docs/openapi/admin.yaml). */
const REFUSALS = {
  OWN_ACCOUNT: "Tu ne peux pas modifier, suspendre ou supprimer ton propre compte.",
  LAST_ADMIN: "Il doit toujours rester au moins un administrateur actif.",
  CONFLICT: "Ce compte a encore des événements ou des actions de modération : supprime-les d'abord, ou suspends le compte.",
  EMAIL_DOMAIN_NOT_ALLOWED: "Le domaine e-mail de ce compte n'est pas autorisé : il ne peut pas perdre le rôle administrateur.",
  USER_NOT_FOUND: "Ce compte n'existe plus. Recharge la page.",
};

/** @param {string|null|undefined} code @returns {string|null} */
export function adminRefusal(code) {
  return (code && REFUSALS[/** @type {keyof typeof REFUSALS} */ (code)]) || null;
}

/** @param {number} offset @param {number} shown @param {number} total */
export function usersRange(offset, shown, total) {
  if (total === 0) return "Aucun utilisateur ne correspond.";
  return `${offset + 1}–${offset + shown} sur ${total} utilisateur${total > 1 ? "s" : ""}`;
}
