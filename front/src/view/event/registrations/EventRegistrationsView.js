import { presenceLabel, showsPresence } from "../../../model/domain/event/eventRegistrations.js";
import { h } from "../../../shared/dom.js";
import {
  EMPTY_REGISTRATIONS, FORBIDDEN_MESSAGE, NO_SCHOOL, NOT_FOUND_MESSAGE,
  registeredAtLabel, registrationsCounter, registrationsStatus, ticketSummary,
} from "./eventRegistrationsMessages.js";
import { eventDetailUrl } from "./eventRegistrationsUrl.js";

/** @typedef {import("../../../model/mappers/event/eventRegistrationsMapper.js").EventRegistrations} EventRegistrations */

const REVOKE_DELAY_MS = 1000;

/** Tableau des inscrits d'un event, avec compteur, presence apres l'event et resume billetterie pour un event payant. */
export class EventRegistrationsView {
  /** @param {ParentNode} [root] */
  constructor(root = document) {
    /** @param {string} selector */
    const el = (selector) => /** @type {HTMLElement} */ (root.querySelector(selector));
    this.main = el("#app-root") ?? /** @type {HTMLElement} */ (root);
    this.state = el("#registrations-state");
    this.stateTitle = el("#registrations-state-title");
    this.status = el("#registrations-status");
    this.error = el("#registrations-error");
    this.retry = /** @type {HTMLButtonElement} */ (el("#registrations-retry"));
    this.content = el("#registrations-content");
    this.back = /** @type {HTMLAnchorElement} */ (el("#registrations-back"));
    this.title = el("#registrations-title");
    this.counter = el("#registrations-counter");
    this.note = el("#registrations-note");
    this.tickets = el("#registrations-tickets");
    this.exportButton = /** @type {HTMLButtonElement} */ (el("#registrations-export"));
    this.empty = el("#registrations-empty");
    this.table = el("#registrations-table");
    this.presenceHead = el("#registrations-presence-head");
    this.rows = el("#registrations-rows");
  }

  get isReady() {
    return Boolean(this.state && this.stateTitle && this.status && this.error && this.retry && this.content && this.back
      && this.title && this.counter && this.note && this.tickets && this.exportButton && this.empty && this.table
      && this.presenceHead && this.rows);
  }

  /** @param {{ onRetry: () => void, onExport: () => void }} handlers @param {AbortSignal} [signal] */
  bind({ onRetry, onExport }, signal) {
    this.retry.addEventListener("click", onRetry, { signal });
    this.exportButton.addEventListener("click", onExport, { signal });
  }

  showLoading() {
    this.main.setAttribute("aria-busy", "true");
    this.content.hidden = true;
    this.state.hidden = false;
    this.stateTitle.textContent = "Inscrits de l’événement";
    this.status.textContent = "Chargement des inscrits…";
    this.error.textContent = "";
    this.retry.hidden = true;
  }

  endLoading() {
    this.main.setAttribute("aria-busy", "false");
  }

  /** @param {string} message */
  showError(message) {
    this.showState("Impossible de charger les inscrits", "", message);
    this.retry.hidden = false;
  }

  showForbidden() {
    this.showState("Accès réservé", "", FORBIDDEN_MESSAGE);
    document.title = "Accès réservé — DayOut";
  }

  showNotFound() {
    this.showState("Événement introuvable", NOT_FOUND_MESSAGE, "");
    document.title = "Événement introuvable — DayOut";
  }

  /** @param {EventRegistrations} page */
  showRegistrations(page) {
    const withPresence = showsPresence(page);
    this.back.href = eventDetailUrl(page.eventId);
    this.title.textContent = `Inscrits — ${page.title}`;
    this.counter.textContent = registrationsCounter(page);
    this.note.textContent = registrationsStatus(page);
    this.tickets.textContent = ticketSummary(page);
    this.tickets.hidden = !page.isPaid;
    this.presenceHead.hidden = !withPresence;
    this.rows.replaceChildren(...page.registrations.map((r) => h("tr", {},
      h("td", {}, r.lastName),
      h("td", {}, r.firstName),
      h("td", {}, r.school ?? NO_SCHOOL),
      h("td", {}, h("time", { datetime: r.registeredAt }, registeredAtLabel(r.registeredAt))),
      withPresence
        ? h("td", { class: ["registrations-presence", r.presence && `registrations-presence--${r.presence}`] }, presenceLabel(r.presence))
        : null,
    )));
    const isEmpty = page.registrations.length === 0;
    this.empty.textContent = isEmpty ? EMPTY_REGISTRATIONS : "";
    this.empty.hidden = !isEmpty;
    this.table.hidden = isEmpty;
    this.exportButton.disabled = isEmpty;
    this.state.hidden = true;
    this.content.hidden = false;
    document.title = `Inscrits — ${page.title} — DayOut`;
  }

  /**
   * Telecharge le fichier genere dans le navigateur (aucun appel serveur). Lien cree sans h() : h() n'accepte que les
   * URL http(s), et celle-ci est une URL `blob:` produite ici, pas une saisie.
   * @param {string} name @param {string} content
   */
  download(name, content) {
    const url = URL.createObjectURL(new Blob([content], { type: "text/csv;charset=utf-8" }));
    const link = document.createElement("a");
    link.href = url;
    link.download = name;
    link.hidden = true;
    document.body.append(link);
    link.click();
    link.remove();
    // Liberee tout de suite, l'URL peut l'etre avant que le navigateur ait lu le fichier (telechargement vide ou annule).
    setTimeout(() => URL.revokeObjectURL(url), REVOKE_DELAY_MS);
  }

  /** @param {string} title @param {string} status @param {string} error */
  showState(title, status, error) {
    this.content.hidden = true;
    this.state.hidden = false;
    this.stateTitle.textContent = title;
    this.status.textContent = status;
    this.error.textContent = error;
    this.retry.hidden = true;
    this.stateTitle.focus();
  }
}
