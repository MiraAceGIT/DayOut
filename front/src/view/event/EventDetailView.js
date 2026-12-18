import { h } from "../../shared/dom.js";
import { categoryClass, colorCategoryOf } from "../components/category/category.js";
import { setCover } from "../components/cover/cover.js";
import { formatDate } from "../../shared/format.js";
import { presentEventDetail } from "./eventDetailPresenter.js";
import { EventMiniMap } from "./eventMiniMap/EventMiniMap.js";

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

  /** @param {string} message */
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
    /** @param {string} selector @param {string} value */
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
    this.el("#event-free-entry").toggleAttribute("hidden", !view.showFreeEntry);
    this.el("#event-free-reliability").toggleAttribute("hidden", !view.showFreeEntry);
    this.el("#event-tags").replaceChildren(...view.tags.map((label) => h("span", {}, label)));
    this.renderHeroMedia(event, view.coverImageUrl);
    this.state.hidden = true;
    this.detail.hidden = false;
    this.renderLocation(event);
    this.status.textContent = "";
    this.error.textContent = "";
    document.title = view.documentTitle;
  }

  /** @param {import("./eventDetailPresenter.js").Event} event @param {string|null|undefined} coverImageUrl */
  renderHeroMedia(event, coverImageUrl) {
    const media = this.el("#event-hero-media");
    const cover = /** @type {HTMLImageElement} */ (this.el("#event-cover"));
    media.className = ["event-hero__media", categoryClass(colorCategoryOf(event)), coverImageUrl ? null : "event-hero__media--plain"]
      .filter(Boolean).join(" ");
    cover.hidden = !coverImageUrl;
    if (coverImageUrl) setCover(cover, coverImageUrl);
    this.el("#event-hero-date").replaceChildren(...(event.startAt ? [
      h("strong", {}, formatDate(event.startAt, { options: { day: "numeric" } })),
      h("span", {}, formatDate(event.startAt, { options: { month: "long" } })),
    ] : []));
  }

  /** @param {import("./eventDetailPresenter.js").Event} event */
  renderLocation(event) { 
    const hasPosition = Boolean(event.position);
    if (this.miniMapEl) this.miniMapEl.hidden = !hasPosition;
    if (this.mapFigureEl) this.mapFigureEl.hidden = hasPosition;
    if (hasPosition) void this.miniMap.show(event);
  }
}
