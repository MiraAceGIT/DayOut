import { isApiError } from "../../core/errors.js";
import { currentPosition } from "../../core/geolocation.js";
import { fetchEvent } from "../../model/event/eventService.js";
import { currentSession } from "../../model/session/SessionStore.js";
import { directionLinks } from "../../model/transit/directions.js";
import { fetchRoute } from "../../model/transit/routingService.js";
import { fetchJourney } from "../../model/transit/transitService.js";
import { LatestTask } from "../../shared/LatestTask.js";
import { EventDetailView } from "../../view/event/EventDetailView.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {import("../../model/session/sessionMapper.js").SessionSchool} SessionSchool */
/** @typedef {import("../../model/transit/routingService.js").Route} Route */
/** @typedef {import("../../model/transit/routingService.js").RoutingProfile} RoutingProfile */
/** @typedef {import("../../model/transit/directions.js").TravelMode} TravelMode */

/** @type {Record<Exclude<TravelMode, "transit">, RoutingProfile>} */
const ROUTING_PROFILES = { walking: "foot", bicycling: "bike", driving: "car" };

export const ROUTE_ERRORS = {
  transit: "Itinéraire en transports en commun indisponible pour le moment. Essaie à pied, à vélo ou en voiture.",
  street: "Impossible de calculer l'itinéraire.",
};

export class EventDetailController {
  /** @param {{ view?: Pick<EventDetailView, "isReady" | "bind" | "showLoading" | "endLoading" | "showEvent" | "showNotFound" | "showError"
   *   | "showDirections" | "showLocating" | "showRoute" | "showJourney" | "showRouteLoading" | "showRouteError"
   *   | "showTravelMode">,
   * loadEvent?: typeof fetchEvent, getPosition?: typeof currentPosition,
   * loadRoute?: typeof fetchRoute, loadJourney?: typeof fetchJourney, sessionStore?: typeof currentSession }} [options] */
  constructor({ view = new EventDetailView(), loadEvent = fetchEvent, getPosition = currentPosition, loadRoute = fetchRoute,
    loadJourney = fetchJourney, sessionStore = currentSession } = {}) {
    this.view = view;
    this.loadEvent = loadEvent;
    this.getPosition = getPosition;
    this.loadRoute = loadRoute;
    this.loadJourney = loadJourney;
    this.sessionStore = sessionStore;
    this.loader = new PageLoader(view);
    /** @type {string|null} */
    this.id = null;
    /** @type {Event|null} */
    this.event = null;
    /** @type {{ lat: number, lng: number }|null} */
    this.userPosition = null;
    /** @type {AbortSignal|undefined} */
    this.signal = undefined;
    this.locating = new LatestTask();
    this.routing = new LatestTask();
    /** @type {TravelMode} */
    this.travelMode = "transit";
    /** @type {{ lat: number, lng: number }|null} */
    this.routeOrigin = null;
    this.started = false;
  }

  /** @param {{ id?: string|null, signal?: AbortSignal }} [options] */
  async start({ id = null, signal } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.signal = signal;
    this.loader = new PageLoader(this.view, { signal });
    this.id = id || null;
    this.view.bind({ onRetry: () => this.load(), onUseMyPosition: () => this.useMyPosition(), onTravelModeChange: (mode) => this.changeTravelMode(mode) }, signal);
    this.view.showTravelMode?.(this.travelMode);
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

    // Essayer d'utiliser la position de l'utilisateur automatiquement
    this.tryAutoLocate(event);
  }

  /** @param {Event} event */
  async tryAutoLocate(event) {
    const task = this.locating.start();
    this.view.showLocating("locating");
    this.view.showRouteLoading?.();

    try {
      const position = await this.getPosition({ timeout: 5000 });
      if (!task.isCurrent() || this.signal?.aborted) return;

      this.userPosition = position;
      this.view.showLocating(null);
      this.view.showDirections(directionLinks(event, position), "located");

      // Calculer et afficher l'itinéraire
      if (event.position) {
        await this.calculateRoute(position, event.position);
      }
    } catch {
      // Géolocalisation refusée ou indisponible : fallback sur l'école ou device
      if (!task.isCurrent() || this.signal?.aborted) return;

      const school = this.userSchool;
      const origin = school?.position ?? null;
      const originMode = origin ? "school" : "device";
      this.view.showLocating(null);
      this.view.showDirections(directionLinks(event, origin), originMode, school?.shortName ?? null);

      // Si on a l'école, calculer l'itinéraire depuis l'école
      if (origin && event.position) {
        await this.calculateRoute(origin, event.position);
      } else {
        this.view.showRouteError?.("Position indisponible. Active la géolocalisation pour voir l'itinéraire.");
      }
    }
  }

  /** @param {TravelMode} mode */
  async changeTravelMode(mode) {
    if (mode === this.travelMode) return;
    this.travelMode = mode;
    this.view.showTravelMode?.(mode);
    const destination = this.event?.position;
    if (this.routeOrigin && destination) await this.calculateRoute(this.routeOrigin, destination);
  }

  /**
   * @param {{ lat: number, lng: number }} origin
   * @param {{ lat: number, lng: number }} destination
   */
  async calculateRoute(origin, destination) {
    const event = this.event;
    if (!event) return;
    this.routeOrigin = origin;
    const mode = this.travelMode;
    const task = this.routing.start();
    const signal = this.signal ? AbortSignal.any([this.signal, task.signal]) : task.signal;
    this.view.showRouteLoading?.();
    try {
      if (mode === "transit") {
        const journey = await this.loadJourney(event.id, origin, { signal });
        if (task.isCurrent() && !signal.aborted) this.view.showJourney?.(journey, origin);
        return;
      }
      const route = await this.loadRoute(origin, destination, { profile: ROUTING_PROFILES[mode], signal });
      if (!task.isCurrent() || signal.aborted) return;
      if (route) this.view.showRoute?.(route, origin, mode);
      else this.view.showRouteError?.(ROUTE_ERRORS.street);
    } catch {
      if (task.isCurrent() && !signal.aborted) this.view.showRouteError?.(mode === "transit" ? ROUTE_ERRORS.transit : ROUTE_ERRORS.street);
    }
  }

  async useMyPosition() {
    const event = this.event;
    if (!event) return;
    const task = this.locating.start();
    this.view.showLocating("locating");
    this.view.showRouteLoading?.();
    try {
      const position = await this.getPosition();
      if (!task.isCurrent() || this.signal?.aborted) return;
      this.userPosition = position;
      this.view.showLocating(null);
      this.view.showDirections(directionLinks(event, position), "located");

      // Recalculer l'itinéraire avec la nouvelle position
      if (event.position) {
        await this.calculateRoute(position, event.position);
      }
    } catch {
      if (task.isCurrent() && !this.signal?.aborted) {
        this.view.showLocating("failed");
        this.view.showRouteError?.("Position indisponible.");
      }
    }
  }
}
