import { h } from "../../shared/dom.js";
import { setCover } from "../components/cover/cover.js";
import { icon } from "../components/icon/icon.js";
import { presentEventDetail } from "./eventDetailPresenter.js";
import { EventMiniMap } from "./eventMiniMap/EventMiniMap.js";
import { formatMinutes, formatRouteDistance, originMessage, ORIGIN_MESSAGES, presentJourney, presentJourneySection, TRAVEL_MODE_ICONS, TRAVEL_MODE_LABELS }
  from "./transitPresenter.js";

/** @typedef {import("../../model/transit/directions.js").TravelMode} TravelMode */
/** @typedef {import("../../model/transit/routingService.js").Route} Route */
/** @typedef {import("../../model/transit/journeyMapper.js").Journey} Journey */

export class EventDetailView {
  /** @param {HTMLElement} [root] @param {EventMiniMap} [miniMap] */
  constructor(root = /** @type {HTMLElement} */ (document.getElementById("app-root")), miniMap) {
    this.root = root;
    this.main = root;
    this.detail = /** @type {HTMLElement} */ (root.querySelector("#event-detail"));
    this.state = /** @type {HTMLElement} */ (root.querySelector("#event-state"));
    this.stateTitle = /** @type {HTMLElement} */ (root.querySelector("#event-state-title"));
    this.code = /** @type {HTMLElement} */ (root.querySelector("#event-state-code"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#event-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#event-error"));
    this.retry = /** @type {HTMLButtonElement} */ (root.querySelector("#event-retry"));
    this.miniMapEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-mini-map"));
    this.mapFigureEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-map-figure"));
    this.miniMap = miniMap ?? new EventMiniMap(this.miniMapEl);
    this.directionsEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-directions"));
    this.originEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-directions-origin"));
    this.directionsStatusEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-directions-status"));
    this.usePositionEl = /** @type {HTMLButtonElement|null} */ (root.querySelector("#event-use-position"));
    this.routeInfoEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-route-info"));
    this.routeStepsEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-route-steps"));
    this.travelModesEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-travel-modes"));
    for (const button of this.travelModesEl?.querySelectorAll("[data-mode]") ?? []) {
      const mode = /** @type {TravelMode} */ (button.getAttribute("data-mode"));
      if (mode in TRAVEL_MODE_ICONS) button.prepend(icon(TRAVEL_MODE_ICONS[mode], { size: 18 }));
    }
  }

  /** @param {string} selector @returns {HTMLElement} */
  el(selector) {
    return /** @type {HTMLElement} */ (this.root.querySelector(selector));
  }

  get isReady() {
    return Boolean(this.main && this.detail && this.state && this.stateTitle && this.code && this.status && this.error && this.retry);
  }

  /** @param {{ onRetry: () => void, onUseMyPosition?: () => void, onTravelModeChange?: (mode: TravelMode) => void }} handlers @param {AbortSignal} [signal] */
  bind({ onRetry, onUseMyPosition, onTravelModeChange }, signal) {
    this.retry.addEventListener("click", onRetry, { signal });
    if (onUseMyPosition) this.usePositionEl?.addEventListener("click", onUseMyPosition, { signal });
    if (onTravelModeChange) {
      this.travelModesEl?.addEventListener("click", (e) => {
        const button = /** @type {HTMLElement} */ (e.target).closest("[data-mode]");
        const mode = /** @type {TravelMode|undefined} */ (button?.getAttribute("data-mode") ?? undefined);
        if (mode && mode in TRAVEL_MODE_LABELS) onTravelModeChange(mode);
      }, { signal });
    }
    // La page est deposee : liberer Leaflet (sinon il continue a animer un conteneur detache).
    signal?.addEventListener("abort", () => this.miniMap.destroy(), { once: true });
  }

  showLoading() {
    this.main.setAttribute("aria-busy", "true");
    this.detail.hidden = true;
    this.state.hidden = false;
    this.code.hidden = true;
    this.stateTitle.textContent = "Détail de l’événement";
    this.status.textContent = "Chargement de l’événement…";
    this.error.textContent = "";
    this.retry.hidden = true;
    this.retry.disabled = true;
    this.miniMap.destroy();
    document.title = "Événement — DayOut";
  }

  endLoading() {
    this.main.setAttribute("aria-busy", "false");
    this.retry.disabled = false;
  }

  showNotFound() {
    this.detail.hidden = true;
    this.state.hidden = false;
    this.code.hidden = false;
    this.stateTitle.textContent = "Événement introuvable";
    this.status.textContent = "Cet événement n’existe pas ou n’est plus disponible.";
    this.error.textContent = "";
    this.retry.hidden = true;
    this.miniMap.destroy();
    document.title = "404 — Événement introuvable — DayOut";
    this.stateTitle.focus();
  }

  showError(message) {
    this.detail.hidden = true;
    this.state.hidden = false;
    this.code.hidden = true;
    this.stateTitle.textContent = "Impossible de charger l’événement";
    this.status.textContent = "";
    this.error.textContent = message;
    this.retry.hidden = false;
    this.miniMap.destroy();
    document.title = "Chargement impossible — DayOut";
    this.stateTitle.focus();
  }

  /** @param {import("./eventDetailPresenter.js").Event} event */
  showEvent(event) {
    const view = presentEventDetail(event);
    const text = (selector, value) => {
      for (const el of this.root.querySelectorAll(selector)) el.textContent = value;
    };
    text("#event-title", view.title);
    text("#event-venue", view.place);
    this.el("#event-date").replaceChildren(
      h("time", { datetime: view.when.datetime }, view.when.label),
      h("span", { class: "event-date__timezone event-note" }, "Heure de Paris"),
    );
    text("#event-address, #event-map-address", view.address);
    text("#event-map-name", view.place);
    text("#event-map-city", view.city);
    text("[data-event-creator-name]", view.creator.name);
    text("#event-creator-school", view.creator.school);
    text("#event-creator-description", view.creator.description);
    text("#event-creator-avatar", view.creator.initials);
    text("#event-description", view.description);
    text("#event-places", view.places);
    this.el("#event-places").setAttribute("data-availability", view.availability);
    text("#event-practical-summary", view.practicalSummary);
    text("#registration-title", view.price);
    text("#event-registration-count", view.registrations);
    const progress = /** @type {HTMLProgressElement} */ (this.el("#event-capacity"));
    progress.hidden = view.capacity === null;
    if (view.capacity !== null) {
      progress.max = view.capacity.max;
      progress.value = view.capacity.value;
      progress.textContent = view.capacity.label;
    }
    text("#event-register", view.registerLabel);
    this.el("#event-free-entry").toggleAttribute("hidden", !view.showFreeEntry);
    this.el("#event-free-reliability").toggleAttribute("hidden", !view.showFreeEntry);
    this.el("#event-tags").replaceChildren(...view.tags.map((label) => h("span", {}, label)));
    setCover(/** @type {HTMLImageElement} */ (this.el("#event-cover")), view.coverImageUrl);
    this.renderLocation(event);
    this.state.hidden = true;
    this.detail.hidden = false;
    this.status.textContent = "";
    this.error.textContent = "";
    document.title = view.documentTitle;
  }

  /** @param {import("./eventDetailPresenter.js").Event} event */
  renderLocation(event) {
    // Leaflet mesure son conteneur a l'init : il faut qu'il soit visible AVANT show(), sinon clientWidth=0 -> tuiles grises.
    const hasPosition = Boolean(event.position);
    if (this.miniMapEl) this.miniMapEl.hidden = !hasPosition;
    if (this.mapFigureEl) this.mapFigureEl.hidden = hasPosition;
    if (hasPosition) void this.miniMap.show(event);
  }

  /** @param {{ mode: TravelMode, url: string }[]} links @param {"device"|"located"|"school"} [origin] @param {string|null} [schoolName] */
  showDirections(links, origin = "device", schoolName = null) {
    this.directionsEl?.replaceChildren(...links.map(({ mode, url }) => h("li", { class: mode === "transit" ? "event-transports__recommended" : null },
      h("a", { href: url, target: "_blank", rel: "noopener noreferrer" },
        h("strong", {}, TRAVEL_MODE_LABELS[mode]),
        h("span", {}, "Itinéraire Google Maps")))));
    if (this.originEl) this.originEl.textContent = originMessage(origin, schoolName);
    if (this.usePositionEl) this.usePositionEl.hidden = links.length === 0;
    if (links.length === 0 && this.originEl) this.originEl.textContent = "Itinéraire indisponible : l'adresse n'est pas renseignée.";
  }

  /** @param {"locating"|"failed"|null} state */
  showLocating(state) {
    if (this.directionsStatusEl) this.directionsStatusEl.textContent = state === null ? "" : ORIGIN_MESSAGES[state];
    if (this.usePositionEl) this.usePositionEl.disabled = state === "locating";
  }

  showRouteLoading() {
    if (this.routeInfoEl) {
      this.routeInfoEl.textContent = "Calcul de l'itinéraire…";
      this.routeInfoEl.hidden = false;
    }
    if (this.routeStepsEl) this.routeStepsEl.replaceChildren();
  }

  /** @param {string} message */
  showRouteError(message) {
    if (this.routeInfoEl) {
      this.routeInfoEl.textContent = message;
      this.routeInfoEl.hidden = false;
    }
    if (this.routeStepsEl) this.routeStepsEl.replaceChildren();
    this.miniMap.clearRoute();
  }

  /** @param {TravelMode} mode */
  showTravelMode(mode) {
    for (const button of this.travelModesEl?.querySelectorAll("[data-mode]") ?? []) {
      button.setAttribute("aria-pressed", String(button.getAttribute("data-mode") === mode));
    }
  }

  /** @param {string} iconName @param {string} duration @param {string} detail */
  renderRouteSummary(iconName, duration, detail) {
    if (!this.routeInfoEl) return;
    this.routeInfoEl.replaceChildren(h("div", { class: "route-summary" },
      h("span", { class: "route-summary__icon" }, icon(iconName, { size: 22 })),
      h("span", { class: "route-summary__text" },
        h("strong", { class: "route-summary__duration" }, duration),
        h("span", { class: "route-summary__detail" }, detail))));
    this.routeInfoEl.hidden = false;
  }

  /** @param {Route} route @param {{ lat: number, lng: number }} origin @param {TravelMode} [mode] */
  showRoute(route, origin, mode = "walking") {
    this.renderRouteSummary(TRAVEL_MODE_ICONS[mode], formatMinutes(route.duration), formatRouteDistance(route.distance));
    this.routeStepsEl?.replaceChildren();
    this.miniMap.setRoute(route.geometry, origin);
  }

  /** @param {Journey} journey @param {{ lat: number, lng: number }} origin */
  showJourney(journey, origin) {
    const summary = presentJourney(journey);
    this.renderRouteSummary(TRAVEL_MODE_ICONS.transit, summary.duration, summary.schedule);
    this.routeStepsEl?.replaceChildren(...journey.sections.map((section) => {
      const step = presentJourneySection(section);
      const item = h("li", { class: `journey-step journey-step--${section.type}` },
        h("span", { class: "journey-step__icon" }, icon(step.icon, { size: 16 })),
        h("span", { class: "journey-step__body" },
          step.badge ? h("span", { class: "journey-step__line" }, step.badge) : null,
          h("span", { class: "journey-step__title" }, step.title),
          step.detail ? h("span", { class: "journey-step__detail" }, step.detail) : null),
        h("span", { class: "journey-step__duration" }, step.duration));
      // style.setProperty (CSSOM) et non l'attribut style : la CSP n'autorise pas les styles en ligne.
      if (section.color) item.style.setProperty("--line-color", section.color);
      if (section.textColor) item.style.setProperty("--line-text", section.textColor);
      return item;
    }));
    this.miniMap.setRoute(journey.geometry, origin);
  }
}
