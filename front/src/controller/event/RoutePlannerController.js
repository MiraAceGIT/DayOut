import { isApiError } from "../../core/errors.js";
import { currentPosition, geolocationNotDenied } from "../../core/geolocation.js";
import { reverseGeocode as reverseGeocodeIgn } from "../../model/address/addressService.js";
import { originSession } from "../../model/address/originSession.js";
import { directionsUrl } from "../../model/route/directions.js";
import { fetchRoute } from "../../model/route/routeService.js";
import { currentSession } from "../../model/session/SessionStore.js";
import { LatestTask } from "../../shared/LatestTask.js";

/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {import("../../model/route/routeMapper.js").TravelMode} TravelMode */
/** @typedef {import("../../model/address/originSession.js").OriginPoint} OriginPoint */
/** @typedef {import("../../view/event/routePresenter.js").OriginKind} OriginKind */
/** @typedef {import("../../view/event/routePresenter.js").RouteErrorKind} RouteErrorKind */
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
 * Départ : le point déjà choisi dans la session (accueil), sinon la position de l'appareil (sauf refus),
 * avec l'école de l'utilisateur connecté en attendant.
 */
export class RoutePlannerController {
  /** @param {{ view: RoutePlannerView, loadRoute?: typeof fetchRoute, getPosition?: typeof currentPosition,
   *   canLocate?: typeof geolocationNotDenied, reverseGeocode?: typeof reverseGeocodeIgn,
   *   sessionStore?: typeof currentSession, session?: typeof originSession }} options */
  constructor({ view, loadRoute = fetchRoute, getPosition = currentPosition, canLocate = geolocationNotDenied,
    reverseGeocode = reverseGeocodeIgn, sessionStore = currentSession, session = originSession }) {
    this.view = view;
    this.loadRoute = loadRoute;
    this.getPosition = getPosition;
    this.canLocate = canLocate;
    this.reverseGeocode = reverseGeocode;
    this.sessionStore = sessionStore;
    this.session = session;
    /** @type {Event|null} */
    this.event = null;
    /** @type {TravelMode} */
    this.mode = "transit";
    /** @type {OriginPoint|null} */
    this.origin = null;
    /** @type {OriginKind} */
    this.originKind = "none";
    /** @type {AbortSignal|undefined} */
    this.signal = undefined;
    this.locating = new LatestTask();
    this.routing = new LatestTask();
    this.namings = new LatestTask();
  }

  /** @param {AbortSignal} [signal] */
  bind(signal) {
    this.signal = signal;
    this.view.bindRoutePlanner({ onUseMyPosition: () => this.useMyPosition(), onTravelModeChange: (mode) => this.changeMode(mode) }, signal);
    this.view.showTravelMode(this.mode);
    signal?.addEventListener("abort", () => {
      this.locating.cancel();
      this.routing.cancel();
      this.namings.cancel();
    }, { once: true });
  }

  /** @param {Event} event */
  async show(event) {
    this.event = event;
    if (this.origin !== null && this.originKind !== "school") {
      this.showOrigin();
      return this.calculate();
    }
    const known = this.session.origin;
    if (known) {
      this.setOrigin(known, known.source === "device" ? "device" : "point");
      if (!known.label) void this.nameOrigin(known);
      return this.calculate();
    }
    const school = this.sessionStore.user?.school ?? null;
    if (school?.position) this.setOrigin({ ...school.position, label: school.shortName }, "school");
    else this.setOrigin(null, "none");
    void this.locate({ manual: false });
    return this.calculate();
  }

  /** @param {TravelMode} mode */
  async changeMode(mode) {
    if (mode === this.mode) return;
    this.mode = mode;
    this.view.showTravelMode(mode);
    this.showLink();
    await this.calculate();
  }

  useMyPosition() {
    return this.locate({ manual: true });
  }

  /** Sans clic, un échec reste silencieux : le départ de l'école (ou l'invitation) reste affiché. */
  /** @param {{ manual: boolean }} options */
  async locate({ manual }) {
    if (!this.event) return;
    const task = this.locating.start();
    if (!manual && !(await this.canLocate())) return;
    if (!task.isCurrent() || this.signal?.aborted) return;
    this.view.showLocating("locating");
    /** @type {{ lat: number, lng: number }} */
    let position;
    try {
      position = await this.getPosition();
    } catch {
      if (task.isCurrent() && !this.signal?.aborted) this.view.showLocating(manual ? "failed" : null);
      return;
    }
    if (!task.isCurrent() || this.signal?.aborted) return;
    this.view.showLocating(null);
    const point = { lat: position.lat, lng: position.lng, source: "device" };
    this.session.origin = point;
    this.setOrigin(point, "device");
    await Promise.all([this.calculate(), this.nameOrigin(point)]);
  }

  /** Adresse la plus proche (IGN, position arrondie à ~10 m), affichée et gardée pour les autres pages. */
  /** @param {OriginPoint} point */
  async nameOrigin(point) {
    const task = this.namings.start();
    try {
      const label = await this.reverseGeocode(point, { signal: task.signal });
      if (!label || !task.isCurrent() || this.origin !== point) return;
      const named = { ...point, label };
      this.origin = named;
      if (this.session.origin === point) this.session.origin = named;
      this.showOrigin();
    } catch {
    }
  }

  /** @param {OriginPoint|null} origin @param {OriginKind} kind */
  setOrigin(origin, kind) {
    this.origin = origin;
    this.originKind = kind;
    this.showOrigin();
    this.showLink();
  }

  showOrigin() {
    this.view.showOrigin(this.originKind, this.origin?.label ?? null);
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
    const origin = { lat: this.origin.lat, lng: this.origin.lng };
    this.view.showRouteLoading();
    try {
      const route = await this.loadRoute(event.id, this.mode, origin, { signal });
      if (task.isCurrent() && !signal.aborted) this.view.showRoute(route, origin);
    } catch (error) {
      if (task.isCurrent() && !signal.aborted) this.view.showRouteError(routeErrorKind(error));
    }
  }
}
