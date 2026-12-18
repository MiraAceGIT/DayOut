import { h } from "../../shared/dom.js";
import { detailUrl } from "../../core/routes.js";
import { pluralize } from "../../shared/format.js";
import { icon } from "../components/icon/icon.js";
import { confirmDialog } from "../components/dialog/dialog.js";
import { TRAVEL_MODE_ICONS, TRAVEL_MODE_LABELS } from "../event/routePresenter.js";
import { PlanningMap } from "./planningMap/PlanningMap.js";
import { conflictBadge, formatPlanningDay, LEGS_SOURCE_MESSAGES, planningOptionLabel, planningSummaryText, presentLeg,
  removedMessage, stopPlace, stopTime } from "./planningPresenter.js";

/** @typedef {import("../../model/planning/planning.js").Planning} Planning */
/** @typedef {import("../../model/planning/planning.js").PlanningSummary} PlanningSummary */
/** @typedef {import("../../model/planning/planning.js").PlanningLeg} PlanningLeg */
/** @typedef {import("../../model/route/routeMapper.js").TravelMode} TravelMode */
/** @typedef {import("./planningPresenter.js").LegsSource} LegsSource */

/**
 * @typedef {object} PlanningHandlers
 * @property {() => void} onRetry
 * @property {(id: string) => void} onSelect
 * @property {(mode: TravelMode) => void} onTravelModeChange
 * @property {(eventId: string) => void} onRemoveEvent
 * @property {() => void} onDelete
 */

export class PlanningView {
  /** @param {HTMLElement} root @param {PlanningMap} [map] */
  constructor(root, map) {
    this.root = root;
    const el = (/** @type {string} */ id) => /** @type {HTMLElement} */ (root.querySelector(`#${id}`));
    this.title = el("planning-page-title");
    this.status = el("planning-status");
    this.error = el("planning-error");
    this.retry = /** @type {HTMLButtonElement} */ (el("planning-retry"));
    this.empty = el("planning-empty");
    this.content = el("planning-content");
    this.select = /** @type {HTMLSelectElement} */ (el("planning-select"));
    this.name = el("planning-name");
    this.conflicts = el("planning-conflicts");
    this.date = el("planning-date");
    this.summary = el("planning-summary");
    this.modes = el("planning-modes");
    this.legsSource = el("planning-legs-source");
    this.actionStatus = el("planning-action-status");
    this.actionError = el("planning-action-error");
    this.timeline = el("planning-timeline");
    this.noEvent = el("planning-no-event");
    this.deleteButton = /** @type {HTMLButtonElement} */ (el("planning-delete"));
    this.mapMissing = el("planning-map-missing");
    this.map = map ?? new PlanningMap(el("planning-map"));
    for (const button of this.modes?.querySelectorAll("[data-mode]") ?? []) {
      const mode = /** @type {TravelMode} */ (button.getAttribute("data-mode"));
      if (mode in TRAVEL_MODE_ICONS) button.prepend(icon(TRAVEL_MODE_ICONS[mode], { size: 18 }));
    }
  }

  get isReady() {
    return Boolean(this.title && this.status && this.error && this.retry && this.empty && this.content && this.select && this.timeline);
  }

  /** @param {PlanningHandlers} handlers @param {AbortSignal} [signal] */
  bind({ onRetry, onSelect, onTravelModeChange, onRemoveEvent, onDelete }, signal) {
    this.retry.addEventListener("click", onRetry, { signal });
    this.select.addEventListener("change", () => onSelect(this.select.value), { signal });
    this.modes?.addEventListener("click", (e) => {
      const mode = /** @type {HTMLElement} */ (e.target).closest("[data-mode]")?.getAttribute("data-mode");
      if (mode && mode in TRAVEL_MODE_LABELS) onTravelModeChange(/** @type {TravelMode} */ (mode));
    }, { signal });
    this.timeline.addEventListener("click", (e) => {
      const eventId = /** @type {HTMLElement} */ (e.target).closest("[data-remove]")?.getAttribute("data-remove");
      if (eventId) onRemoveEvent(eventId);
    }, { signal });
    this.deleteButton?.addEventListener("click", onDelete, { signal });
    signal?.addEventListener("abort", () => this.map.destroy(), { once: true });
  }

  showLoading() {
    this.root.setAttribute("aria-busy", "true");
    this.status.textContent = "Chargement de ton planning…";
    this.error.textContent = "";
    this.retry.hidden = true;
    this.retry.disabled = true;
  }

  endLoading() {
    this.root.setAttribute("aria-busy", "false");
    this.retry.disabled = false;
  }

  /** @param {string} message */
  showError(message) {
    this.status.textContent = "";
    this.error.textContent = message;
    this.retry.hidden = false;
    this.title.focus();
  }

  showEmpty() {
    this.status.textContent = "";
    this.content.hidden = true;
    this.empty.hidden = false;
    this.map.destroy();
    document.title = "Mon planning — DayOut";
  }

  /** @param {Planning} planning @param {PlanningSummary[]} plannings @param {number} conflicts */
  showPlanning(planning, plannings, conflicts) {
    this.status.textContent = "";
    this.empty.hidden = true;
    this.content.hidden = false;
    this.select.replaceChildren(...plannings.map((item) => h("option", { value: item.id, selected: item.id === planning.id },
      planningOptionLabel(item))));
    this.name.textContent = planning.name;
    this.date.textContent = formatPlanningDay(planning.day);
    this.showTravelMode(planning.travelMode);
    this.noEvent.hidden = planning.events.length > 0;
    this.deleteButton.disabled = false;
    document.title = `${planning.name} — Mon planning — DayOut`;
    this.showLegs(planning, conflicts);
  }

  /** @param {Planning} planning @param {number} conflicts */
  showLegs(planning, conflicts) {
    this.summary.textContent = planningSummaryText(planning, conflicts);
    this.conflicts.textContent = conflictBadge(conflicts);
    this.timeline.replaceChildren(...this.renderStops(planning));
    void this.renderMap(planning);
  }

  /** @param {Planning} planning */
  renderStops(planning) {
    const legsFrom = new Map(planning.legs.map((leg) => [leg.fromEventId, leg]));
    let number = 0;
    return planning.events.map((event) => {
      const cancelled = event.status === "cancelled";
      if (!cancelled) number += 1;
      const leg = legsFrom.get(event.id);
      return h("li", { class: ["planning-stop", cancelled && "planning-stop--cancelled"] },
        h("div", { class: "planning-stop__card" },
          h("span", { class: "planning-stop__number", "aria-hidden": "true" }, cancelled ? "–" : String(number)),
          h("div", { class: "planning-stop__body" },
            h("p", { class: "planning-stop__time" }, stopTime(event, planning.day)),
            h("h3", { class: "planning-stop__title" },
              h("a", { href: detailUrl(event.id) }, event.title)),
            h("p", { class: "planning-stop__place" }, stopPlace(event)),
            cancelled ? h("p", { class: "planning-badge" }, "Annulé") : null),
          h("button", { type: "button", class: "button button--secondary button--small planning-stop__remove", "data-remove": event.id,
            "aria-label": `Retirer « ${event.title} » du planning` }, "Retirer")),
        leg ? this.renderLeg(leg) : null);
    });
  }

  /** @param {PlanningLeg} leg */
  renderLeg(leg) {
    const view = presentLeg(leg);
    return h("div", { class: `planning-leg planning-leg--${view.status}` },
      h("span", { class: "planning-leg__icon", "aria-hidden": "true" }, icon(view.icon, { size: 16 })),
      h("p", { class: "planning-leg__text" },
        h("span", { class: "planning-leg__status" }, view.label),
        view.travel ? h("span", { class: "planning-leg__travel" }, view.travel) : null,
        h("span", { class: "planning-leg__message" }, view.message)));
  }

  /** @param {Planning} planning */
  async renderMap(planning) {
    const active = planning.events.filter((event) => event.status !== "cancelled");
    const located = active.filter((event) => event.position);
    const missing = active.length - located.length;
    this.mapMissing.hidden = missing === 0;
    this.mapMissing.textContent = missing === 0 ? "" : `${pluralize(missing, "événement")} sans lieu précis ne figure${missing > 1 ? "nt" : ""} pas sur la carte.`;

    const byId = new Map(active.map((event, index) => [event.id, { event, number: index + 1 }]));
    const arriving = new Map(planning.legs.map((leg) => [leg.toEventId, leg]));
    const stops = located.map((event) => ({
      number: byId.get(event.id)?.number ?? 0,
      title: event.title,
      position: /** @type {{ lat: number, lng: number }} */ (event.position),
      conflict: Boolean(arriving.get(event.id)?.conflict),
    }));
    const legs = planning.legs.flatMap((leg) => {
      const from = byId.get(leg.fromEventId)?.event.position;
      const to = byId.get(leg.toEventId)?.event.position;
      return from && to ? [{ from, to, path: leg.travel?.path ?? [], conflict: leg.conflict }] : [];
    });
    await this.map.show(stops, legs);
  }

  /** @param {TravelMode} mode */
  showTravelMode(mode) {
    for (const button of this.modes?.querySelectorAll("[data-mode]") ?? []) {
      button.setAttribute("aria-pressed", String(button.getAttribute("data-mode") === mode));
    }
  }

  /** @param {LegsSource} source */
  showLegsSource(source) {
    this.legsSource.textContent = LEGS_SOURCE_MESSAGES[source];
  }

  /** @param {boolean} busy */
  setBusy(busy) {
    this.root.setAttribute("aria-busy", String(busy));
    this.deleteButton.disabled = busy;
    this.select.disabled = busy;
    for (const button of this.root.querySelectorAll("[data-remove], [data-mode]")) {
      /** @type {HTMLButtonElement} */ (button).disabled = busy;
    }
  }

  /** @param {string} title */
  announceRemoved(title) {
    this.actionError.textContent = "";
    this.actionStatus.textContent = removedMessage(title);
  }

  /** @param {string} message */
  showActionError(message) {
    this.actionStatus.textContent = "";
    this.actionError.textContent = message;
  }

  /**
   * Confirmation pour supprimer un planning.
   * @param {string} name
   * @returns {Promise<boolean>}
   */
  confirmDelete(name) {
    return confirmDialog({
      title: "Supprimer le planning",
      message: [
        ["Supprimer le planning « ", { strong: name }, " » ?"],
        "Les événements eux-mêmes ne sont pas supprimés.",
      ],
      confirmLabel: "Supprimer",
      cancelLabel: "Annuler",
      danger: true,
    });
  }

  /**
   * Confirmation pour retirer un événement du planning.
   * @param {string} eventTitle
   * @returns {Promise<boolean>}
   */
  confirmRemoveEvent(eventTitle) {
    return confirmDialog({
      title: "Retirer du planning",
      message: [["Retirer « ", { strong: eventTitle }, " » de ce planning ?"]],
      confirmLabel: "Retirer",
      cancelLabel: "Annuler",
      danger: false,
    });
  }

  focusTitle() {
    this.name.setAttribute("tabindex", "-1");
    this.name.focus();
  }
}
