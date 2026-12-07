import { isApiError } from "../../core/errors.js";
import { fetchEvent } from "../../model/event/eventService.js";
import { EventDetailView } from "../../view/event/EventDetailView.js";
import { PageLoader } from "../PageLoader.js";
import { EventRegistrationController } from "./EventRegistrationController.js";
import { RoutePlannerController } from "./RoutePlannerController.js";

/** @typedef {import("../../model/event/event.js").Event} Event */

export class EventDetailController {
  /** @param {{ view?: Pick<EventDetailView, "isReady" | "bind" | "showLoading" | "endLoading" | "showEvent" | "showNotFound" | "showError">
   *   & import("./RoutePlannerController.js").RoutePlannerView & import("./EventRegistrationController.js").RegistrationView,
   * loadEvent?: typeof fetchEvent, routePlanner?: RoutePlannerController, registration?: EventRegistrationController }
   * & Omit<ConstructorParameters<typeof RoutePlannerController>[0], "view">} [options] */
  constructor({ view = new EventDetailView(), loadEvent = fetchEvent, routePlanner, registration, ...plannerOptions } = {}) {
    this.view = view;
    this.loadEvent = loadEvent;
    this.routePlanner = routePlanner ?? new RoutePlannerController({ view, ...plannerOptions });
    this.registration = registration ?? new EventRegistrationController({ view, loadEvent });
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
    this.registration.bind(signal);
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
    void this.registration.show(event);
  }
}
