import { isPressed, renderCategoryChip, syncChip } from "../../components/filterChip/filterChip.js";

/** @typedef {import("../../../model/event/eventFilterParams.js").FilterState} FilterState */
/** @typedef {import("../../../model/mapSearch/MapSearch.js").FilterCounts} FilterCounts */

/** @param {Event} e @param {string} selector */
const chipOf = (e, selector) => /** @type {HTMLButtonElement | null} */ (/** @type {Element} */ (e.target).closest(selector));

export class FilterChips {
  /** @param {{ filtersEl: HTMLElement, categoriesEl: HTMLElement }} elements */
  constructor({ filtersEl, categoriesEl }) {
    this.filtersEl = filtersEl;
    this.categoriesEl = categoriesEl;
  }

  get isReady() {
    return Boolean(this.filtersEl && this.categoriesEl);
  }

  /**
   * @param {{ onFilter: (name: string, on: boolean) => void, onPeriod: (period: string | null) => void,
   *   onCategory: (slug: string, on: boolean) => void }} handlers
   * @param {AbortSignal} [signal]
   */
  bind({ onFilter, onPeriod, onCategory }, signal) {
    this.filtersEl.addEventListener("click", (e) => {
      const chip = chipOf(e, "button[data-filter], button[data-period]");
      if (!chip || chip.disabled) return;
      const on = !isPressed(chip);
      if (chip.dataset.period) onPeriod(on ? chip.dataset.period : null);
      else onFilter(/** @type {string} */ (chip.dataset.filter), on);
    }, { signal });
    this.categoriesEl.addEventListener("click", (e) => {
      const chip = chipOf(e, "button[data-category]");
      if (chip && !chip.disabled) onCategory(/** @type {string} */ (chip.dataset.category), !isPressed(chip));
    }, { signal });
  }

  /** @param {import("../../../model/event/event.js").Category[]} categories @param {Set<string>} [active] */
  renderCategories(categories, active = new Set()) {
    this.categoriesEl.replaceChildren(...categories.map((category) => {
      const chip = /** @type {HTMLButtonElement} */ (renderCategoryChip(category));
      syncChip(chip, { pressed: active.has(category.slug) });
      return chip;
    }));
    this.categoriesEl.hidden = categories.length === 0;
  }

  /** @param {FilterState} filters @param {FilterCounts} counts */
  sync(filters, counts) {
    for (const chip of this.filtersEl.querySelectorAll("button")) {
      const { period, filter } = chip.dataset;
      if (period) syncChip(chip, { pressed: filters.period === period, count: counts.periods[period] });
      else if (filter === "free" || filter === "available") syncChip(chip, { pressed: filters[filter], count: counts[filter] });
    }
    for (const chip of this.categoriesEl.querySelectorAll("button")) {
      const slug = chip.dataset.category ?? "";
      syncChip(chip, { pressed: filters.categories.has(slug), count: counts.categories[slug] });
    }
  }
}
