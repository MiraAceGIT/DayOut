import { h } from "../../../shared/dom.js";

/** @type {Map<string | undefined, string>} */
const COLOR_KEY_BY_SLUG = new Map([
  ["soiree", "soiree"],
  ["sport", "sport"],
  ["conference", "conference"],
  ["tech", "hackathon"],
  ["hackathon", "hackathon"],
  ["culture", "culture"],
  ["forum-entreprises", "forum"],
]);

/** @param {{ slug: string } | null | undefined} category */
export function hasCharterColor(category) {
  return COLOR_KEY_BY_SLUG.has(category?.slug);
}

/** @param {{ slug: string } | null | undefined} category */
export function categoryClass(category) {
  const key = COLOR_KEY_BY_SLUG.get(category?.slug);
  return key ? `cat--${key}` : null;
}

/** @param {Pick<import("../../../model/event/event.js").Event, "categories">} event */
export function colorCategoryOf(event) {
  return event.categories.find(hasCharterColor) ?? event.categories[0] ?? null;
}

export function renderCategoryDot() {
  return h("span", { class: "cat-dot", "aria-hidden": "true" });
}
