import { h } from "../../../../shared/dom.js";
import { detailUrl } from "../../../../core/routes.js";
import { renderEventCard } from "../eventCard/eventCard.js";

/** @param {import("../../../../model/event/eventSearch.js").SearchItem} item */
export function renderEventPopup({ event, distanceKm }) {
  const card = renderEventCard(event, { variant: "popup", distanceKm });
  // TODO inscription : bouton "S'inscrire" quand le parcours connecte existera.
  card.querySelector(".event-card__body")?.append(
    h("a", { class: "button button--primary button--small", href: detailUrl(event.id) }, "Voir l'événement"),
  );
  return card;
}
