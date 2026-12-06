import { MAX_PAGE_OFFSET } from "../../core/apiLimits.js";
import { normalizePageLimit } from "../../model/common/pageQueryMapper.js";
import { fetchUpcomingEventPage } from "../../model/event/eventService.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {Pick<import("../../view/event/EventsView.js").EventsView,
 *   "isReady" | "bind" | "showLoading" | "endLoading" | "appendEvents" | "showPagination" | "showError"
 * >} EventsViewPort */

export class EventsController {
  /** @param {{ view: EventsViewPort,
   * loadEvents?: typeof fetchUpcomingEventPage, limit?: number }} options */
  constructor({ view, loadEvents = fetchUpcomingEventPage, limit = 20 }) {
    this.view = view;
    this.loadEvents = loadEvents;
    this.loader = new PageLoader(view);
    this.limit = normalizePageLimit(limit);
    this.offset = 0;
    this.hasMore = true;
    this.started = false;
    /** @type {string|undefined} */
    this.from = undefined;
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  async start({ signal } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.loader = new PageLoader(this.view, { signal });
    // Instant fixe : un evenement qui se termine entre deux pages ne decale pas l'offset.
    this.from = new Date().toISOString();
    this.view.bind({ onLoadMore: () => this.loadMore() }, signal);
    await this.loadMore();
  }

  async loadMore() {
    if (!this.hasMore) return;
    await this.loader.run((signal) => this.loadEvents({ limit: this.limit, offset: this.offset, from: this.from, signal }), {
      onSuccess: (page) => {
        this.view.appendEvents(page.items);
        this.offset = page.offset + page.items.length;
        const limitReached = page.hasMore && this.offset > MAX_PAGE_OFFSET;
        this.hasMore = page.hasMore && !limitReached;
        this.view.showPagination({ hasMore: this.hasMore, limitReached });
      },
    });
  }
}
