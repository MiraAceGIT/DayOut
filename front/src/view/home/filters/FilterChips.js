import { h } from "../../../shared/dom.js";
import { categoryClass, renderCategoryDot } from "../../components/category/category.js";

/** @param {Element} button */
function toggle(button) {
  const on = button.getAttribute("aria-pressed") !== "true";
  button.setAttribute("aria-pressed", String(on));
  return on;
}

export class FilterChips {
  /** @param {{ filtersEl: HTMLElement, categoriesEl: HTMLElement }} elements */
  constructor({ filtersEl, categoriesEl }) {
    this.filtersEl = filtersEl;
    this.categoriesEl = categoriesEl;
    /** @type {(slug: string, on: boolean) => void} */
    this.onCategory = () => {};
  }

  get isReady() {
    return Boolean(this.filtersEl && this.categoriesEl);
  }

  /** @param {{ onFilter: (name: string, on: boolean) => void, onCategory: (slug: string, on: boolean) => void }} handlers
   * @param {AbortSignal} [signal] */
  bind({ onFilter, onCategory }, signal) {
    this.onCategory = onCategory;
    this.filtersEl.addEventListener("click", (e) => {
      const chip = /** @type {HTMLElement|null} */ (/** @type {Element} */ (e.target).closest("button[data-filter]"));
      if (!chip) return;
      onFilter(/** @type {string} */ (chip.dataset.filter), toggle(chip));
    }, { signal });
  }

  /** @param {import("../../../model/event/event.js").Category[]} categories @param {Set<string>} [active] */
  renderCategories(categories, active = new Set()) {
    this.categoriesEl.replaceChildren(...categories.map((category) =>
      h("button", {
        type: "button",
        class: ["chip chip--category", categoryClass(category)],
        "aria-pressed": String(active.has(category.slug)),
        onClick: (/** @type {MouseEvent} */ e) => this.onCategory(category.slug, toggle(/** @type {Element} */ (e.currentTarget))),
      },
        renderCategoryDot(),
        category.label,
      )
    ));
    this.categoriesEl.hidden = categories.length === 0;
  }
}
