import { routeUrl } from "../../core/routes.js";
import { formatDate } from "../../shared/format.js";
import { handledLabel, MESSAGE_HANDLED, MESSAGE_HANDLING, MESSAGE_LOADING, MESSAGE_NOT_FOUND, subjectLabel } from "./adminContactMessages.js";

/** @typedef {import("../../model/contact/contactMapper.js").ContactMessage} ContactMessage */

export class AdminContactMessageView {
  /** @param {ParentNode} root */
  constructor(root) {
    this.back = /** @type {HTMLAnchorElement} */ (root.querySelector("#admin-contact-back"));
    this.article = /** @type {HTMLElement} */ (root.querySelector("#admin-contact-message"));
    this.handled = /** @type {HTMLElement} */ (root.querySelector("#admin-contact-handled"));
    this.created = /** @type {HTMLElement} */ (root.querySelector("#admin-contact-created"));
    this.name = /** @type {HTMLElement} */ (root.querySelector("#admin-contact-name"));
    this.email = /** @type {HTMLElement} */ (root.querySelector("#admin-contact-email"));
    this.subject = /** @type {HTMLElement} */ (root.querySelector("#admin-contact-subject"));
    this.body = /** @type {HTMLElement} */ (root.querySelector("#admin-contact-body"));
    this.handle = /** @type {HTMLButtonElement} */ (root.querySelector("#admin-contact-handle"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#admin-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#admin-error"));
  }

  get isReady() {
    return Boolean(this.back && this.article && this.handled && this.created && this.name && this.email && this.subject
      && this.body && this.handle && this.status && this.error);
  }

  /** @param {{ onHandle: () => void }} handlers @param {AbortSignal} [signal] */
  bind({ onHandle }, signal) {
    this.back.href = routeUrl("/admin/contact-messages");
    this.handle.addEventListener("click", onHandle, { signal });
  }

  showLoading() {
    this.article.setAttribute("aria-busy", "true");
    this.status.textContent = MESSAGE_LOADING;
    this.error.textContent = "";
  }

  endLoading() {
    this.article.setAttribute("aria-busy", "false");
  }

  /** @param {ContactMessage} message */
  showMessage(message) {
    this.status.textContent = "";
    this.handled.textContent = message.handled && message.handledAt
      ? `${handledLabel(message)} le ${formatDate(message.handledAt)}`
      : handledLabel(message);
    this.handled.className = `pill ${message.handled ? "pill--success" : "pill--warning"}`;
    this.created.textContent = formatDate(message.createdAt);
    this.name.textContent = message.name;
    this.email.textContent = message.email;
    this.subject.textContent = subjectLabel(message.subject);
    this.body.textContent = message.message;
    this.handle.hidden = message.handled;
    this.article.hidden = false;
  }

  showHandling() {
    this.handle.disabled = true;
    this.error.textContent = "";
    this.status.textContent = MESSAGE_HANDLING;
  }

  /** @param {ContactMessage} message */
  showHandled(message) {
    this.handle.disabled = false;
    this.showMessage(message);
    this.status.textContent = MESSAGE_HANDLED;
  }

  showNotFound() {
    this.article.hidden = true;
    this.showError(MESSAGE_NOT_FOUND);
  }

  /** @param {string} message */
  showError(message) {
    this.handle.disabled = false;
    this.status.textContent = "";
    this.error.textContent = message;
  }
}
