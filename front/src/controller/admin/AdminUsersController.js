import { isApiError, messageFor } from "../../core/errors.js";
import { deleteAdminUser, fetchAdminUsers, updateAdminUser } from "../../model/admin/adminService.js";
import { fetchSchools } from "../../model/school/schoolService.js";
import { currentSession } from "../../model/session/SessionStore.js";
import { adminRefusal, ROLE_LABELS } from "../../view/admin/adminMessages.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/admin/adminService.js").AdminUser} AdminUser */
/** @typedef {import("../../model/admin/adminService.js").Role} Role */

/** Liste filtree par l'URL ; chaque action est confirmee, puis la page est relue. */
export class AdminUsersController {
  /**
   * @param {{ view: import("../../view/admin/AdminUsersView.js").AdminUsersView, params: URLSearchParams,
   *   api?: { fetchUsers: typeof fetchAdminUsers, updateUser: typeof updateAdminUser, deleteUser: typeof deleteAdminUser, fetchSchools: typeof fetchSchools },
   *   selfId?: string|null }} options
   */
  constructor({ view, params, api = { fetchUsers: fetchAdminUsers, updateUser: updateAdminUser, deleteUser: deleteAdminUser, fetchSchools },
    selfId = currentSession.user?.id ?? null }) {
    this.view = view;
    this.params = params;
    this.selfId = selfId;
    this.api = api;
    /** @type {AbortSignal | undefined} */
    this.signal = undefined;
    this.loader = new PageLoader(view);
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  async start({ signal } = {}) {
    if (!this.view.isReady) return;
    this.signal = signal;
    this.loader = new PageLoader(this.view, { signal });
    this.view.showFilters(this.params);
    this.api.fetchSchools({ signal })
      .then((schools) => this.view.showSchools(schools, this.params.get("schoolId")))
      .catch((err) => console.warn("Impossible de charger les écoles pour le filtre :", err)); // filtre ecole facultatif
    await this.load();
  }

  async load() {
    await this.loader.run((signal) => this.api.fetchUsers(this.params, { signal }), {
      onSuccess: (page) => this.view.showUsers(page, this.params, {
        onRole: (user, role) => this.changeRole(user, role),
        onSuspend: (user) => this.toggleSuspended(user),
        onDelete: (user) => this.remove(user),
      }, this.selfId),
    });
  }

  /** @param {AdminUser} user @param {Role} role */
  changeRole(user, role) {
    return this.act(`Passer ${user.firstName} ${user.lastName} en « ${ROLE_LABELS[role]} » ?`, () => this.api.updateUser(user.id, { role }));
  }

  /** @param {AdminUser} user */
  toggleSuspended(user) {
    const question = user.suspended
      ? `Réactiver le compte de ${user.firstName} ${user.lastName} ?`
      : `Suspendre le compte de ${user.firstName} ${user.lastName} ? Il sera déconnecté et ne pourra plus se connecter.`;
    return this.act(question, () => this.api.updateUser(user.id, { suspended: !user.suspended }));
  }

  /** @param {AdminUser} user */
  remove(user) {
    return this.act(`Supprimer définitivement le compte de ${user.firstName} ${user.lastName} ? Cette action est irréversible.`,
      () => this.api.deleteUser(user.id));
  }

  /** Confirmation, action, puis relecture (annuler remet aussi le select de role a sa valeur). @param {string} question @param {() => Promise<unknown>} action */
  async act(question, action) {
    let failure = null;
    if (this.view.confirm(question)) {
      try {
        await action();
      } catch (error) {
        failure = error;
      }
    }
    if (this.signal?.aborted) return;
    await this.load();
    if (failure) this.view.showError((isApiError(failure) && adminRefusal(failure.code)) || messageFor(failure));
  }
}
