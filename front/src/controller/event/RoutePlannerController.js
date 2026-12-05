import { isApiError } from "../../core/errors.js";
import { currentPosition } from "../../core/geolocation.js";
import { directionsUrl } from "../../model/route/directions.js";
import { fetchRoute } from "../../model/route/routeService.js";
import { currentSession } from "../../model/session/SessionStore.js";
import { LatestTask } from "../../shared/LatestTask.js";

/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {import("../../model/route/routeMapper.js").TravelMode} TravelMode */
/** @typedef {import("../../view/event/routePresenter.js").OriginKind} OriginKind */
/** @typedef {import("../../view/event/routePresenter.js").RouteErrorKind} RouteErrorKind */
/** @typedef {{ lat: number, lng: number }} Position */
/** @typedef {Pick<import("../../view/event/EventDetailView.js").EventDetailView, "bindRoutePlanner" | "showTravelMode" | "showOrigin"
 *   | "showDirectionsLink" | "showLocating" | "showRouteLoading" | "showRoute" | "showRouteError">} RoutePlannerView */

/** @param {unknown} error @returns {RouteErrorKind} */
export function routeErrorKind(error) {
  if (!isApiError(error)) return "failed";
  if (error.code === "ROUTE_NOT_FOUND") return "notFound";
  if (error.code === "EVENT_LOCATION_MISSING") return "noLocation";
  if (error.status === 503 || error.status === 429 || error.type === "network" || error.type === "timeout") return "unavailable";
  return "failed";
}

/**
 * Bloc « Y aller » : mode de transport, point de départ et itinéraire calculé par l'API.
 * La position n'est lue que sur demande ; par défaut on part de l'école de l'utilisateur connecté.
 */
export class RoutePlannerController {
  /** @param {{ view: RoutePlannerView, loadRoute?: typeof fetchRoute, getPosition?: typeof currentPosition,
   *   sessionStore?: typeof currentSession }} options */
  constructor({ view, loadRoute = fetchRoute, getPosition = currentPosition, sessionStore = currentSession }) {
    this.view = view;
    this.loadRoute = loadRoute;
    this.getPosition = getPosition;
    this.sessionStore = sessionStore;
    /** @type {Event|null} */
    this.event = null;
    /** @type {TravelMode} */
    this.mode = "transit";
    /** @type {Position|null} */
    this.origin = null;
    /** @type {AbortSignal|undefined} */
    this.signal = undefined;
    this.locating = new LatestTask();
    this.routing = new LatestTask();
  }

  /** @param {AbortSignal} [signal] */
  bind(signal) {
    this.signal = signal;
    this.view.bindRoutePlanner({ onUseMyPosition: () => this.useMyPosition(), onTravelModeChange: (mode) => this.changeMode(mode) }, signal);
    this.view.showTravelMode(this.mode);
  }

  /** @param {Event} event */
  async show(event) {
    this.event = event;
    this.locating.cancel();
    this.view.showLocating(null);
    const school = this.sessionStore.user?.school ?? null;
    if (this.origin === null && school?.position) {
      this.setOrigin(school.position, "school", school.shortName);
    } else {
      this.setOrigin(this.origin, this.origin === null ? "none" : "located");
    }
    await this.calculate();
  }

  /** @param {TravelMode} mode */
  async changeMode(mode) {
    if (mode === this.mode) return;
    this.mode = mode;
    this.view.showTravelMode(mode);
    this.showLink();
    await this.calculate();
  }

  async useMyPosition() {
    if (!this.event) return;
    const task = this.locating.start();
    this.view.showLocating("locating");
    try {
      const position = await this.getPosition();
      if (!task.isCurrent() || this.signal?.aborted) return;
      this.view.showLocating(null);
      this.setOrigin(position, "located");
      await this.calculate();
    } catch {
      if (task.isCurrent() && !this.signal?.aborted) this.view.showLocating("failed");
    }
  }

  /** @param {Position|null} origin @param {OriginKind} kind @param {string|null} [schoolName] */
  setOrigin(origin, kind, schoolName = null) {
    this.origin = origin;
    this.view.showOrigin(kind, schoolName);
    this.showLink();
  }

  showLink() {
    if (this.event) this.view.showDirectionsLink(directionsUrl(this.event, { mode: this.mode, origin: this.origin }));
  }

  async calculate() {
    const event = this.event;
    if (!event) return;
    const task = this.routing.start();
    if (!event.position) return this.view.showRouteError("noLocation");
    if (!this.origin) return this.view.showRouteError("noOrigin");

    const signal = this.signal ? AbortSignal.any([this.signal, task.signal]) : task.signal;
    const origin = this.origin;
    this.view.showRouteLoading();
    try {
      const route = await this.loadRoute(event.id, this.mode, origin, { signal });
      if (task.isCurrent() && !signal.aborted) this.view.showRoute(route, origin);
    } catch (error) {
      if (task.isCurrent() && !signal.aborted) this.view.showRouteError(routeErrorKind(error));
    }
  }
}
