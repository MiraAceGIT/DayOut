import { routeUrl } from "../../core/routes.js";
import { h } from "../../shared/dom.js";
import { clearFieldErrors, showFieldErrors } from "../../shared/forms.js";
import { passwordToggle } from "../components/passwordToggle/passwordToggle.js";
import { DEMO_LINK_INTRO, DEMO_LINK_LABEL, rateLimitedText } from "./userMessages.js";
import { ALREADY_VERIFIED, linkSentText, LOGIN_SUBMITTING, loginFieldMessages, refusalText, RESEND_SUBMITTING } from "./loginMessages.js";

/** @typedef {import("../../model/session/login.js").LoginValues} LoginValues */
/** @typedef {import("./loginMessages.js").LoginRefusal} LoginRefusal */

export class LoginView {
  /** @param {ParentNode} [root] */
  constructor(root = document) {
    this.form = /** @type {HTMLFormElement} */ (root.querySelector("#login-form"));
    this.email = /** @type {HTMLInputElement} */ (root.querySelector("#login-email"));
    this.password = /** @type {HTMLInputElement} */ (root.querySelector("#login-password"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#login-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#login-error"));
    this.errorText = /** @type {HTMLElement} */ (root.querySelector("#login-error-text"));
    this.resend = /** @type {HTMLButtonElement} */ (root.querySelector("#login-resend"));
    this.notice = /** @type {HTMLElement} */ (root.querySelector("#login-notice"));
    this.submit = /** @type {HTMLButtonElement} */ (root.querySelector("#login-submit"));
    this.register = /** @type {HTMLAnchorElement} */ (root.querySelector("#login-register"));
  }

  get isReady() {
    return Boolean(this.form && this.email && this.password && this.status && this.error && this.errorText
      && this.resend && this.notice && this.submit && this.register);
  }

  /** @param {{ onSubmit: () => void, onResend: () => void }} handlers @param {AbortSignal} [signal] */
  bind({ onSubmit, onResend }, signal) {
    this.register.href = routeUrl("/register");
    this.password.after(passwordToggle(this.password));
    // Une erreur de champ disparait des qu'on corrige la saisie ; elle revient a l'envoi si besoin.
    this.form.addEventListener("input", () => clearFieldErrors(this.form), { signal });
    this.form.addEventListener("submit", (e) => {
      e.preventDefault();
      onSubmit();
    }, { signal });
    this.resend.addEventListener("click", onResend, { signal });
  }

  /** @returns {LoginValues} */
  readValues() {
    return { email: this.email.value, password: this.password.value };
  }

  /** @param {Record<string, string>} errors champ -> code */
  showFieldErrors(errors) {
    showFieldErrors(this.form, loginFieldMessages(errors), { focus: true });
  }

  showSubmitting() {
    this.form.setAttribute("aria-busy", "true");
    this.submit.disabled = true;
    this.resend.disabled = true;
    this.status.textContent = LOGIN_SUBMITTING;
  }

  showResending() {
    this.showSubmitting();
    this.status.textContent = RESEND_SUBMITTING;
  }

  endSubmitting() {
    this.form.setAttribute("aria-busy", "false");
    this.submit.disabled = false;
    this.resend.disabled = false;
    this.status.textContent = "";
  }

  /** Panne ou erreur inattendue : la saisie reste en place. @param {string} message */
  showError(message) {
    this.showMessage(message, { resend: false });
  }

  /** @param {LoginRefusal} code */
  showRefusal(code) {
    this.showMessage(refusalText(code), { resend: code === "EMAIL_NOT_VERIFIED" });
    // Identifiants faux : le mot de passe est a ressaisir, l'adresse reste.
    if (code === "INVALID_CREDENTIALS") {
      this.password.value = "";
      this.password.focus();
    }
  }

  /** @param {number|null} retryAfterSeconds */
  showRateLimited(retryAfterSeconds) {
    this.showMessage(rateLimitedText(retryAfterSeconds), { resend: false });
  }

  /** @param {string} email @param {string|null} demoUrl */
  showLinkSent(email, demoUrl) {
    this.clearMessages();
    this.notice.hidden = false;
    this.notice.replaceChildren(linkSentText(email),
      ...(demoUrl === null ? [] : [" ", DEMO_LINK_INTRO, h("a", { href: demoUrl }, DEMO_LINK_LABEL)]));
  }

  showAlreadyVerified() {
    this.clearMessages();
    this.notice.hidden = false;
    this.notice.textContent = ALREADY_VERIFIED;
  }

  clearMessages() {
    showFieldErrors(this.form, {}, { focus: false });
    this.error.hidden = true;
    this.errorText.textContent = "";
    this.resend.hidden = true;
    this.notice.hidden = true;
    this.notice.textContent = "";
  }

  /** @param {string} message @param {{ resend: boolean }} options */
  showMessage(message, { resend }) {
    this.clearMessages();
    this.errorText.textContent = message;
    this.error.hidden = false;
    this.resend.hidden = !resend;
  }
}
