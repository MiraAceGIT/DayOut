import { routeUrl } from "../../core/routes.js";
import { rateLimitedText } from "../user/userMessages.js";
import { EMAIL_CHANGE_LOADING, emailChangeOutcome } from "./emailChangeMessages.js";

/** @typedef {import("./emailChangeMessages.js").EmailChangeOutcome} EmailChangeOutcome */

export class EmailChangeConfirmView {
  /** @param {ParentNode} [root] */
  constructor(root = document) {
    this.title = /** @type {HTMLElement} */ (root.querySelector("#email-change-title"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#email-change-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#email-change-error"));
    this.text = /** @type {HTMLElement} */ (root.querySelector("#email-change-text"));
    this.retry = /** @type {HTMLButtonElement} */ (root.querySelector("#email-change-retry"));
    this.profile = /** @type {HTMLAnchorElement} */ (root.querySelector("#email-change-profile"));
  }

  get isReady() {
    return Boolean(this.title && this.status && this.error && this.text && this.retry && this.profile);
  }

  /** @param {{ onRetry: () => void }} handlers @param {AbortSignal} [signal] */
  bind({ onRetry }, signal) {
    this.profile.href = routeUrl("/profile");
    this.retry.addEventListener("click", onRetry, { signal });
  }

  showLoading() {
    this.status.textContent = EMAIL_CHANGE_LOADING;
    this.error.textContent = "";
    this.retry.hidden = true;
  }

  endLoading() {
    if (this.status.textContent === EMAIL_CHANGE_LOADING) this.status.textContent = "";
  }

  /** @param {string} message */
  showError(message) {
    this.status.textContent = "";
    this.error.textContent = message;
    this.retry.hidden = false;
  }

  /** @param {number|null} retryAfterSeconds */
  showRateLimited(retryAfterSeconds) {
    this.showError(rateLimitedText(retryAfterSeconds));
  }

  /** @param {EmailChangeOutcome} outcome */
  showOutcome(outcome) {
    const { title, text } = emailChangeOutcome(outcome);
    this.title.textContent = title;
    this.text.textContent = text;
    this.error.textContent = "";
    this.retry.hidden = true;
    this.profile.hidden = false;
    document.title = `${title} — DayOut`;
    this.title.focus();
  }
}
