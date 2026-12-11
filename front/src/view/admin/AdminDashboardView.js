import { h } from "../../shared/dom.js";
import { ROLE_LABELS } from "./adminMessages.js";

/** @typedef {import("../../model/admin/adminService.js").AdminStats} AdminStats */

export class AdminDashboardView {
  /** @param {ParentNode} root */
  constructor(root) {
    this.stats = /** @type {HTMLElement} */ (root.querySelector("#admin-stats"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#admin-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#admin-error"));
  }

  get isReady() {
    return Boolean(this.stats && this.status && this.error);
  }

  showLoading() {
    this.stats.setAttribute("aria-busy", "true");
    this.status.textContent = "Chargement…";
    this.error.textContent = "";
  }

  endLoading() {
    this.stats.setAttribute("aria-busy", "false");
  }

  /** @param {AdminStats} stats */
  showStats({ usersByRole, events, pendingReports }) {
    const tiles = [
      ...Object.entries(ROLE_LABELS).map(([role, label]) => [`${label}s`, usersByRole[/** @type {keyof typeof usersByRole} */ (role)]]),
      ["Événements", events],
      ["Signalements en attente", pendingReports],
    ];
    this.stats.replaceChildren(...tiles.map(([label, value]) =>
      h("div", { class: "admin-stats__tile" }, h("dt", {}, label), h("dd", {}, String(value ?? 0)))));
    this.status.textContent = "";
  }

  /** @param {string} message */
  showError(message) {
    this.status.textContent = "";
    this.error.textContent = message;
  }
}
