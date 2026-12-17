import { clearFieldErrors, showFieldErrors } from "../../shared/forms.js";
import { CONTACT_SENDING, contactFieldMessages, contactSentText } from "./contactMessages.js";

/** @typedef {import("../../model/contact/contact.js").ContactValues} ContactValues */

export class ContactView {
  /** @param {ParentNode} [root] */
  constructor(root = document) {
    this.form = /** @type {HTMLFormElement} */ (root.querySelector("#contact-form"));
    this.name = /** @type {HTMLInputElement} */ (root.querySelector("#contact-name"));
    this.email = /** @type {HTMLInputElement} */ (root.querySelector("#contact-email"));
    this.subject = /** @type {HTMLSelectElement} */ (root.querySelector("#contact-subject"));
    this.message = /** @type {HTMLTextAreaElement} */ (root.querySelector("#contact-message"));
    this.website = /** @type {HTMLInputElement} */ (root.querySelector("#contact-website"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#contact-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#contact-error"));
    this.submit = /** @type {HTMLButtonElement} */ (root.querySelector("#contact-submit"));
  }

  get isReady() {
    return Boolean(this.form && this.name && this.email && this.subject && this.message && this.website
      && this.status && this.error && this.submit);
  }

  /** @param {{ onSubmit: () => void }} handlers @param {AbortSignal} [signal] */
  bind({ onSubmit }, signal) {
    this.form.addEventListener("input", () => clearFieldErrors(this.form), { signal });
    this.form.addEventListener("submit", (e) => {
      e.preventDefault();
      onSubmit();
    }, { signal });
  }

  /** Compte connecte : nom et e-mail pre-remplis, modifiables. @param {{ name: string, email: string }} sender */
  prefill({ name, email }) {
    if (this.name.value === "") this.name.value = name;
    if (this.email.value === "") this.email.value = email;
  }

  /** @returns {ContactValues} */
  readValues() {
    return {
      name: this.name.value, email: this.email.value, subject: this.subject.value, message: this.message.value, website: this.website.value,
    };
  }

  /** @param {Record<string, string>} errors champ -> code */
  showFieldErrors(errors) {
    showFieldErrors(this.form, contactFieldMessages(errors), { focus: true });
  }

  showLoading() {
    this.form.setAttribute("aria-busy", "true");
    this.submit.disabled = true;
    this.error.textContent = "";
    this.status.textContent = CONTACT_SENDING;
  }

  endLoading() {
    this.form.setAttribute("aria-busy", "false");
    this.submit.disabled = false;
  }

  /** Le message est parti : sujet et texte vides, nom et e-mail gardes. @param {string} email */
  showSent(email) {
    this.subject.value = "";
    this.message.value = "";
    this.error.textContent = "";
    this.status.textContent = contactSentText(email);
  }

  /** @param {string} message */
  showError(message) {
    this.status.textContent = "";
    this.error.textContent = message;
  }
}
