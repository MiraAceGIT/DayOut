import { renderEventRow } from "../../components/event/eventRow/eventRow.js";

export class ResultsList {
  /** @param {HTMLElement} listEl */
  constructor(listEl) {
    this.listEl = listEl;
  }

  /** @param {boolean} busy */
  setBusy(busy) {
    this.listEl.setAttribute("aria-busy", String(busy));
  }

  /** @param {import("../../../model/event/eventSearch.js").SearchItem[]} items
   * @param {{ selectedId?: string|null, keyword?: string, onSelect?: (id: string) => void }} [options] */
  render(items, { selectedId = null, keyword = "", onSelect } = {}) {
    this.listEl.replaceChildren(...items.map((item) => renderEventRow(item, {
      selected: item.event.id === selectedId,
      keyword,
      onSelect,
    })));
  }

  clear() {
    this.listEl.replaceChildren();
  }

  /** @param {string|null} id @param {{ scroll?: boolean }} [options] */
  markSelected(id, { scroll = false } = {}) {
    for (const btn of /** @type {NodeListOf<HTMLElement>} */ (this.listEl.querySelectorAll(".event-card__select"))) {
      const selected = btn.dataset.eventId === String(id);
      if (selected) {
        btn.setAttribute("aria-current", "true");
        if (scroll) {
          const reduce = matchMedia("(prefers-reduced-motion: reduce)").matches;
          btn.closest(".event-card")?.scrollIntoView({ block: "nearest", behavior: reduce ? "auto" : "smooth" });
        }
      } else {
        btn.removeAttribute("aria-current");
      }
    }
  }
}
