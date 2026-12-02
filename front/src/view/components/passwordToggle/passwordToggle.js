import { h } from "../../../shared/dom.js";
import { icon } from "../icon/icon.js";

/**
 * Bouton afficher / masquer d'un champ mot de passe, a placer dans un `.password-field`. Libelle fixe : seul
 * `aria-pressed` change, c'est lui que les lecteurs d'ecran annoncent (« bouton bascule, enfonce »).
 * @param {HTMLInputElement} input
 * @returns {HTMLButtonElement}
 */
export function passwordToggle(input) {
  const button = /** @type {HTMLButtonElement} */ (h("button", {
    type: "button",
    class: "password-toggle",
    "aria-controls": input.id,
    "aria-pressed": "false",
    "aria-label": "Afficher le mot de passe",
    onclick: () => {
      const shown = input.type === "password";
      input.type = shown ? "text" : "password";
      button.setAttribute("aria-pressed", String(shown));
      button.replaceChildren(icon(shown ? "eye-off" : "eye", { size: 20 }));
    },
  }, icon("eye", { size: 20 })));
  return button;
}
