import { h } from "../../../../shared/dom.js";
import { detailUrl } from "../../../../core/routes.js";
import { formatDate, formatEventWhen } from "../../../../shared/format.js";
import { excerptAround, highlight } from "../../../../shared/highlight.js";
import { categoryClass, colorCategoryOf } from "../../category/category.js";
import { setCover } from "../../cover/cover.js";
import { icon } from "../../icon/icon.js";
import { distanceText, joinMeta } from "../eventMeta/eventMeta.js";
import { renderCategoryPill, renderPlacesPill, renderPricePill } from "../../pill/pill.js";

/** @param {import("../../../../model/event/event.js").Event} event */
function renderMedia(event, { withPills = false, keyword = "" } = {}) {
  const cover = event.coverImageUrl ? setCover(/** @type {HTMLImageElement} */ (h("img", {
    class: "event-card__image",
    alt: "", width: 640, height: 360, loading: "lazy", decoding: "async",
  })), event.coverImageUrl) : null;
  // Sans image, le fond couleur de la categorie suffit : pas d'illustration generique repetee sur chaque carte.
  if (cover) cover.onerror = () => cover.remove();

  return h("div", { class: ["event-card__media", cover ? null : "event-card__media--plain"] },
    cover,
    event.startAt ? h("span", { class: "event-card__date", "aria-hidden": "true" },
      h("strong", {}, formatDate(event.startAt, { options: { day: "numeric" } })),
      h("span", {}, formatDate(event.startAt, { options: { month: "short" } }).replace(".", ""))) : null,
    withPills && event.categories.length
      ? h("div", { class: "pill-row event-card__tags" }, event.categories.map((category) => renderCategoryPill(category, { keyword })))
      : null,
  );
}

/** @param {string} name @param {...unknown} content */
function metaLine(name, ...content) {
  return h("p", { class: "event-card__meta" }, icon(name, { size: 16, className: "event-card__meta-icon" }), h("span", {}, ...content));
}

/**
 * @param {import("../../../../model/event/event.js").Event} event
 * @param {{ variant?: "grid"|"compact"|"popup", distanceKm?: number|null, selected?: boolean, keyword?: string, onSelect?: (id: string) => void }} [options]
 */
export function renderEventCard(event, { variant = "grid", distanceKm = null, selected = false, keyword = "", onSelect } = {}) {
  const compact = variant === "compact";
  const popup = variant === "popup";
  const grid = variant === "grid";
  const eventUrl = detailUrl(event.id);
  const descriptionExcerpt = compact && event.description ? excerptAround(event.description, keyword) : null;
  const place = joinMeta(event.venueName, event.city);
  const distance = compact || distanceKm !== null ? distanceText(distanceKm, { unknown: "Position inconnue" }) : "";

  return h("article", { class: ["event-card", `event-card--${variant}`, categoryClass(colorCategoryOf(event))] },
    renderMedia(event, { withPills: grid, keyword }),
    h("div", { class: "event-card__body" },
      !grid && event.categories.length
        ? h("div", { class: "pill-row" }, event.categories.map((category) => renderCategoryPill(category, { keyword })))
        : null,
      h(popup ? "h3" : "h2", { class: "event-card__title" },
        compact
          ? h("button", {
            type: "button", class: "event-card__select", dataset: { eventId: event.id },
            "aria-current": selected ? "true" : null, onClick: () => onSelect?.(event.id),
          }, highlight(event.title, keyword))
          : h("a", { class: "event-card__link", href: eventUrl }, highlight(event.title, keyword)),
      ),
      event.startAt ? metaLine("clock",
        h("time", { datetime: event.startAt, title: "Heure de Paris" }, formatEventWhen(event.startAt, event.endAt, { withEnd: !compact }))) : null,
      place || distance ? metaLine("map-pin", highlight(joinMeta(place, distance), keyword)) : null,
      grid && event.description ? h("p", { class: "event-card__desc" }, highlight(event.description, keyword)) : null,
      compact && descriptionExcerpt ? h("p", { class: "event-card__desc" }, highlight(descriptionExcerpt, keyword)) : null,
      h("div", { class: "pill-row event-card__status" },
        renderPricePill(event),
        renderPlacesPill(event, { showPlenty: true }),
      ),
      compact ? h("a", { class: "event-card__details", href: eventUrl },
        "Voir l’événement", h("span", { class: "visually-hidden" }, ` : ${event.title}`)) : null,
    ),
  );
}
