import { h } from "../../shared/dom.js";
import { formatEventWhen, pluralize } from "../../shared/format.js";
import { registrantCells, registrantsCsv, registrantsFileName } from "./registrantsPresenter.js";

/** @typedef {import("../../model/eventRegistration/eventRegistration.js").EventRegistrants} EventRegistrants */

/** Suivi des inscrits : en-tete de l'evenement, compteur de places, tableau et export CSV. */
export class EventRegistrantsView {
  /** @param {ParentNode} root */
  constructor(root) {
    this.title = /** @type {HTMLElement} */ (root.querySelector("#registrants-title"));
    this.when = /** @type {HTMLElement} */ (root.querySelector("#registrants-when"));
    this.count = /** @type {HTMLElement} */ (root.querySelector("#registrants-count"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#registrants-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#registrants-error"));
    this.table = /** @type {HTMLElement} */ (root.querySelector("#registrants-table"));
    this.rows = /** @type {HTMLElement} */ (root.querySelector("#registrants-rows"));
    this.exportButton = /** @type {HTMLButtonElement} */ (root.querySelector("#registrants-export"));
  }

  get isReady() {
    return Boolean(this.title && this.when && this.count && this.status && this.error && this.table && this.rows && this.exportButton);
  }

  /** @param {{ onExport: () => void }} handlers @param {AbortSignal} [signal] */
  bind({ onExport }, signal) {
    this.exportButton.addEventListener("click", onExport, { signal });
  }

  showLoading() {
    this.table.setAttribute("aria-busy", "true");
    this.status.textContent = "Chargement des inscrits…";
    this.error.textContent = "";
    this.exportButton.hidden = true;
  }

  endLoading() {
    this.table.setAttribute("aria-busy", "false");
  }

  /** @param {EventRegistrants} registrants */
  showRegistrants({ event, items }) {
    this.title.textContent = `Inscrits — ${event.title}`;
    this.when.textContent = formatEventWhen(event.startAt, event.endAt, { withYear: true });
    const places = event.capacity === null ? "" : ` / ${event.capacity} places`;
    this.count.textContent = `${pluralize(event.registeredCount, "inscrit")}${places}`;
    this.rows.replaceChildren(...items.map((registrant) =>
      h("tr", {}, registrantCells(registrant).map((value) => h("td", {}, value || "—")))));
    this.table.hidden = items.length === 0;
    this.exportButton.hidden = items.length === 0;
    this.status.textContent = items.length === 0 ? "Personne n'est encore inscrit à cet événement." : "";
  }

  /** Telecharge la liste en CSV sans quitter la page. @param {EventRegistrants} registrants */
  exportCsv({ event, items }) {
    const url = URL.createObjectURL(new Blob([registrantsCsv(items)], { type: "text/csv;charset=utf-8" }));
    // Pas h() : il n'accepte que des liens http(s), et celui-ci est une URL blob: locale.
    const link = document.createElement("a");
    link.href = url;
    link.download = registrantsFileName(event);
    link.hidden = true;
    document.body.append(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
  }

  /** @param {string} message */
  showError(message) {
    this.status.textContent = "";
    this.error.textContent = message;
    this.exportButton.hidden = true;
  }
}
