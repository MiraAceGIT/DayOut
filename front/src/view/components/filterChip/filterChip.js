import { h } from "../../../shared/dom.js";
import { categoryClass, renderCategoryDot } from "../category/category.js";

/**
 * Etat d'une pastille : activee ou non, et combien de resultats elle donnerait.
 * Une pastille qui menerait a zero resultat est grisee, sauf si elle est deja activee (pour pouvoir la retirer).
 * @param {HTMLButtonElement} chip @param {{ pressed: boolean, count?: number }} state
 */
export function syncChip(chip, { pressed, count }) {
  chip.setAttribute("aria-pressed", String(pressed));
  chip.disabled = count === 0 && !pressed;
  let badge = chip.querySelector(".chip__count");
  if (count === undefined) {
    badge?.remove();
    return;
  }
  if (!badge) {
    badge = h("span", { class: "chip__count" });
    chip.append(badge);
  }
  badge.textContent = String(count);
}

/** @param {{ slug: string, label: string }} category */
export function renderCategoryChip(category) {
  return h("button", { type: "button", class: ["chip chip--category", categoryClass(category)], "data-category": category.slug, "aria-pressed": "false" },
    renderCategoryDot(),
    category.label,
  );
}

/** @param {Element} chip */
export const isPressed = (chip) => chip.getAttribute("aria-pressed") === "true";
