import { routeUrl } from "../../core/routes.js";
import { h } from "../../shared/dom.js";
import { formatEventWhen } from "../../shared/format.js";
import { confirmDialog } from "../components/dialog/dialog.js";
import { cancelConfirmation, deleteConfirmation, EVENT_ACTION_DONE, publishConfirmation } from "./eventActionsPresenter.js";

/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {import("./eventActionsPresenter.js").EventAction} EventAction */
/** @typedef {{ onPublish: (e: Event) => void, onCancel: (e: Event) => void, onDelete: (e: Event) => void }} EventHandlers */

/** @type {Record<string, string>} */
const STATUS_LABELS = { draft: "Brouillon", published: "Publié", cancelled: "Annulé", archived: "Archivé" };

/** @param {string} path @param {Record<string, string>} [params] */
function link(path, params = {}) {
  const url = new URL(routeUrl(path));
  for (const [name, value] of Object.entries(params)) url.searchParams.set(name, value);
  return url.href;
}

export class MyEventsView {
  /** @param {ParentNode} root */
  constructor(root) {
    this.upcoming = /** @type {HTMLElement} */ (root.querySelector("#my-events-upcoming"));
    this.past = /** @type {HTMLElement} */ (root.querySelector("#my-events-past"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#my-events-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#my-events-error"));
  }

  get isReady() {
    return Boolean(this.upcoming && this.past && this.status && this.error);
  }

  showLoading() {
    this.upcoming.setAttribute("aria-busy", "true");
    this.status.textContent = "Chargement de tes événements…";
    this.error.textContent = "";
  }

  endLoading() {
    this.upcoming.setAttribute("aria-busy", "false");
  }

  /** @param {{ upcoming: Event[], past: Event[] }} events @param {EventHandlers} handlers */
  showEvents({ upcoming, past }, handlers) {
    this.upcoming.replaceChildren(...upcoming.map((e) => this.item(e, handlers)));
    this.past.replaceChildren(...past.map((e) => this.item(e, handlers)));
    this.status.textContent = upcoming.length + past.length === 0 ? "Tu n'as pas encore créé d'événement." : "";
  }

  /** @param {Event} event @param {EventHandlers} handlers */
  item(event, { onPublish, onCancel, onDelete }) {
    const button = (/** @type {string} */ label, /** @type {() => void} */ action) =>
      h("button", { class: "button button--secondary button--small", type: "button", onClick: action }, label);
    const places = event.capacity === null ? "" : ` / ${event.capacity}`;
    const editable = event.status === "draft" || event.status === "published";
    const clicks = Number(event.ticketClicksCount ?? 0);
    const estimated = Number(event.participationsEstimees ?? clicks * 0.5).toLocaleString("fr-FR", {
      minimumFractionDigits: 0,
      maximumFractionDigits: 1,
    });
    const paidStatsLine = event.isPaid
      ? h("p", {}, `${clicks} ${clicks > 1 ? "clics" : "clic"} – ${estimated} participants estimés`)
      : null;
    
    return h("li", { class: "my-events__item" },
      h("div", {},
        h("h3", {}, event.title),
        h("p", {}, `${formatEventWhen(event.startAt, event.endAt, { withYear: true })} · ${STATUS_LABELS[event.status] ?? event.status}`),
        h("p", {}, `${event.registeredCount}${places} inscrit${event.registeredCount > 1 ? "s" : ""}`)),
      h("div", { class: "my-events__actions" },
        event.status === "published" ? h("a", { class: "button button--secondary button--small", href: link("/event", { id: event.id }) }, "Voir") : null,
        editable ? h("a", { class: "button button--secondary button--small", href: link("/event-form", { id: event.id }) }, "Modifier") : null,
        event.status === "draft" ? button("Publier", () => onPublish(event)) : null,
        event.status === "draft" ? button("Supprimer", () => onDelete(event)) : null,
        event.status === "published" ? button("Annuler l'événement", () => onCancel(event)) : null),
    );
  }

  /** @param {Event} event @returns {Promise<boolean>} */
  confirmPublish(event) {
    return confirmDialog(publishConfirmation(event));
  }

  /** @param {Event} event @returns {Promise<boolean>} */
  confirmCancel(event) {
    return confirmDialog(cancelConfirmation(event));
  }

  /** @param {Event} event @returns {Promise<boolean>} */
  confirmDelete(event) {
    return confirmDialog(deleteConfirmation(event));
  }

  /** Apres la liste relue : une erreur de relecture reste affichee. @param {EventAction} action */
  showDone(action) {
    this.status.textContent = EVENT_ACTION_DONE[action];
  }

  /** @param {string} message */
  showError(message) {
    this.status.textContent = "";
    this.error.textContent = message;
  }
}
