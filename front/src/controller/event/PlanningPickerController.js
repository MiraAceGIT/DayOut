import { isApiError } from "../../core/errors.js";
import { conflictCount, eventDays, isFull, planningsForEvent } from "../../model/planning/planning.js";
import { addEventToPlanning, createPlanning, fetchPlannings } from "../../model/planning/planningService.js";
import { currentSession } from "../../model/session/SessionStore.js";

/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {import("../../view/planning/planningPresenter.js").PickerErrorKind} PickerErrorKind */
/** @typedef {import("../../view/event/planningPicker/PlanningPickerView.js").PlanningPick} PlanningPick */
/** @typedef {Pick<import("../../view/event/planningPicker/PlanningPickerView.js").PlanningPickerView,
 *   "bind" | "showSignIn" | "showClosed" | "showLoading" | "showChoices" | "showSaving" | "showAdded" | "showError">} PlanningPickerViewPort */

/** @param {unknown} error @returns {PickerErrorKind} */
export function pickerErrorKind(error) {
  if (!isApiError(error)) return "failed";
  if (error.code === "PLANNING_FULL") return "full";
  if (error.code === "PLANNING_EVENT_OUTSIDE_DAY") return "outsideDay";
  if (error.code === "EVENT_NOT_FOUND") return "eventGone";
  if (error.status === 401) return "signedOut";
  if (error.type === "network" || error.type === "timeout" || error.status >= 500) return "unavailable";
  return "failed";
}

/** « Ajouter à mon planning » : un planning existant du jour de l'événement, ou un nouveau. */
export class PlanningPickerController {
  /** @param {{ view: PlanningPickerViewPort, loadPlannings?: typeof fetchPlannings, create?: typeof createPlanning,
   *   addEvent?: typeof addEventToPlanning, sessionStore?: typeof currentSession }} options */
  constructor({ view, loadPlannings = fetchPlannings, create = createPlanning, addEvent = addEventToPlanning, sessionStore = currentSession }) {
    this.view = view;
    this.loadPlannings = loadPlannings;
    this.create = create;
    this.addEvent = addEvent;
    this.sessionStore = sessionStore;
    /** @type {Event|null} */
    this.event = null;
    /** @type {AbortSignal|undefined} */
    this.signal = undefined;
    this.busy = false;
  }

  /** @param {AbortSignal} [signal] */
  bind(signal) {
    this.signal = signal;
    this.view.bind({ onOpen: () => this.open(), onSubmit: (pick) => this.submit(pick) }, signal);
    const unsubscribe = this.sessionStore.subscribe(() => {
      if (this.event) this.show(this.event);
    });
    signal?.addEventListener("abort", unsubscribe, { once: true });
  }

  /** @param {Event} event */
  show(event) {
    this.event = event;
    if (this.sessionStore.user) this.view.showClosed();
    else this.view.showSignIn();
  }

  async open() {
    const event = this.event;
    if (!event || this.busy) return;
    this.busy = true;
    this.view.showLoading();
    try {
      const plannings = planningsForEvent(await this.loadPlannings({ signal: this.signal }), event);
      if (this.signal?.aborted) return;
      this.view.showChoices({
        choices: plannings.map((planning) => ({ id: planning.id, name: planning.name, eventCount: planning.eventCount, full: isFull(planning) })),
        days: eventDays(event),
      });
    } catch (error) {
      if (!this.signal?.aborted) this.view.showError(pickerErrorKind(error));
    } finally {
      this.busy = false;
    }
  }

  /** @param {PlanningPick} pick */
  async submit(pick) {
    const event = this.event;
    if (!event || this.busy) return;
    if ("name" in pick && pick.name.trim() === "") return this.view.showError("nameRequired");
    this.busy = true;
    this.view.showSaving();
    const options = { signal: this.signal };
    try {
      const planningId = "planningId" in pick
        ? pick.planningId
        : (await this.create({ name: pick.name, day: pick.day }, options)).id;
      const planning = await this.addEvent(planningId, event.id, options);
      if (!this.signal?.aborted) this.view.showAdded({ id: planning.id, name: planning.name, conflicts: conflictCount(planning) });
    } catch (error) {
      if (!this.signal?.aborted) this.view.showError(pickerErrorKind(error));
    } finally {
      this.busy = false;
    }
  }
}
