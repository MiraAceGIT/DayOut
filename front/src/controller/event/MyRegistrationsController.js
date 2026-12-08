import { fetchMyUpcomingRegistrations } from "../../model/eventRegistration/eventRegistrationService.js";
import { PageLoader } from "../PageLoader.js";

/** « Mes evenements a venir » : les evenements auxquels je suis inscrit, en cours compris, du plus proche au plus lointain. */
export class MyRegistrationsController {
  /**
   * @param {{ view: Pick<import("../../view/event/MyRegistrationsView.js").MyRegistrationsView,
   *     "isReady" | "showLoading" | "endLoading" | "showError" | "showRegistrations">,
   *   fetchUpcoming?: typeof fetchMyUpcomingRegistrations }} options
   */
  constructor({ view, fetchUpcoming = fetchMyUpcomingRegistrations }) {
    this.view = view;
    this.fetchUpcoming = fetchUpcoming;
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  async start({ signal } = {}) {
    if (!this.view.isReady) return;
    await new PageLoader(this.view, { signal }).run((s) => this.fetchUpcoming({ signal: s }), {
      onSuccess: (registrations) => this.view.showRegistrations(registrations),
    });
  }
}
