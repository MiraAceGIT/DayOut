import { h } from "../../shared/dom.js";
import { clearFieldErrors, showFieldErrors } from "../../shared/forms.js";
import { confirmDialog } from "../components/dialog/dialog.js";

/** @typedef {import("../../model/faq/faqMapper.js").FaqEntry} FaqEntry */
/** @typedef {import("../../model/faq/faqAdminService.js").FaqInput} FaqInput */
/** @typedef {{ onEdit: (e: FaqEntry) => void, onToggle: (e: FaqEntry) => void, onDelete: (e: FaqEntry) => void }} EntryHandlers */

export class AdminFaqView {
  /** @param {ParentNode} root */
  constructor(root) {
    this.form = /** @type {HTMLFormElement} */ (root.querySelector("#admin-faq-form"));
    this.formTitle = /** @type {HTMLElement} */ (root.querySelector("#admin-faq-form-title"));
    this.cancel = /** @type {HTMLButtonElement} */ (root.querySelector("#admin-faq-cancel"));
    this.list = /** @type {HTMLElement} */ (root.querySelector("#admin-faq-list"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#admin-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#admin-error"));
  }

  get isReady() {
    return Boolean(this.form && this.formTitle && this.cancel && this.list && this.status && this.error);
  }

  /** @param {{ onSubmit: (input: FaqInput) => void, onCancel: () => void }} handlers @param {AbortSignal} [signal] */
  bind({ onSubmit, onCancel }, signal) {
    this.form.addEventListener("submit", (e) => {
      e.preventDefault();
      const field = (/** @type {string} */ name) => /** @type {HTMLInputElement} */ (this.form.elements.namedItem(name));
      onSubmit({
        question: field("question").value.trim(),
        answer: field("answer").value.trim(),
        sortOrder: Number(field("sortOrder").value),
        active: field("active").checked,
      });
    }, { signal });
    this.cancel.addEventListener("click", onCancel, { signal });
  }

  /** Formulaire vide (ajout) ou pre-rempli (modification). @param {FaqEntry | null} entry @param {number} nextOrder */
  editForm(entry, nextOrder) {
    clearFieldErrors(this.form);
    this.form.reset();
    const field = (/** @type {string} */ name) => /** @type {HTMLInputElement} */ (this.form.elements.namedItem(name));
    field("question").value = entry?.question ?? "";
    field("answer").value = entry?.answer ?? "";
    field("sortOrder").value = String(entry?.sortOrder ?? nextOrder);
    field("active").checked = entry?.active ?? true;
    this.formTitle.textContent = entry ? "Modifier la question" : "Ajouter une question";
    this.cancel.hidden = !entry;
    if (entry) field("question").focus();
  }

  /** @param {FaqEntry[]} entries @param {EntryHandlers} handlers */
  showEntries(entries, { onEdit, onToggle, onDelete }) {
    const button = (/** @type {string} */ label, /** @type {() => void} */ action) =>
      h("button", { class: "button button--secondary button--small", type: "button", onClick: action }, label);
    this.list.replaceChildren(...entries.map((entry) => h("li", { class: "admin-faq-list__item" },
      h("div", {},
        h("strong", {}, `${entry.sortOrder}. ${entry.question}`),
        entry.active ? null : h("span", { class: "admin-faq-list__hidden" }, " (masquée)"),
        h("p", {}, entry.answer)),
      h("div", { class: "admin-table__actions" },
        button("Modifier", () => onEdit(entry)),
        button(entry.active ? "Masquer" : "Afficher", () => onToggle(entry)),
        button("Supprimer", () => onDelete(entry))))));
    this.status.textContent = entries.length === 0 ? "Aucune question pour le moment." : "";
  }

  /** @param {Record<string, string>} errors */
  showFieldErrors(errors) {
    const rest = showFieldErrors(this.form, errors);
    this.error.textContent = Object.values(rest).join(" ");
  }

  /**
   * Confirmation pour la suppression d'une question FAQ.
   * @param {FaqEntry} entry
   * @returns {Promise<boolean>}
   */
  confirmDelete(entry) {
    return confirmDialog({
      title: "Supprimer la question",
      message: [
        ["Supprimer définitivement la question « ", { strong: entry.question }, " » ?"],
        "Cette action est irréversible.",
      ],
      confirmLabel: "Supprimer",
      cancelLabel: "Annuler",
      danger: true,
    });
  }

  showLoading() {
    this.list.setAttribute("aria-busy", "true");
    this.status.textContent = "Chargement des questions…";
    this.error.textContent = "";
  }

  endLoading() {
    this.list.setAttribute("aria-busy", "false");
  }

  /** @param {string} message */
  showError(message) {
    this.status.textContent = "";
    this.error.textContent = message;
  }
}
