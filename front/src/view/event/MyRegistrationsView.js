import { h } from "../../shared/dom.js";
import { formatCheckInCode, pluralize } from "../../shared/format.js";
import { renderEventCard } from "../components/event/eventCard/eventCard.js";
import { renderQrCode } from "../components/qrCode/qrCode.js";

/** @typedef {import("../../model/eventRegistration/eventRegistration.js").EventRegistration} EventRegistration */

/**
 * Le code reste lisible en texte : il sert de secours si le QR code ne s'affiche pas ou ne passe pas.
 * @param {EventRegistration} registration
 */
function renderEntryPass({ status, checkInToken, event }) {
  if (status === "attended") return h("p", { class: "entry-pass entry-pass--done" }, "✅ Entrée validée");
  const qr = h("div", { class: "entry-pass__qr" });
  renderQrCode(qr, checkInToken, { label: `QR code d’entrée : ${event.title}` }).catch(() => false);
  return h("figure", { class: "entry-pass" },
    qr,
    h("figcaption", {},
      h("p", { class: "entry-pass__code" }, formatCheckInCode(checkInToken)),
      h("p", { class: "entry-pass__note" }, "À présenter à l’entrée le jour J. Personnel : ne le partage pas.")));
}

/**
 * Une carte par evenement, comme la page « Evenements », avec le QR code d'entree a presenter le jour J.
 * La desinscription se fait sur la page de l'evenement.
 */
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
    this.list.replaceChildren(...registrations.map((registration) =>
      h("div", { class: "my-registration" }, renderEventCard(registration.event), renderEntryPass(registration))));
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
