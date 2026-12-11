import { messageFor } from "../../core/errors.js";
import { isCheckInOpen } from "../../model/checkIn/checkInWindow.js";
import { changeEventStatus, deleteEvent, fetchMyEvents } from "../../model/event/eventWriteService.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {import("../../view/event/eventActionsPresenter.js").EventAction} EventAction */

export class MyEventsController {
  /**
   * @param {{ view: Pick<import("../../view/event/MyEventsView.js").MyEventsView, "isReady" | "showLoading" | "endLoading" | "showError" | "showEvents"
   *     | "confirmPublish" | "confirmCancel" | "confirmDelete" | "showDone">,
   *   api?: { fetchMine: typeof fetchMyEvents, changeStatus: typeof changeEventStatus, remove: typeof deleteEvent }, now?: () => Date }} options
   */
  constructor({ view, api = { fetchMine: fetchMyEvents, changeStatus: changeEventStatus, remove: deleteEvent }, now = () => new Date() }) {
    this.view = view;
    this.api = api;
    this.now = now;
    this.loader = new PageLoader(view);
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  async start({ signal } = {}) {
    if (!this.view.isReady) return;
    this.signal = signal;
    this.loader = new PageLoader(this.view, { signal });
    await this.load();
  }

  async load() {
    await this.loader.run((signal) => this.api.fetchMine({ signal }), {
      onSuccess: (events) => {
        const now = this.now();
        const upcoming = events.filter((e) => new Date(e.endAt) > now).reverse(); // le plus proche d'abord
        const past = events.filter((e) => new Date(e.endAt) <= now);
        this.view.showEvents({ upcoming, past }, {
          canCheckIn: (e) => isCheckInOpen(e, now),
          onPublish: (e) => this.act(() => this.view.confirmPublish(e), () => this.api.changeStatus(e.id, "published"), "published"),
          onCancel: (e) => this.act(() => this.view.confirmCancel(e), () => this.api.changeStatus(e.id, "cancelled"), "cancelled"),
          onDelete: (e) => this.act(() => this.view.confirmDelete(e), () => this.api.remove(e.id), "deleted"),
        });
      },
    });
  }

  /**
   * Fenetre de confirmation, action, liste relue, puis message de reussite ou d'erreur.
   * @param {() => Promise<boolean>} confirm @param {() => Promise<unknown>} action @param {EventAction} done
   */
  async act(confirm, action, done) {
    if (!(await confirm())) return;
    let failure = null;
    try {
      await action();
    } catch (error) {
      failure = error;
    }
    if (this.signal?.aborted) return;
    await this.load();
    if (failure) this.view.showError(messageFor(failure));
    else this.view.showDone(done);
  }
}
