import { DateRange } from "../components/dateRange/dateRange.js";
import { renderEventCard } from "../components/event/eventCard/eventCard.js";
import { isPressed, renderCategoryChip, syncChip } from "../components/filterChip/filterChip.js";
import { errorStatus, paginationStatus } from "./eventsMessages.js";

/** @typedef {import("../../model/event/eventFilterParams.js").FilterState} FilterState */

const QUERY_DELAY_MS = 350;

/** @param {Event} e @param {string} selector */
const chipOf = (e, selector) => /** @type {HTMLButtonElement | null} */ (/** @type {Element} */ (e.target).closest(selector));

export class EventsView {
  /** @param {ParentNode} [root] */
  constructor(root = document) {
    this.listEl   = /** @type {HTMLElement} */ (root.querySelector("#events-list"));
    this.errorEl  = /** @type {HTMLElement} */ (root.querySelector("#events-error"));
    this.statusEl = /** @type {HTMLElement} */ (root.querySelector("#events-status"));
    this.moreBtn  = /** @type {HTMLButtonElement} */ (root.querySelector("#events-more"));
    this.form     = /** @type {HTMLFormElement} */ (root.querySelector("#events-filters"));
    this.queryEl  = /** @type {HTMLInputElement} */ (root.querySelector("#events-q"));
    this.sortEl   = /** @type {HTMLSelectElement} */ (root.querySelector("#events-sort"));
    this.dates    = new DateRange(root, "events");
    this.chipsEl  = /** @type {HTMLElement} */ (root.querySelector("#events-chips"));
    this.categoriesEl = /** @type {HTMLElement} */ (root.querySelector("#events-categories"));
    this.resetBtn = /** @type {HTMLButtonElement} */ (root.querySelector("#events-reset"));
    this.emptyEl  = /** @type {HTMLElement} */ (root.querySelector("#events-empty"));
    this.emptyResetBtn = /** @type {HTMLButtonElement} */ (root.querySelector("#events-empty-reset"));
    this.count = 0;
    /** @type {ReturnType<typeof setTimeout> | undefined} */
    this.queryTimer = undefined;
  }

  get isReady() {
    return Boolean(this.listEl && this.errorEl && this.statusEl && this.moreBtn && this.form && this.queryEl && this.sortEl && this.dates.isReady
      && this.chipsEl && this.categoriesEl && this.resetBtn && this.emptyEl && this.emptyResetBtn);
  }

  /**
   * @param {{ onLoadMore: () => void, onQuery: (text: string) => void, onPeriod: (period: string | null) => void,
   *   onDates: (start: string | null, end: string | null) => void, onFilter: (name: string, on: boolean) => void, onCategory: (slug: string, on: boolean) => void,
   *   onSort: (sort: string) => void, onReset: () => void }} handlers
   * @param {AbortSignal} [signal]
   */
  bind({ onLoadMore, onQuery, onPeriod, onDates, onFilter, onCategory, onSort, onReset }, signal) {
    this.moreBtn.addEventListener("click", onLoadMore, { signal });
    const submitQuery = () => {
      clearTimeout(this.queryTimer);
      onQuery(this.queryEl.value);
    };
    this.form.addEventListener("submit", (e) => {
      e.preventDefault();
      submitQuery();
    }, { signal });
    this.queryEl.addEventListener("input", () => {
      clearTimeout(this.queryTimer);
      this.queryTimer = setTimeout(submitQuery, QUERY_DELAY_MS);
    }, { signal });
    signal?.addEventListener("abort", () => clearTimeout(this.queryTimer), { once: true });
    this.chipsEl.addEventListener("click", (e) => {
      const chip = chipOf(e, "button[data-period], button[data-filter]");
      if (!chip) return;
      const on = !isPressed(chip);
      if (chip.dataset.period) onPeriod(on ? chip.dataset.period : null);
      else onFilter(chip.dataset.filter ?? "", on);
    }, { signal });
    this.categoriesEl.addEventListener("click", (e) => {
      const chip = chipOf(e, "button[data-category]");
      if (chip) onCategory(chip.dataset.category ?? "", !isPressed(chip));
    }, { signal });
    this.sortEl.addEventListener("change", () => onSort(this.sortEl.value), { signal });
    this.dates.bind(onDates, signal);
    this.resetBtn.addEventListener("click", onReset, { signal });
    this.emptyResetBtn.addEventListener("click", onReset, { signal });
  }

  /** @param {import("../../model/event/event.js").Category[]} categories @param {Set<string>} active */
  renderCategories(categories, active) {
    this.categoriesEl.replaceChildren(...categories.map((category) => {
      const chip = /** @type {HTMLButtonElement} */ (renderCategoryChip(category));
      syncChip(chip, { pressed: active.has(category.slug) });
      return chip;
    }));
    this.categoriesEl.hidden = categories.length === 0;
  }

  /** @param {FilterState} filters @param {string} keyword @param {number} active nombre de criteres actifs */
  showFilters(filters, keyword, active) {
    for (const chip of this.chipsEl.querySelectorAll("button")) {
      const { period, filter } = chip.dataset;
      if (period) syncChip(chip, { pressed: filters.period === period });
      else if (filter === "free" || filter === "available") syncChip(chip, { pressed: filters[filter] });
    }
    for (const chip of this.categoriesEl.querySelectorAll("button")) {
      syncChip(chip, { pressed: filters.categories.has(chip.dataset.category ?? "") });
    }
    if (document.activeElement !== this.queryEl) this.queryEl.value = keyword;
    this.sortEl.value = filters.sort;
    this.dates.set(filters);
    this.resetBtn.hidden = active === 0;
    this.resetBtn.textContent = `Effacer les filtres (${active})`;
    this.emptyResetBtn.hidden = active === 0;
  }

  /** @param {string} message */
  setStatus(message) {
    this.statusEl.textContent = message;
  }

  clear() {
    this.listEl.replaceChildren();
    this.count = 0;
    this.emptyEl.hidden = true;
  }

  showLoading() {
    this.errorEl.textContent = "";
    this.listEl.setAttribute("aria-busy", "true");
    this.moreBtn.disabled = true;
    this.setStatus("Chargement des événements…");
  }

  endLoading() {
    this.listEl.setAttribute("aria-busy", "false");
    this.moreBtn.disabled = false;
  }

  /** @param {import("../../model/event/event.js").Event[]} events */
  appendEvents(events) {
    this.listEl.append(...events.map((event) => renderEventCard(event)));
    this.count += events.length;
  }

  /** @param {{ hasMore: boolean, limitReached?: boolean, total?: number | null, filtered?: boolean }} options */
  showPagination({ hasMore, limitReached = false, total = null, filtered = false }) {
    this.moreBtn.hidden = !hasMore;
    this.moreBtn.textContent = "Voir plus";
    this.emptyEl.hidden = this.count > 0 || hasMore;
    this.setStatus(paginationStatus(this.count, { hasMore, limitReached, total, filtered }));
  }

  /** @param {string} message */
  showError(message) {
    this.setStatus(errorStatus(this.count));
    this.errorEl.textContent = message;
    this.moreBtn.hidden = false;
    this.moreBtn.textContent = "Réessayer";
  }
}
