import { messageFor } from "../../core/errors.js";
import { changeEventStatus, deleteEvent, fetchMyEvents } from "../../model/event/eventWriteService.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/event/event.js").Event} Event */

export class MyEventsController {
  /**
   * @param {{ view: Pick<import("../../view/event/MyEventsView.js").MyEventsView, "isReady" | "showLoading" | "endLoading" | "showError" | "showEvents" | "confirm">,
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
          onPublish: (e) => this.act(`Publier « ${e.title} » ? Il apparaîtra sur la carte.`, () => this.api.changeStatus(e.id, "published")),
          onCancel: (e) => this.act(`Annuler « ${e.title} » ? Les inscrits verront qu'il est annulé. C'est définitif.`, () => this.api.changeStatus(e.id, "cancelled")),
          onDelete: (e) => this.act(`Supprimer le brouillon « ${e.title} » ? C'est définitif.`, () => this.api.remove(e.id)),
        });
      },
    });
  }

  /** @param {string} question @param {() => Promise<unknown>} action */
  async act(question, action) {
    if (!this.view.confirm(question)) return;
    let failure = null;
    try {
      await action();
    } catch (error) {
      failure = error;
    }
    if (this.signal?.aborted) return;
    await this.load();
    if (failure) this.view.showError(messageFor(failure));
  }
}
