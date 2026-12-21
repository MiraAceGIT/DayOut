import { routeUrl } from "../../core/routes.js";
import { h } from "../../shared/dom.js";
import { formatDate } from "../../shared/format.js";
import { confirmDialog } from "../components/dialog/dialog.js";
import { LEVEL_LABELS, LEVEL_TONES } from "../reliability/reliabilityPresenter.js";
import { openAbsencesDialog } from "./absencesDialog.js";
import { adminErrorMessage, deleteConfirmation, ROLE_LABELS, roleConfirmation, suspendConfirmation, usersRange } from "./adminMessages.js";

/** @typedef {import("../../model/admin/adminService.js").AdminUser} AdminUser */
/** @typedef {import("../../model/admin/adminService.js").AdminUserPage} AdminUserPage */
/** @typedef {import("../../model/admin/adminService.js").Role} Role */
/** @typedef {import("../../model/reliability/reliability.js").AdminReliability} AdminReliability */
/** @typedef {import("../../model/reliability/reliability.js").Absence} Absence */
/**
 * @typedef {{ onRole: (user: AdminUser, role: Role) => void, onSuspend: (user: AdminUser) => void, onDelete: (user: AdminUser) => void,
 *   onAbsences: (user: AdminUser) => void }} RowHandlers
 */

export class AdminUsersView {
  /** @param {ParentNode} root */
  constructor(root) {
    this.form = /** @type {HTMLFormElement} */ (root.querySelector("#admin-users-filters"));
    this.school = /** @type {HTMLSelectElement} */ (root.querySelector("#admin-users-school"));
    this.table = /** @type {HTMLElement} */ (root.querySelector("#admin-users-table"));
    this.rows = /** @type {HTMLElement} */ (root.querySelector("#admin-users-rows"));
    this.pages = /** @type {HTMLElement} */ (root.querySelector("#admin-users-pages"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#admin-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#admin-error"));
  }

  get isReady() {
    return Boolean(this.form && this.school && this.table && this.rows && this.pages && this.status && this.error);
  }

  /** Filtres de l'URL dans le formulaire (GET : le routeur recharge la page avec les nouveaux parametres). @param {URLSearchParams} params */
  showFilters(params) {
    for (const name of ["q", "role", "schoolId"]) {
      const field = this.form.elements.namedItem(name);
      if (field instanceof HTMLInputElement || field instanceof HTMLSelectElement) field.value = params.get(name) ?? "";
    }
  }

  /** @param {{ id: string, name: string, shortName: string|null }[]} schools @param {string|null} selected */
  showSchools(schools, selected) {
    this.school.append(...schools.map((s) => h("option", { value: s.id }, s.shortName ?? s.name)));
    this.school.value = selected ?? "";
  }

  showLoading() {
    this.table.setAttribute("aria-busy", "true");
    this.status.textContent = "Chargement des utilisateurs…";
    this.error.textContent = "";
  }

  endLoading() {
    this.table.setAttribute("aria-busy", "false");
  }

  /** Ligne de l'admin connecte (`selfId`) sans actions : le serveur les refuse (OWN_ACCOUNT).
   * @param {AdminUserPage} page @param {URLSearchParams} params @param {RowHandlers} handlers @param {string|null} selfId */
  showUsers(page, params, handlers, selfId) {
    this.rows.replaceChildren(...page.items.map((user) => this.row(user, handlers, user.id === selfId)));
    this.status.textContent = usersRange(page.offset, page.items.length, page.total);
    const link = (/** @type {number} */ offset, /** @type {string} */ label) => {
      const url = new URL(routeUrl("/admin/users"));
      url.search = params.toString();
      url.searchParams.set("offset", String(offset));
      return h("a", { class: "button button--secondary button--small", href: url.href }, label);
    };
    this.pages.replaceChildren(h("span", {},
      page.offset > 0 ? link(Math.max(0, page.offset - page.limit), "Précédent") : null,
      page.hasMore ? link(page.offset + page.limit, "Suivant") : null));
  }

  /** @param {AdminUser} user @param {RowHandlers} handlers @param {boolean} self */
  row(user, { onRole, onSuspend, onDelete, onAbsences }, self) {
    const name = `${user.firstName} ${user.lastName}`;
    // Fiabilite (D14) : pastille de niveau seule ; un clic ouvre les absences du membre.
    const reliability = h("span", { class: `pill pill--${LEVEL_TONES[user.reliabilityLevel]}` }, LEVEL_LABELS[user.reliabilityLevel]);
    const role = /** @type {HTMLSelectElement} */ (h("select", { class: "input", "aria-label": `Rôle de ${name}` },
      Object.entries(ROLE_LABELS).map(([value, label]) => h("option", { value, selected: value === user.role }, label))));
    role.addEventListener("change", () => onRole(user, /** @type {Role} */ (role.value)));

    return h("tr", {},
      h("td", {}, name),
      h("td", {}, user.email),
      h("td", {}, user.schoolName ?? "—"),
      h("td", {}, self ? ROLE_LABELS[user.role] : role),
      h("td", {}, user.suspended ? "Suspendu" : "Actif"),
      h("td", {}, formatDate(user.createdAt, { options: { dateStyle: "medium" } })),
      h("td", { class: "admin-table__reliability" }, self ? reliability : h("button", {
        class: "admin-reliability-button", type: "button", onClick: () => onAbsences(user),
        "aria-label": `Fiabilité de ${name} : ${LEVEL_LABELS[user.reliabilityLevel]}. Voir les absences`,
      }, reliability)),
      h("td", { class: "admin-table__actions" }, self ? "Ton compte" : [
        h("button", { class: "button button--secondary button--small", type: "button", onClick: () => onSuspend(user) },
          user.suspended ? "Réactiver" : "Suspendre"),
        h("button", { class: "button button--secondary button--small", type: "button", onClick: () => onDelete(user) }, "Supprimer")]),
    );
  }

  /** @param {AdminUser} user @param {Role} role @returns {Promise<boolean>} */
  confirmRoleChange(user, role) {
    return confirmDialog(roleConfirmation(user, role));
  }

  /** @param {AdminUser} user @returns {Promise<boolean>} */
  confirmSuspend(user) {
    return confirmDialog(suspendConfirmation(user));
  }

  /** @param {AdminUser} user @returns {Promise<boolean>} */
  confirmDelete(user) {
    return confirmDialog(deleteConfirmation(user));
  }

  /**
   * Fenetre des absences ; resout true si une correction a ete faite.
   * @param {AdminUser} user @param {AdminReliability} sheet @param {(absence: Absence, reason: string) => Promise<AdminReliability>} onCorrect
   */
  showAbsences(user, sheet, onCorrect) {
    return openAbsencesDialog({ user, sheet, onCorrect });
  }

  /** @param {unknown} error */
  showActionError(error) {
    this.showError(adminErrorMessage(error));
  }

  /** @param {string} message */
  showError(message) {
    this.status.textContent = "";
    this.error.textContent = message;
  }
}
