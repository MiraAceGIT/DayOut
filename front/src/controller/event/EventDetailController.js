import { isApiError } from "../../core/errors.js";
import { fetchEvent } from "../../model/event/eventService.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/event/event.js").Event} Event */

/** @typedef {Pick<import("../../view/event/EventDetailView.js").EventDetailView,
 *   "isReady" | "bind" | "showLoading" | "endLoading" | "showEvent" | "showNotFound" | "showError"
 * >} EventDetailViewPort */

export class EventDetailController {
  /** @param {{ view: EventDetailViewPort, loadEvent?: typeof fetchEvent,
   *   routePlanner: Pick<import("./RoutePlannerController.js").RoutePlannerController, "bind" | "show">,
   *   weather?: Pick<import("./WeatherController.js").WeatherController, "bind" | "show"> | null,
   *   planningPicker?: Pick<import("./PlanningPickerController.js").PlanningPickerController, "bind" | "show"> | null,
   *   registration?: Pick<import("./EventRegistrationController.js").EventRegistrationController, "bind" | "show"> | null }} options */
  constructor({ view, loadEvent = fetchEvent, routePlanner, weather = null, planningPicker = null, registration = null }) {
    this.view = view;
    this.loadEvent = loadEvent;
    this.routePlanner = routePlanner;
    this.weather = weather;
    this.planningPicker = planningPicker;
    this.registration = registration;
    this.loader = new PageLoader(view);
    /** @type {string|null} */
    this.id = null;
    this.started = false;
  }

  /** @param {{ id?: string|null, signal?: AbortSignal }} [options] */
  async start({ id = null, signal } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.loader = new PageLoader(this.view, { signal });
    this.id = id || null;
    this.view.bind({ onRetry: () => this.load() }, signal);
    this.routePlanner.bind(signal);
    this.weather?.bind(signal);
    this.planningPicker?.bind(signal);
    this.registration?.bind(signal);
    if (this.id === null) {
      this.view.showNotFound();
      this.view.endLoading();
      return;
    }
    await this.load();
  }

  async load() {
    const id = this.id;
    if (id === null) return;
    await this.loader.run((signal) => this.loadEvent(id, { signal }), {
      onSuccess: (event) => this.showEvent(event),
      onError: (error) => {
        if (!isApiError(error) || error.status !== 404) return false;
        this.view.showNotFound();
        return true;
      },
    });
  }

  /** @param {Event} event */
  showEvent(event) {
    this.view.showEvent(event);
    void this.routePlanner.show(event);
    void this.weather?.show(event);
    this.planningPicker?.show(event);
    void this.registration?.show(event);
  }
}
