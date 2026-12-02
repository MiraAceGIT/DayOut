import { h } from "../../../../shared/dom.js";
import { routeUrl } from "../../../../core/routes.js";
import { renderEventCard } from "../eventCard/eventCard.js";

/** @param {import("../../../../model/domain/event/eventSearch.js").SearchItem} item */
export function renderEventPopup({ event, distanceKm }) {
  const card = renderEventCard(event, { variant: "popup", distanceKm });
  // La page de connexion n'existe pas encore : on renvoie vers le detail (infos, billetterie) plutot que vers une 404.
  // TODO inscription : bouton "S'inscrire" quand le parcours connecte existera.
  const detailUrl = new URL(routeUrl("/event"));
  detailUrl.searchParams.set("id", String(event.id));
  card.querySelector(".event-card__body")?.append(
    h("a", { class: "button button--primary button--small", href: detailUrl.href }, "Voir l'événement"),
  );
  return card;
}
