import { loginUrl } from "../../core/routes.js";
import { h } from "../../shared/dom.js";
import { setCover } from "../components/cover/cover.js";
import { confirmDialog, infoDialog } from "../components/dialog/dialog.js";
import { icon } from "../components/icon/icon.js";
import { presentEventDetail } from "./eventDetailPresenter.js";
import { EventMiniMap } from "./eventMiniMap/EventMiniMap.js";
import { presentRegistration, REGISTRATION_SUCCESS_MESSAGES, registrationConfirmation, registrationErrorMessage,
  UNREGISTER_CONFIRMATION } from "./registrationPresenter.js";
import { LOCATING_MESSAGES, NO_ADDRESS_MESSAGE, originMessage, presentRoute, ROUTE_ERROR_MESSAGES, ROUTE_LOADING_MESSAGE, routeSteps,
  TRAVEL_MODE_ICONS, TRAVEL_MODE_LABELS } from "./routePresenter.js";

/** @typedef {import("../../model/route/routeMapper.js").TravelMode} TravelMode */
/** @typedef {import("../../model/route/routeMapper.js").Route} Route */
/** @typedef {import("./routePresenter.js").OriginKind} OriginKind */
/** @typedef {import("./routePresenter.js").LocatingState} LocatingState */
/** @typedef {import("./routePresenter.js").RouteErrorKind} RouteErrorKind */
/** @typedef {import("./registrationPresenter.js").RegistrationState} RegistrationState */
/** @typedef {import("./registrationPresenter.js").RegistrationSuccess} RegistrationSuccess */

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
    this.directionsLinkEl = /** @type {HTMLAnchorElement|null} */ (root.querySelector("#event-directions-link"));
    this.originEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-directions-origin"));
    this.directionsStatusEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-directions-status"));
    this.usePositionEl = /** @type {HTMLButtonElement|null} */ (root.querySelector("#event-use-position"));
    this.routeInfoEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-route-info"));
    this.routeStepsEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-route-steps"));
    this.travelModesEl = /** @type {HTMLElement|null} */ (root.querySelector("#event-travel-modes"));
    this.registrationEl = /** @type {HTMLElement} */ (root.querySelector("#event-registration"));
    this.registerEl = /** @type {HTMLButtonElement} */ (root.querySelector("#event-register"));
    this.unregisterEl = /** @type {HTMLButtonElement} */ (root.querySelector("#event-unregister"));
    this.registerLoginEl = /** @type {HTMLAnchorElement} */ (root.querySelector("#event-register-login"));
    this.registrationStatusEl = /** @type {HTMLElement} */ (root.querySelector("#event-registration-status"));
    this.registrationHelpEl = /** @type {HTMLElement} */ (root.querySelector("#registration-help"));
    this.registrationSuccessEl = /** @type {HTMLElement} */ (root.querySelector("#event-registration-success"));
    this.registrationErrorEl = /** @type {HTMLElement} */ (root.querySelector("#event-registration-error"));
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

  /** @param {{ onRetry: () => void }} handlers @param {AbortSignal} [signal] */
  bind({ onRetry }, signal) {
    this.retry.addEventListener("click", onRetry, { signal });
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
    text("#event-practical-summary", view.practicalSummary);
    text("#registration-title", view.price);
    this.showPlaces(event);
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

  /** Places restantes, jauge et nombre d'inscrits : a l'affichage, puis apres une inscription ou une desinscription. */
  /** @param {import("./eventDetailPresenter.js").Event} event */
  showPlaces(event) {
    const view = presentEventDetail(event);
    const places = this.el("#event-places");
    places.textContent = view.places;
    places.setAttribute("data-availability", view.availability);
    this.el("#event-registration-count").textContent = view.registrations;
    const progress = /** @type {HTMLProgressElement} */ (this.el("#event-capacity"));
    progress.hidden = view.capacity === null;
    if (view.capacity !== null) {
      progress.max = view.capacity.max;
      progress.value = view.capacity.value;
      progress.textContent = view.capacity.label;
    }
  }

  /** @param {{ onRegister: () => void, onUnregister: () => void }} handlers @param {AbortSignal} [signal] */
  bindRegistration({ onRegister, onUnregister }, signal) {
    this.registerEl.addEventListener("click", onRegister, { signal });
    this.unregisterEl.addEventListener("click", onUnregister, { signal });
  }

  /**
   * Pendant une requete (`busy`), les boutons restent focusables mais signales indisponibles (aria-disabled) :
   * un vrai `disabled` ferait perdre le focus clavier. Le controleur ignore les clics pendant ce temps.
   * @param {RegistrationState} state @param {{ busy?: boolean, schoolName?: string | null }} [options] schoolName : ecole de l'evenement
   */
  showRegistration(state, { busy = false, schoolName = null } = {}) {
    const { register, unregister, login, banner, help } = presentRegistration(state, { schoolName });
    const buttons = [this.unregisterEl, this.registerEl];
    const focused = buttons.find((button) => button === document.activeElement) ?? null;

    this.registerEl.hidden = !register;
    this.unregisterEl.hidden = !unregister;
    this.registerLoginEl.hidden = !login;
    if (login) this.registerLoginEl.href = loginUrl();
    this.registrationStatusEl.hidden = banner === null;
    if (banner !== null) {
      this.registrationStatusEl.textContent = banner.text;
      this.registrationStatusEl.setAttribute("data-tone", banner.tone);
    }
    this.registrationHelpEl.textContent = help;

    this.registrationEl.setAttribute("aria-busy", String(busy));
    for (const button of buttons) {
      if (busy) button.setAttribute("aria-disabled", "true");
      else button.removeAttribute("aria-disabled");
    }
    // Le bouton clique a disparu (inscrit -> « Me désinscrire », ou « Complet ») : le focus passe sur ce qui le remplace.
    if (focused?.hidden) (buttons.find((button) => !button.hidden) ?? (banner ? this.registrationStatusEl : null))?.focus();
  }

  /** @param {RegistrationSuccess} kind */
  showRegistrationSuccess(kind) {
    this.registrationErrorEl.textContent = "";
    this.registrationSuccessEl.textContent = REGISTRATION_SUCCESS_MESSAGES[kind];
  }

  /** @param {string|null} code @param {string} fallback */
  showRegistrationError(code, fallback) {
    this.registrationSuccessEl.textContent = "";
    this.registrationErrorEl.textContent = registrationErrorMessage(code, fallback);
  }

  /** @returns {Promise<boolean>} true si l'utilisateur confirme sa desinscription */
  confirmUnregister() {
    return confirmDialog(UNREGISTER_CONFIRMATION);
  }

  /** @param {import("./eventDetailPresenter.js").Event} event l'evenement renvoye par l'API */
  showRegistrationConfirmed(event) {
    this.clearRegistrationMessage();
    void infoDialog(registrationConfirmation(event));
  }

  clearRegistrationMessage() {
    this.registrationSuccessEl.textContent = "";
    this.registrationErrorEl.textContent = "";
  }

  /** @param {import("./eventDetailPresenter.js").Event} event */
  renderLocation(event) {
    // Leaflet mesure son conteneur a l'init : il faut qu'il soit visible AVANT show(), sinon clientWidth=0 -> tuiles grises.
    const hasPosition = Boolean(event.position);
    if (this.miniMapEl) this.miniMapEl.hidden = !hasPosition;
    if (this.mapFigureEl) this.mapFigureEl.hidden = hasPosition;
    if (hasPosition) void this.miniMap.show(event);
  }

  /** @param {{ onUseMyPosition: () => void, onTravelModeChange: (mode: TravelMode) => void }} handlers @param {AbortSignal} [signal] */
  bindRoutePlanner({ onUseMyPosition, onTravelModeChange }, signal) {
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
