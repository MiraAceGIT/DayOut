import { isApiError, messageFor } from "../../core/errors.js";
import { conflictCount, defaultPlanning, isRouted, parisDay } from "../../model/planning/planning.js";
import { deletePlanning, fetchPlanning, fetchPlanningLegs, fetchPlannings, removeEventFromPlanning, updatePlanning }
  from "../../model/planning/planningService.js";
import { LatestTask } from "../../shared/LatestTask.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/planning/planning.js").Planning} Planning */
/** @typedef {import("../../model/planning/planning.js").PlanningSummary} PlanningSummary */
/** @typedef {import("../../model/route/routeMapper.js").TravelMode} TravelMode */
/** @typedef {Pick<import("../../view/planning/PlanningView.js").PlanningView, "isReady" | "bind" | "showLoading" | "endLoading"
 *   | "showError" | "showEmpty" | "showPlanning" | "showLegs" | "showTravelMode" | "showLegsSource" | "setBusy"
 *   | "announceRemoved" | "showActionError" | "confirmDelete" | "confirmRemoveEvent">} PlanningViewPort */

/**
 * Page « Mon planning ». Le détail arrive avec des trajets estimés (réponse immédiate), puis les trajets calculés par
 * itinéraire les remplacent quand le serveur les a (OSRM, PRIM) : la page n'attend jamais un calculateur externe.
 */
export class PlanningController {
  /** @param {{ view: PlanningViewPort, loadPlannings?: typeof fetchPlannings,
   *   loadPlanning?: typeof fetchPlanning, loadLegs?: typeof fetchPlanningLegs, update?: typeof updatePlanning,
   *   removeEvent?: typeof removeEventFromPlanning, destroy?: typeof deletePlanning, today?: () => string }} options */
  constructor({ view, loadPlannings = fetchPlannings, loadPlanning = fetchPlanning, loadLegs = fetchPlanningLegs,
    update = updatePlanning, removeEvent = removeEventFromPlanning, destroy = deletePlanning, today = () => parisDay(Date.now()) }) {
    this.view = view;
    this.loadPlannings = loadPlannings;
    this.loadPlanning = loadPlanning;
    this.loadLegs = loadLegs;
    this.update = update;
    this.removeEventFrom = removeEvent;
    this.destroy = destroy;
    this.today = today;
    this.loader = new PageLoader(view);
    this.routing = new LatestTask();
    /** @type {PlanningSummary[]} */
    this.plannings = [];
    /** @type {Planning|null} */
    this.planning = null;
    /** @type {string|null} */
    this.requestedId = null;
    /** @type {AbortSignal|undefined} */
    this.signal = undefined;
    this.setParam = (/** @type {string} */ _name, /** @type {string} */ _value) => {};
    this.busy = false;
    this.started = false;
  }

  /** @param {{ id?: string|null, signal?: AbortSignal, setParam?: (name: string, value: string) => void }} [options] */
  async start({ id = null, signal, setParam = () => {} } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.signal = signal;
    this.setParam = setParam;
    this.requestedId = id || null;
    this.loader = new PageLoader(this.view, { signal });
    this.view.bind({
      onRetry: () => this.load(),
      onSelect: (planningId) => this.open(planningId),
      onTravelModeChange: (mode) => this.changeTravelMode(mode),
      onRemoveEvent: (eventId) => this.removeEvent(eventId),
      onDelete: () => this.deleteCurrent(),
    }, signal);
    signal?.addEventListener("abort", () => this.routing.cancel(), { once: true });
    await this.load();
  }

  async load() {
    /** @type {PlanningSummary[]|null} */
    let plannings = null;
    await this.loader.run((signal) => this.loadPlannings({ signal }), { onSuccess: (result) => { plannings = result; } });
    if (plannings === null) return;
    this.plannings = plannings;
    await this.openDefault();
  }

  async openDefault() {
    const chosen = this.plannings.find((planning) => planning.id === this.requestedId) ?? defaultPlanning(this.plannings, this.today());
    if (chosen === null) {
      this.planning = null;
      this.setParam("id", "");
      return this.view.showEmpty();
    }
    await this.open(chosen.id);
  }

  /** @param {string} id */
  async open(id) {
    this.requestedId = id;
    this.setParam("id", id);
    let gone = false;
    await this.loader.run((signal) => this.loadPlanning(id, { signal }), {
      onSuccess: (planning) => this.show(planning),
      onError: (error) => {
        gone = isApiError(error) && error.status === 404;
        return gone;
      },
    });
    if (!gone) return;
    this.plannings = this.plannings.filter((planning) => planning.id !== id);
    this.requestedId = null;
    await this.openDefault();
  }

  /** @param {Planning} planning */
  show(planning) {
    this.planning = planning;
    this.plannings = this.plannings.map((summary) => summary.id === planning.id
      ? { ...summary, name: planning.name, travelMode: planning.travelMode, eventCount: planning.events.length }
      : summary);
    this.view.showPlanning(planning, this.plannings, conflictCount(planning));
    void this.refineLegs(planning);
  }

  /** @param {Planning} planning */
  async refineLegs(planning) {
    const task = this.routing.start();
    if (planning.legs.length === 0) return this.view.showLegsSource("routing");
    this.view.showLegsSource("pending");
    const signal = this.signal ? AbortSignal.any([this.signal, task.signal]) : task.signal;
    try {
      const legs = await this.loadLegs(planning.id, { signal });
      if (!task.isCurrent() || signal.aborted || this.planning !== planning) return;
      const routed = { ...planning, legs };
      this.planning = routed;
      this.view.showLegs(routed, conflictCount(routed));
      this.view.showLegsSource(isRouted(routed) ? "routing" : "estimate");
    } catch {
      if (task.isCurrent() && !signal.aborted) this.view.showLegsSource("estimate");
    }
  }

  /** @param {TravelMode} mode */
  async changeTravelMode(mode) {
    const planning = this.planning;
    if (!planning || mode === planning.travelMode) return;
    this.view.showTravelMode(mode);
    const changed = await this.write(() => this.update(planning.id, { travelMode: mode }, { signal: this.signal }));
    if (changed) this.show(changed);
    else this.view.showTravelMode(planning.travelMode);
  }

  /** @param {string} eventId */
  async removeEvent(eventId) {
    const planning = this.planning;
    const event = planning?.events.find((item) => item.id === eventId);
    if (!planning || !event) return;
    // Demander confirmation avant de retirer l'evenement
    if (!(await this.view.confirmRemoveEvent(event.title))) return;
    const changed = await this.write(() => this.removeEventFrom(planning.id, eventId, { signal: this.signal }));
    if (!changed) return;
    this.show(changed);
    this.view.announceRemoved(event.title);
  }

  async deleteCurrent() {
    const planning = this.planning;
    if (!planning || !(await this.view.confirmDelete(planning.name))) return;
    const deleted = await this.write(async () => {
      await this.destroy(planning.id, { signal: this.signal });
      return planning;
    });
    if (!deleted) return;
    this.plannings = this.plannings.filter((summary) => summary.id !== planning.id);
    this.requestedId = null;
    await this.openDefault();
  }

  /** @template T @param {() => Promise<T>} task @returns {Promise<T|null>} */
  async write(task) {
    if (this.busy) return null;
    this.busy = true;
    this.view.setBusy(true);
    try {
      return await task();
    } catch (error) {
      if (!this.signal?.aborted) this.view.showActionError(messageFor(error));
      return null;
    } finally {
      this.busy = false;
      if (!this.signal?.aborted) this.view.setBusy(false);
    }
  }
}
