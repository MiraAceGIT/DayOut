import { h } from "../../shared/dom.js";
import { icon } from "../components/icon/icon.js";
import { LOCATING_MESSAGES, NO_ADDRESS_MESSAGE, originMessage, presentRoute, ROUTE_ERROR_MESSAGES, ROUTE_LOADING_MESSAGE, routeSteps,
  TRAVEL_MODE_ICONS, TRAVEL_MODE_LABELS } from "./routePresenter.js";

/** @typedef {import("../../model/route/routeMapper.js").TravelMode} TravelMode */
/** @typedef {import("../../model/route/routeMapper.js").Route} Route */
/** @typedef {import("./routePresenter.js").OriginKind} OriginKind */
/** @typedef {import("./routePresenter.js").LocatingState} LocatingState */
/** @typedef {import("./routePresenter.js").RouteErrorKind} RouteErrorKind */
/** @typedef {Pick<import("./eventMiniMap/EventMiniMap.js").EventMiniMap, "setRoute" | "clearRoute">} RouteMap */

export class RoutePlannerView {
  /** @param {HTMLElement} root @param {RouteMap} miniMap */
  constructor(root, miniMap) {
    this.miniMap = miniMap;
    this.directionsLinkEl = /** @type {HTMLAnchorElement|null} */ (root.querySelector("#event-directions-link"));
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

  /** @param {{ onUseMyPosition: () => void, onTravelModeChange: (mode: TravelMode) => void }} handlers @param {AbortSignal} [signal] */
  bind({ onUseMyPosition, onTravelModeChange }, signal) {
    this.usePositionEl?.addEventListener("click", onUseMyPosition, { signal });
    this.travelModesEl?.addEventListener("click", (e) => {
      const button = /** @type {HTMLElement} */ (e.target).closest("[data-mode]");
      const mode = /** @type {TravelMode|undefined} */ (button?.getAttribute("data-mode") ?? undefined);
      if (mode && mode in TRAVEL_MODE_LABELS) onTravelModeChange(mode);
    }, { signal });
  }

  /** @param {OriginKind} kind @param {string|null} [label] */
  showOrigin(kind, label = null) {
    if (this.originEl) this.originEl.textContent = originMessage(kind, label);
  }

  /** @param {string|null} url null : ni coordonnées ni adresse */
  showDirectionsLink(url) {
    if (this.directionsLinkEl) {
      this.directionsLinkEl.hidden = url === null;
      if (url !== null) this.directionsLinkEl.href = url;
    }
    if (this.usePositionEl) this.usePositionEl.hidden = url === null;
    if (url === null && this.originEl) this.originEl.textContent = NO_ADDRESS_MESSAGE;
  }

  /** @param {LocatingState|null} state */
  showLocating(state) {
    if (this.directionsStatusEl) this.directionsStatusEl.textContent = state === null ? "" : LOCATING_MESSAGES[state];
    if (this.usePositionEl) this.usePositionEl.disabled = state === "locating";
  }

  /** @param {TravelMode} mode */
  showTravelMode(mode) {
    for (const button of this.travelModesEl?.querySelectorAll("[data-mode]") ?? []) {
      button.setAttribute("aria-pressed", String(button.getAttribute("data-mode") === mode));
    }
  }

  showRouteLoading() {
    this.showRouteMessage(ROUTE_LOADING_MESSAGE);
  }

  /** @param {RouteErrorKind} kind */
  showRouteError(kind) {
    this.showRouteMessage(ROUTE_ERROR_MESSAGES[kind]);
    this.miniMap.clearRoute();
  }

  /** @param {string} message */
  showRouteMessage(message) {
    if (this.routeInfoEl) {
      this.routeInfoEl.textContent = message;
      this.routeInfoEl.hidden = false;
    }
    this.routeStepsEl?.replaceChildren();
  }

  /** @param {Route} route @param {{ lat: number, lng: number }} origin */
  showRoute(route, origin) {
    const summary = presentRoute(route);
    this.routeInfoEl?.replaceChildren(h("div", { class: "route-summary" },
      h("span", { class: "route-summary__icon" }, icon(summary.icon, { size: 22 })),
      h("span", { class: "route-summary__text" },
        h("strong", { class: "route-summary__duration" }, summary.duration),
        h("span", { class: "route-summary__detail" }, summary.detail))));
    if (this.routeInfoEl) this.routeInfoEl.hidden = false;

    this.routeStepsEl?.replaceChildren(...routeSteps(route).map((step) => {
      const item = h("li", { class: `journey-step journey-step--${step.type}` },
        h("span", { class: "journey-step__icon" }, icon(step.icon, { size: 16 })),
        h("span", { class: "journey-step__body" },
          step.badge ? h("span", { class: "journey-step__line" }, step.badge) : null,
          h("span", { class: "journey-step__title" }, step.title),
          step.detail ? h("span", { class: "journey-step__detail" }, step.detail) : null),
        h("span", { class: "journey-step__duration" }, step.duration));
      // style.setProperty (CSSOM) et non l'attribut style : la CSP n'autorise pas les styles en ligne.
      if (step.color) item.style.setProperty("--line-color", step.color);
      if (step.textColor) item.style.setProperty("--line-text", step.textColor);
      return item;
    }));

    this.miniMap.setRoute(route.sections.map((section) => ({
      path: section.path,
      color: section.type === "transit" ? section.color : null,
      onFoot: section.type === "walk" || section.type === "transfer",
    })), origin);
  }
}
