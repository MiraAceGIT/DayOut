import { isApiError, messageFor } from "../../core/errors.js";

/** @typedef {import("../../model/admin/adminService.js").AdminUser} AdminUser */
/** @typedef {import("../../model/admin/adminService.js").Role} Role */
/** @typedef {import("../components/dialog/dialog.js").DialogParagraph} DialogParagraph */

export const ROLE_LABELS = { participant: "Participant", creator: "Créateur", admin: "Administrateur" };

/**
 * Confirmation pour le changement de role.
 * @param {AdminUser} user @param {Role} role
 * @returns {{ title: string, message: DialogParagraph[], confirmLabel: string, cancelLabel: string, danger: boolean }}
 */
export function roleConfirmation(user, role) {
  return {
    title: "Changer le rôle",
    message: [
      ["Passer ", { strong: `${user.firstName} ${user.lastName}` }, ` en « ${ROLE_LABELS[role]} » ?`],
    ],
    confirmLabel: "Confirmer",
    cancelLabel: "Annuler",
    danger: false,
  };
}

/**
 * Confirmation pour la suspension ou reactivation d'un compte.
 * @param {AdminUser} user
 * @returns {{ title: string, message: DialogParagraph[], confirmLabel: string, cancelLabel: string, danger: boolean }}
 */
export function suspendConfirmation(user) {
  if (user.suspended) {
    return {
      title: "Réactiver le compte",
      message: [["Réactiver le compte de ", { strong: `${user.firstName} ${user.lastName}` }, " ?"]],
      confirmLabel: "Réactiver",
      cancelLabel: "Annuler",
      danger: false,
    };
  }
  return {
    title: "Suspendre le compte",
    message: [
      ["Suspendre le compte de ", { strong: `${user.firstName} ${user.lastName}` }, " ?"],
      "Il sera déconnecté et ne pourra plus se connecter.",
    ],
    confirmLabel: "Suspendre",
    cancelLabel: "Annuler",
    danger: true,
  };
}

/**
 * Confirmation pour la suppression d'un compte.
 * @param {AdminUser} user
 * @returns {{ title: string, message: DialogParagraph[], confirmLabel: string, cancelLabel: string, danger: boolean }}
 */
export function deleteConfirmation(user) {
  return {
    title: "Supprimer le compte",
    message: [
      ["Supprimer définitivement le compte de ", { strong: `${user.firstName} ${user.lastName}` }, " ?"],
      "Cette action est irréversible.",
    ],
    confirmLabel: "Supprimer",
    cancelLabel: "Annuler",
    danger: true,
  };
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
  ABSENCE_NOT_FOUND: "Cette absence n'existe plus. Ferme la fenêtre et rouvre-la.",
  ABSENCE_ALREADY_CORRECTED: "Cette absence a déjà été corrigée.",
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
