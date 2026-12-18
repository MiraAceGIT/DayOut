import { MAX_PAGE_OFFSET } from "../../core/apiLimits.js";
import { fetchCategories } from "../../model/category/categoryService.js";
import { cleanKeyword } from "../../model/common/keyword.js";
import { normalizePageLimit } from "../../model/common/pageQueryMapper.js";
import { activeFilterCount, dayRange, emptyFilters, filtersFromParams, filtersToParams } from "../../model/event/eventFilterParams.js";
import { isPeriod } from "../../model/event/eventFilters.js";
import { LIST_SORTS } from "../../model/event/eventRequestMapper.js";
import { fetchUpcomingEventPage } from "../../model/event/eventService.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/event/eventFilterParams.js").FilterState} FilterState */
/** @typedef {Pick<import("../../view/event/EventsView.js").EventsView,
 *   "isReady" | "bind" | "showLoading" | "endLoading" | "appendEvents" | "showPagination" | "showError"
 *   | "clear" | "showFilters" | "renderCategories"
 * >} EventsViewPort */

export class EventsController {
  /** @param {{ view: EventsViewPort, loadEvents?: typeof fetchUpcomingEventPage,
   *   loadCategories?: typeof fetchCategories, limit?: number }} options */
  constructor({ view, loadEvents = fetchUpcomingEventPage, loadCategories = fetchCategories, limit = 20 }) {
    this.view = view;
    this.loadEvents = loadEvents;
    this.loadCategories = loadCategories;
    this.loader = new PageLoader(view);
    this.limit = normalizePageLimit(limit);
    this.offset = 0;
    this.hasMore = true;
    this.started = false;
    /** @type {string|undefined} */
    this.from = undefined;
    /** @type {FilterState} */
    this.filters = emptyFilters(LIST_SORTS);
    this.keyword = "";
    /** @type {AbortSignal|undefined} */
    this.pageSignal = undefined;
    /** @type {AbortController|null} */
    this.request = null;
    /** @type {(name: string, value: string) => void} */
    this.setParam = () => {};
  }

  /** @param {{ signal?: AbortSignal, params?: URLSearchParams, setParam?: (name: string, value: string) => void }} [options] */
  async start({ signal, params, setParam = () => {} } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.pageSignal = signal;
    this.setParam = setParam;
    if (params) {
      this.filters = filtersFromParams(params, LIST_SORTS);
      this.keyword = cleanKeyword(params.get("q") ?? "");
    }
    this.view.bind({
      onLoadMore: () => this.loadMore(),
      onQuery: (text) => this.search(text),
      onPeriod: (period) => this.change(isPeriod(period) ? { period, startDate: null, endDate: null } : { period: null }),
      onDates: (start, end) => this.change({ ...dayRange(start, end), period: null }),
      onFilter: (name, on) => {
        if (name === "free" || name === "available") void this.change({ [name]: on });
      },
      onCategory: (slug, on) => {
        const categories = new Set(this.filters.categories);
        if (on) categories.add(slug);
        else categories.delete(slug);
        void this.change({ categories });
      },
      onSort: (sort) => this.change({ sort: LIST_SORTS.includes(sort) ? sort : LIST_SORTS[0] }),
      onReset: () => {
        this.keyword = "";
        void this.change({ ...emptyFilters(LIST_SORTS), sort: this.filters.sort });
      },
    }, signal);
    this.showFilters();
    void this.showCategories(signal);
    await this.reload();
  }

  /** @param {AbortSignal} [signal] */
  async showCategories(signal) {
    try {
      this.view.renderCategories(await this.loadCategories({ signal }), this.filters.categories);
    } catch {
      this.view.renderCategories([], this.filters.categories);
    }
  }

  showFilters() {
    this.view.showFilters(this.filters, this.keyword, activeFilterCount(this.filters) + (this.keyword ? 1 : 0));
  }

  /** @param {string} text */
  search(text) {
    const keyword = cleanKeyword(text);
    if (keyword === this.keyword) return Promise.resolve();
    this.keyword = keyword;
    return this.change({});
  }

  /** @param {Partial<FilterState>} change */
  change(change) {
    this.filters = { ...this.filters, ...change };
    for (const [name, value] of filtersToParams(this.filters, LIST_SORTS)) this.setParam(name, value);
    this.setParam("q", this.keyword);
    this.showFilters();
    return this.reload();
  }

  // Une nouvelle recherche annule celle en cours et repart de la premiere page.
  async reload() {
    this.request?.abort();
    this.request = new AbortController();
    const signals = [this.request.signal, this.pageSignal].filter((s) => s !== undefined);
    this.loader = new PageLoader(this.view, { signal: AbortSignal.any(signals) });
    // Instant fixe : un evenement qui se termine entre deux pages ne decale pas l'offset.
    this.from = new Date().toISOString();
    this.offset = 0;
    this.hasMore = true;
    this.view.clear();
    await this.loadMore();
  }

  async loadMore() {
    if (!this.hasMore) return;
    const filtered = activeFilterCount(this.filters) > 0 || this.keyword !== "";
    await this.loader.run((signal) => this.loadEvents({
      limit: this.limit, offset: this.offset, from: this.from, query: this.keyword, filters: this.filters, signal,
    }), {
      onSuccess: (page) => {
        this.view.appendEvents(page.items);
        this.offset = page.offset + page.items.length;
        const limitReached = page.hasMore && this.offset > MAX_PAGE_OFFSET;
        this.hasMore = page.hasMore && !limitReached;
        this.view.showPagination({ hasMore: this.hasMore, limitReached, total: page.total, filtered });
      },
    });
  }
}
