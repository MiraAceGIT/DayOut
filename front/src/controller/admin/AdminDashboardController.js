import { fetchAdminStats } from "../../model/admin/adminService.js";
import { PageLoader } from "../PageLoader.js";

export class AdminDashboardController {
  /** @param {{ view: import("../../view/admin/AdminDashboardView.js").AdminDashboardView, loadStats?: typeof fetchAdminStats }} options */
  constructor({ view, loadStats = fetchAdminStats }) {
    this.view = view;
    this.loadStats = loadStats;
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  async start({ signal } = {}) {
    if (!this.view.isReady) return;
    await new PageLoader(this.view, { signal }).run((s) => this.loadStats({ signal: s }), {
      onSuccess: (stats) => this.view.showStats(stats),
    });
  }
}
