import { h } from "../../../shared/dom.js";
import { pluralize } from "../../../shared/format.js";
import { renderEventCard } from "../../components/event/eventCard/eventCard.js";

export class SuggestionsList {
  /** @param {{ listEl: HTMLElement, statusEl: HTMLElement, errorEl: HTMLElement }} elements */
  constructor({ listEl, statusEl, errorEl }) {
    this.listEl = listEl;
    this.statusEl = statusEl;
    this.errorEl = errorEl;
  }

  get isReady() {
    return Boolean(this.listEl && this.statusEl && this.errorEl);
  }

  /** @param {boolean} busy */
  setBusy(busy) {
    this.listEl.setAttribute("aria-busy", String(busy));
  }

  showLoading() {
    this.errorEl.textContent = "";
    this.statusEl.textContent = "Chargement des suggestions…";
    this.setBusy(true);
  }

  /** @param {import("../../../model/event/event.js").Event[]} events */
  render(events) {
    this.errorEl.textContent = "";
    this.listEl.replaceChildren(...events.map(event => h("li", {}, renderEventCard(event))));
    this.statusEl.textContent = events.length
      ? `${pluralize(events.length, "événement")} à découvrir.`
      : "Aucune suggestion disponible pour le moment.";
  }

  /** @param {string} message */
  showError(message) {
    this.listEl.replaceChildren();
    this.statusEl.textContent = "";
    this.errorEl.textContent = message;
  }
}
