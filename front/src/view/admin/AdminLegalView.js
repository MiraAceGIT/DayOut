import { routeUrl } from "../../core/routes.js";
import { h } from "../../shared/dom.js";
import { clearFieldErrors, showFieldErrors } from "../../shared/forms.js";
import { renderMarkdownBlocks } from "../legal/legalMarkdown.js";
import { formatLastUpdated } from "../legal/legalMessages.js";

/** @typedef {import("../../model/legal/legalMapper.js").LegalPage} LegalPage */
/** @typedef {{ title: string, content: string }} LegalValues */
/** @typedef {{ label: string, href: string, current: boolean }} LegalTab */

/** Back-office des pages legales : un onglet par page, le formulaire, et l'apercu rendu comme la page publique. */
export class AdminLegalView {
  /** @param {ParentNode} root */
  constructor(root) {
    this.tabs = /** @type {HTMLElement} */ (root.querySelector("#admin-legal-tabs"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#admin-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#admin-error"));
    this.retry = /** @type {HTMLButtonElement} */ (root.querySelector("#admin-legal-retry"));
    this.form = /** @type {HTMLFormElement} */ (root.querySelector("#admin-legal-form"));
    this.updated = /** @type {HTMLElement} */ (root.querySelector("#admin-legal-updated"));
    this.submitButton = /** @type {HTMLButtonElement} */ (root.querySelector("#admin-legal-submit"));
    this.publicLink = /** @type {HTMLAnchorElement} */ (root.querySelector("#admin-legal-public"));
    this.preview = /** @type {HTMLElement} */ (root.querySelector("#admin-legal-preview-section"));
    this.previewHeading = /** @type {HTMLElement} */ (root.querySelector("#admin-legal-preview-heading"));
    this.previewBody = /** @type {HTMLElement} */ (root.querySelector("#admin-legal-preview"));
  }

  get isReady() {
    return Boolean(this.tabs && this.status && this.error && this.retry && this.form && this.updated && this.submitButton
      && this.publicLink && this.preview && this.previewHeading && this.previewBody);
  }

  /** @param {string} name */
  field(name) {
    return /** @type {HTMLInputElement | HTMLTextAreaElement} */ (this.form.elements.namedItem(name));
  }

  /** @param {{ onInput: () => void, onSubmit: () => void, onRetry: () => void }} handlers @param {AbortSignal} [signal] */
  bind({ onInput, onSubmit, onRetry }, signal) {
    this.form.addEventListener("input", onInput, { signal });
    this.form.addEventListener("submit", (e) => {
      e.preventDefault();
      onSubmit();
    }, { signal });
    this.retry.addEventListener("click", onRetry, { signal });
  }

  /** @param {LegalTab[]} tabs */
  showTabs(tabs) {
    this.tabs.replaceChildren(...tabs.map(({ label, href, current }) =>
      h("a", { class: "tabs__tab", href, "aria-current": current ? "page" : null }, label)));
  }

  /** @returns {LegalValues} */
  readValues() {
    return { title: this.field("title").value.trim(), content: this.field("content").value };
  }

  /** @param {LegalPage} page @param {string} publicPath */
  showPage(page, publicPath) {
    clearFieldErrors(this.form);
    this.field("title").value = page.title;
    this.field("content").value = page.content;
    this.updated.textContent = formatLastUpdated(page.updatedAt);
    this.publicLink.href = routeUrl(publicPath);
    this.showPreview(page);
    this.status.textContent = "";
    this.error.textContent = "";
    this.retry.hidden = true;
    this.form.hidden = false;
    this.preview.hidden = false;
  }

  /** Meme rendu que la page publique (legalMarkdown.js). @param {LegalValues} values */
  showPreview({ title, content }) {
    this.previewHeading.textContent = title;
    this.previewBody.replaceChildren(...renderMarkdownBlocks(content));
  }

  /** @param {Record<string, string>} errors @param {{ focus?: boolean }} [options] */
  showFieldErrors(errors, { focus = false } = {}) {
    const rest = showFieldErrors(this.form, errors, { focus });
    this.error.textContent = Object.values(rest).join(" ");
  }

  /** Une nouvelle saisie efface la confirmation du dernier enregistrement. */
  showEdited() {
    this.status.textContent = "";
  }

  showSubmitting() {
    this.submitButton.disabled = true;
    this.form.setAttribute("aria-busy", "true");
    this.status.textContent = "Enregistrement…";
    this.error.textContent = "";
  }

  endSubmitting() {
    this.submitButton.disabled = false;
    this.form.setAttribute("aria-busy", "false");
  }

  /**
   * `stale` : le texte a encore change pendant l'envoi, la version affichee n'est donc pas celle enregistree.
   * @param {LegalPage} page @param {{ stale: boolean }} options
   */
  showSaved(page, { stale }) {
    this.updated.textContent = formatLastUpdated(page.updatedAt);
    this.status.textContent = stale
      ? "Une version précédente a été enregistrée : vos dernières modifications ne le sont pas encore."
      : "Modifications enregistrées : elles sont visibles sur la page publique.";
  }

  /** @param {string} message */
  showSubmitError(message) {
    this.status.textContent = "";
    this.error.textContent = message;
  }

  showLoading() {
    this.form.hidden = true;
    this.preview.hidden = true;
    this.retry.hidden = true;
    this.retry.disabled = true;
    this.error.textContent = "";
    this.status.textContent = "Chargement de la page…";
  }

  endLoading() {
    this.retry.disabled = false;
  }

  /** @param {string} message */
  showError(message) {
    this.status.textContent = "";
    this.error.textContent = message;
    this.retry.hidden = false;
  }
}
