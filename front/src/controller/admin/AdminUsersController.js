import { deleteAdminUser, fetchAdminUsers, updateAdminUser } from "../../model/admin/adminService.js";
import { correctAbsence, fetchUserReliability } from "../../model/reliability/reliabilityService.js";
import { fetchSchools } from "../../model/school/schoolService.js";
import { currentSession } from "../../model/session/SessionStore.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/admin/adminService.js").AdminUser} AdminUser */
/** @typedef {import("../../model/admin/adminService.js").Role} Role */

/** Liste filtree par l'URL ; chaque action est confirmee, puis la page est relue. */
export class AdminUsersController {
  /**
   * @param {{ view: import("../../view/admin/AdminUsersView.js").AdminUsersView, params: URLSearchParams,
   *   api?: { fetchUsers: typeof fetchAdminUsers, updateUser: typeof updateAdminUser, deleteUser: typeof deleteAdminUser, fetchSchools: typeof fetchSchools,
   *     fetchReliability?: typeof fetchUserReliability, correctAbsence?: typeof correctAbsence },
   *   selfId?: string|null }} options
   */
  constructor({ view, params, api = { fetchUsers: fetchAdminUsers, updateUser: updateAdminUser, deleteUser: deleteAdminUser, fetchSchools },
    selfId = currentSession.user?.id ?? null }) {
    this.view = view;
    this.params = params;
    this.selfId = selfId;
    this.api = { fetchReliability: fetchUserReliability, correctAbsence, ...api };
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
        onAbsences: (user) => this.showAbsences(user),
      }, this.selfId),
    });
  }

  /** @param {AdminUser} user @param {Role} role */
  changeRole(user, role) {
    return this.act(() => this.view.confirmRoleChange(user, role), () => this.api.updateUser(user.id, { role }));
  }

  /** @param {AdminUser} user */
  toggleSuspended(user) {
    return this.act(() => this.view.confirmSuspend(user), () => this.api.updateUser(user.id, { suspended: !user.suspended }));
  }

  /** @param {AdminUser} user */
  remove(user) {
    return this.act(() => this.view.confirmDelete(user), () => this.api.deleteUser(user.id));
  }

  /** Fenetre des absences (D14) ; apres une correction, la liste est relue (score et niveau changent). @param {AdminUser} user */
  async showAbsences(user) {
    const { fetchReliability, correctAbsence: correct } = this.api;
    if (!fetchReliability || !correct) return;
    let sheet;
    try {
      sheet = await fetchReliability(user.id, { signal: this.signal });
    } catch (error) {
      if (!this.signal?.aborted) this.view.showActionError(error);
      return;
    }
    if (this.signal?.aborted) return;
    const changed = await this.view.showAbsences(user, sheet, (absence, reason) => correct(user.id, absence.registrationId, reason));
    if (changed && !this.signal?.aborted) await this.load();
  }

  /** Confirmation, action, puis relecture (annuler remet aussi le select de role a sa valeur). @param {() => Promise<boolean>} confirm @param {() => Promise<unknown>} action */
  async act(confirm, action) {
    let failure = null;
    if (await confirm()) {
      try {
        await action();
      } catch (error) {
        failure = error;
      }
    }
    if (this.signal?.aborted) return;
    await this.load();
    if (failure) this.view.showActionError(failure);
  }
}
