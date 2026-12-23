import { routeUrl } from "../../core/routes.js";
import { h } from "../../shared/dom.js";
import { icon } from "../components/icon/icon.js";

/**
 * Bulle de fiabilite (D14) sous « Mon profil », juste apres la connexion : pas de fond grise, la page reste
 * utilisable ; se ferme avec la croix, avec Echap ou en suivant le lien vers le profil.
 * @param {{ title: string, label: string, tone: string, score: string, linkLabel: string, onClose: () => void }} options
 * @returns {HTMLElement}
 */
export function renderReliabilityBubble({ title, label, tone, score, linkLabel, onClose }) {
  return h("div", { class: "reliability-bubble", role: "status", "aria-label": title },
    h("div", { class: "reliability-bubble__head" },
      h("p", { class: "reliability-bubble__title" }, title),
      h("button", { type: "button", class: "reliability-bubble__close", "aria-label": "Fermer", onclick: () => onClose() },
        icon("x", { size: 18 }))),
    h("p", { class: "reliability-bubble__level" },
      h("span", { class: `pill pill--${tone}` }, label), " ", h("strong", {}, score)),
    h("a", { class: "reliability-bubble__link", href: routeUrl("/profile"), onclick: () => onClose() }, linkLabel));
}
