import { isApiError } from "../../core/errors.js";
import { currentPosition } from "../../core/geolocation.js";
import { fetchEvent } from "../../model/event/eventService.js";
import { currentSession } from "../../model/session/SessionStore.js";
import { directionLinks } from "../../model/transit/directions.js";
import { fetchTransitStops } from "../../model/transit/transitService.js";
import { LatestTask } from "../../shared/LatestTask.js";
import { EventDetailView } from "../../view/event/EventDetailView.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {import("../../model/session/sessionMapper.js").SessionSchool} SessionSchool */

export class EventDetailController {
  /** @param {{ view?: Pick<EventDetailView, "isReady" | "bind" | "showLoading" | "endLoading" | "showEvent" | "showNotFound" | "showError"
   *   | "showDirections" | "showLocating" | "showStops" | "showStopsMessage">,
   * loadEvent?: typeof fetchEvent, loadStops?: typeof fetchTransitStops, getPosition?: typeof currentPosition,
   * sessionStore?: typeof currentSession }} [options] */
  constructor({ view = new EventDetailView(), loadEvent = fetchEvent, loadStops = fetchTransitStops, getPosition = currentPosition, sessionStore = currentSession } = {}) {
    this.view = view;
    this.loadEvent = loadEvent;
    this.loadStops = loadStops;
    this.getPosition = getPosition;
    this.sessionStore = sessionStore;
    this.loader = new PageLoader(view);
    /** @type {string|null} */
    this.id = null;
    /** @type {Event|null} */
    this.event = null;
    /** @type {AbortSignal|undefined} */
    this.signal = undefined;
    this.locating = new LatestTask();
    this.started = false;
  }

  /** @param {{ id?: string|null, signal?: AbortSignal }} [options] */
  async start({ id = null, signal } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.signal = signal;
    this.loader = new PageLoader(this.view, { signal });
    this.id = id || null;
    this.view.bind({ onRetry: () => this.load(), onUseMyPosition: () => this.useMyPosition() }, signal);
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
    /** @type {Event|null} */
    let loaded = null;
    await this.loader.run((signal) => this.loadEvent(id, { signal }), {
      onSuccess: (event) => {
        loaded = event;
        this.showEvent(event);
      },
      onError: (error) => {
        if (!isApiError(error) || error.status !== 404) return false;
        this.view.showNotFound();
        return true;
      },
    });
    if (loaded) await this.showStops(loaded);
  }

  /** @returns {SessionSchool|null} */
  get userSchool() {
    return this.sessionStore.user?.school ?? null;
  }

  /** @param {Event} event */
  showEvent(event) {
    this.event = event;
    this.locating.cancel();
    this.view.showEvent(event);
    this.view.showLocating(null);
    // Utilisateur connecte avec une ecole localisee : depart depuis son ecole par defaut.
    const school = this.userSchool;
    const origin = school?.position ?? null;
    const originMode = origin ? "school" : "device";
    this.view.showDirections(directionLinks(event, origin), originMode, school?.shortName ?? null);
  }

  /** @param {Event} event */
  async showStops(event) {
    if (!event.position) {
      this.view.showStopsMessage("noPosition");
      return;
    }
    this.view.showStopsMessage("loading");
    try {
      const stops = await this.loadStops(event.id, { signal: this.signal });
      if (this.event === event && !this.signal?.aborted) this.view.showStops(stops);
    } catch {
      // Panne, 503, delai : la page reste utilisable, l'itineraire ne depend pas des arrets.
      if (this.event === event && !this.signal?.aborted) this.view.showStopsMessage("unavailable");
    }
  }

  async useMyPosition() {
    const event = this.event;
    if (!event) return;
    const task = this.locating.start();
    this.view.showLocating("locating");
    try {
      const position = await this.getPosition();
      if (!task.isCurrent() || this.signal?.aborted) return;
      this.view.showLocating(null);
      this.view.showDirections(directionLinks(event, position), "located");
    } catch {
      if (task.isCurrent() && !this.signal?.aborted) this.view.showLocating("failed");
    }
  }
}
