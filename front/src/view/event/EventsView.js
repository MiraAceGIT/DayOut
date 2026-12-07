import { renderEventCard } from "../components/event/eventCard/eventCard.js";
import { errorStatus, paginationStatus } from "./eventsMessages.js";

export class EventsView {
  /** @param {ParentNode} [root] */
  constructor(root = document) {
    this.listEl   = /** @type {HTMLElement} */ (root.querySelector("#events-list"));
    this.errorEl  = /** @type {HTMLElement} */ (root.querySelector("#events-error"));
    this.statusEl = /** @type {HTMLElement} */ (root.querySelector("#events-status"));
    this.moreBtn  = /** @type {HTMLButtonElement} */ (root.querySelector("#events-more"));
    this.count = 0;
  }

  get isReady() {
    return Boolean(this.listEl && this.errorEl && this.statusEl && this.moreBtn);
  }

  /** @param {{ onLoadMore: () => void }} handlers @param {AbortSignal} [signal] */
  bind({ onLoadMore }, signal) {
    this.moreBtn.addEventListener("click", onLoadMore, { signal });
  }

  /** @param {string} message */
  setStatus(message) {
    this.statusEl.textContent = message;
  }

  showLoading() {
    this.errorEl.textContent = "";
    this.listEl.setAttribute("aria-busy", "true");
    this.moreBtn.disabled = true;
    this.setStatus("Chargement des événements…");
  }

  endLoading() {
    this.listEl.setAttribute("aria-busy", "false");
    this.moreBtn.disabled = false;
  }

  /** @param {import("../../model/event/event.js").Event[]} events */
  appendEvents(events) {
    this.listEl.append(...events.map((event) => renderEventCard(event)));
    this.count += events.length;
  }

  /** @param {{ hasMore: boolean, limitReached?: boolean }} options */
  showPagination({ hasMore, limitReached = false }) {
    this.moreBtn.hidden = !hasMore;
    this.moreBtn.textContent = "Voir plus";
    this.setStatus(paginationStatus(this.count, { hasMore, limitReached }));
  }

  /** @param {string} message */
  showError(message) {
    this.setStatus(errorStatus(this.count));
    this.errorEl.textContent = message;
    this.moreBtn.hidden = false;
    this.moreBtn.textContent = "Réessayer";
  }
}
