import { pluralize } from "../../shared/format.js";
import { renderEventCard } from "../components/event/eventCard/eventCard.js";

/** @typedef {import("../../model/eventRegistration/eventRegistration.js").EventRegistration} EventRegistration */

/** Une carte par evenement, comme la page « Evenements » : la desinscription se fait sur la page de l'evenement. */
export class MyRegistrationsView {
  /** @param {ParentNode} root */
  constructor(root) {
    this.list = /** @type {HTMLElement} */ (root.querySelector("#my-registrations-list"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#my-registrations-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#my-registrations-error"));
    this.empty = /** @type {HTMLElement} */ (root.querySelector("#my-registrations-empty"));
  }

  get isReady() {
    return Boolean(this.list && this.status && this.error && this.empty);
  }

  showLoading() {
    this.list.setAttribute("aria-busy", "true");
    this.status.textContent = "Chargement de tes inscriptions…";
    this.error.textContent = "";
    this.empty.hidden = true;
  }

  endLoading() {
    this.list.setAttribute("aria-busy", "false");
  }

  /** @param {EventRegistration[]} registrations */
  showRegistrations(registrations) {
    this.list.replaceChildren(...registrations.map((registration) => renderEventCard(registration.event)));
    this.empty.hidden = registrations.length > 0;
    this.status.textContent = registrations.length === 0
      ? "Tu n’es inscrit à aucun événement à venir."
      : `${pluralize(registrations.length, "événement")} à venir.`;
  }

  /** @param {string} message */
  showError(message) {
    this.status.textContent = "";
    this.error.textContent = message;
  }
}
