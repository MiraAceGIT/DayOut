import { h } from "../../../shared/dom.js";

/**
 * Fenetres modales de l'application, sur la balise native <dialog> (showModal) : le navigateur bloque le reste
 * de la page, ferme sur Echap, met le focus dans la fenetre puis le rend au bouton d'origine a la fermeture.
 * Remplace window.confirm / window.alert : memes usages, mais aux couleurs de DayOut.
 */

/** @typedef {{ label: string, value: string, className: string, autofocus?: boolean }} DialogAction */

/**
 * Un paragraphe (une ligne) du texte : une chaine, ou des morceaux dont { strong } est mis en gras.
 * Exemple : ["Votre inscription à ", { strong: "Soirée" }, " est confirmée."]
 * @typedef {string | Array<string | { strong: string }>} DialogParagraph
 */

/** Tout passe par textContent (h) : un titre d'evenement contenant du HTML reste du texte. @param {DialogParagraph} content */
function paragraph(content) {
  const parts = typeof content === "string" ? [content] : content;
  return h("p", {}, parts.map((part) => (typeof part === "string" ? part : h("strong", {}, part.strong))));
}

let count = 0;

/**
 * @param {{ title: string, message: string | DialogParagraph[], actions: DialogAction[] }} options
 *   message : une chaine (un paragraphe) ou une liste de paragraphes, un par ligne
 * @returns {Promise<string>} la valeur du bouton clique, "" si la fenetre est fermee par Echap
 */
function openDialog({ title, message, actions }) {
  const id = `dialog-${++count}`;
  const dialog = /** @type {HTMLDialogElement} */ (h("dialog",
    { class: "dialog", "aria-labelledby": `${id}-title`, "aria-describedby": `${id}-message` },
    h("h2", { id: `${id}-title`, class: "dialog__title" }, title),
    h("div", { id: `${id}-message`, class: "dialog__message" }, (typeof message === "string" ? [message] : message).map(paragraph)),
    h("div", { class: "dialog__actions" }, actions.map(({ label, value, className, autofocus = false }) =>
      h("button", { type: "button", class: `button ${className}`, autofocus, onClick: () => dialog.close(value) }, label)))));
  document.body.append(dialog);
  return new Promise((resolve) => {
    dialog.addEventListener("close", () => {
      dialog.remove();
      resolve(dialog.returnValue);
    }, { once: true });
    dialog.showModal();
  });
}

/**
 * Question avant une action qu'on ne peut pas annuler facilement. Le focus part sur l'annulation : le choix sans risque.
 * @param {{ title: string, message: string | DialogParagraph[], confirmLabel: string, cancelLabel: string, danger?: boolean }} options
 *   danger : bouton de confirmation en rouge (supprimer, annuler, par defaut) ; false pour une action positive (publier)
 * @returns {Promise<boolean>} true si l'utilisateur confirme ; false s'il annule ou ferme avec Echap
 */
export async function confirmDialog({ title, message, confirmLabel, cancelLabel, danger = true }) {
  const choice = await openDialog({ title, message, actions: [
    { label: cancelLabel, value: "cancel", className: "button--secondary", autofocus: true },
    { label: confirmLabel, value: "confirm", className: danger ? "button--secondary dialog__danger" : "button--primary" },
  ] });
  return choice === "confirm";
}

/**
 * Information a lire avant de continuer, avec un seul bouton.
 * @param {{ title: string, message: string | DialogParagraph[], okLabel?: string }} options
 * @returns {Promise<void>} quand la fenetre est fermee (bouton ou Echap)
 */
export async function infoDialog({ title, message, okLabel = "OK" }) {
  await openDialog({ title, message, actions: [{ label: okLabel, value: "ok", className: "button--primary", autofocus: true }] });
}
