import { h } from "../../../shared/dom.js";
import { categoryClass, hasCharterColor, renderCategoryDot } from "../../components/category/category.js";

export class MapLegend {
  /** @param {HTMLElement|null} legendEl */
  constructor(legendEl) {
    this.legendEl = legendEl;
  }

  /** @param {import("../../../model/event/event.js").Category[]} categories */
  render(categories) {
    if (!this.legendEl) return;
    const item = (/** @type {string|null} */ className, /** @type {string} */ label) => h("li", { class: ["map-legend__item", className] }, renderCategoryDot(), label);
    const coloured = categories.filter(hasCharterColor);
    const items = coloured.map((c) => item(categoryClass(c), c.label));
    if (coloured.length < categories.length) items.push(item(null, "Autres"));
    this.legendEl.querySelector("ul")?.replaceChildren(...items);
    this.legendEl.hidden = categories.length === 0;
  }
}
