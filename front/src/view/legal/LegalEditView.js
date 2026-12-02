import { routeUrl } from "../../core/routes.js";
import { ADMIN_LEGAL_PATH, LEGAL_TYPES } from "../../model/domain/legalPage.js";
import { h } from "../../shared/dom.js";
import { clearFieldErrors, showFieldErrors } from "../../shared/forms.js";
import { legalAccessMessage, legalFieldMessage, LEGAL_TAB_LABELS, legalSavedMessage, legalUpdatedLabel } from "./legalMessages.js";
import { renderMarkdown } from "./legalMarkdown.js";

/** @typedef {import("../../model/mappers/legal/legalMapper.js").LegalPage} LegalPage */
/** @typedef {import("../../model/domain/legalPage.js").LegalType} LegalType */

const SAVING = "Enregistrement…";

/** Back-office : un seul formulaire pour les CGU et les mentions legales. */
export class LegalEditView {
  /** @param {ParentNode} [root] */
  constructor(root = document) {
    this.tabs = /** @type {HTMLElement} */ (root.querySelector("#legal-edit-tabs"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#legal-edit-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#legal-edit-error"));
    this.retry = /** @type {HTMLElement} */ (root.querySelector("#legal-edit-retry"));
    this.form = /** @type {HTMLFormElement} */ (root.querySelector("#legal-edit-form"));
    this.titleInput = /** @type {HTMLInputElement} */ (root.querySelector("#legal-edit-title"));
    this.body = /** @type {HTMLTextAreaElement} */ (root.querySelector("#legal-edit-body"));
    this.updated = /** @type {HTMLElement} */ (root.querySelector("#legal-edit-updated"));
    this.submitButton = /** @type {HTMLButtonElement} */ (root.querySelector("#legal-edit-submit"));
    this.saved = /** @type {HTMLElement} */ (root.querySelector("#legal-edit-saved"));
    this.submitError = /** @type {HTMLElement} */ (root.querySelector("#legal-edit-submit-error"));
    this.preview = /** @type {HTMLElement} */ (root.querySelector("#legal-edit-preview"));
  }

  get isReady() {
    return Boolean(this.tabs && this.status && this.error && this.retry && this.form && this.titleInput && this.body
      && this.updated && this.submitButton && this.saved && this.submitError && this.preview);
  }

  /**
   * @param {{ onInput: () => void, onSubmit: () => void, onRetry: () => void }} handlers
   * @param {AbortSignal} [signal]
   */
  bind({ onInput, onSubmit, onRetry }, signal) {
    this.retry.addEventListener("click", onRetry, { signal });
    this.form.addEventListener("input", onInput, { signal });
    this.form.addEventListener("submit", (e) => {
      e.preventDefault();
      onSubmit();
    }, { signal });
  }

  /** @param {LegalType} current */
  showTabs(current) {
    this.tabs.replaceChildren(...LEGAL_TYPES.map((type) => {
      const href = new URL(routeUrl(ADMIN_LEGAL_PATH));
      href.searchParams.set("type", type);
      return h("a", {
        class: ["legal-admin__tab", type === current && "legal-admin__tab--active"],
        href: href.href,
        "aria-current": type === current ? "page" : null,
      }, LEGAL_TAB_LABELS[type]);
    }));
  }

  /** @returns {{ title: string, bodyMd: string }} */
  readValues() {
    return { title: this.titleInput.value, bodyMd: this.body.value };
  }

  showLoading() {
    this.form.hidden = true;
    this.status.textContent = "Chargement de la page…";
    this.error.textContent = "";
    this.retry.hidden = true;
  }

  endLoading() {
    this.status.textContent = "";
  }

  /** @param {string} message */
  showError(message) {
    this.status.textContent = "";
    this.error.textContent = message;
    this.retry.hidden = false;
  }

  /** @param {LegalPage} page */
  showPage(page) {
    this.titleInput.value = page.title;
    this.body.value = page.bodyMd;
    this.updated.textContent = legalUpdatedLabel(page.updatedAt);
    this.form.hidden = false;
    this.showPreview(page.bodyMd);
  }

  /** @param {string} markdown */
  showPreview(markdown) {
    this.preview.replaceChildren(...renderMarkdown(markdown));
  }

  /** @param {Record<string, string>} errors champ -> code @param {{ focus?: boolean }} [options] */
  showFieldErrors(errors, { focus = false } = {}) {
    if (Object.keys(errors).length === 0) {
      clearFieldErrors(this.form);
      return;
    }
    const messages = Object.fromEntries(Object.entries(errors).map(([field, code]) => [field, legalFieldMessage(field, code)]));
    showFieldErrors(this.form, messages, { focus });
  }

  showSubmitting() {
    this.form.setAttribute("aria-busy", "true");
    this.submitButton.disabled = true;
    this.saved.textContent = SAVING;
    this.submitError.textContent = "";
  }

  /** Une 422 placee sous les champs ne passe ni par showSaved ni par showSubmitError : le message d'attente part ici. */
  endSubmitting() {
    this.form.setAttribute("aria-busy", "false");
    this.submitButton.disabled = false;
    if (this.saved.textContent === SAVING) this.saved.textContent = "";
  }

  /** @param {string} message */
  showSubmitError(message) {
    this.saved.textContent = "";
    this.submitError.textContent = message;
  }

  /** @param {"login" | "forbidden"} reason */
  showAccessDenied(reason) {
    this.showSubmitError(legalAccessMessage(reason));
  }

  /** Le texte a change depuis le dernier enregistrement : « Modifications enregistrées » ne serait plus vrai. */
  showEdited() {
    if (this.saved.textContent !== SAVING) this.saved.textContent = "";
  }

  /** @param {LegalPage} page */
  showSaved(page) {
    this.updated.textContent = legalUpdatedLabel(page.updatedAt);
    this.saved.textContent = legalSavedMessage(page.updatedAt);
  }
}
