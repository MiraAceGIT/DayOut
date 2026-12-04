import { frontUrl } from "../../core/config.js";
import { isApiError } from "../../core/errors.js";
import { LOGIN_PATH, routeUrl, safeNext } from "../../core/routes.js";
import { currentSession } from "../../model/session/SessionStore.js";
import { validateLogin } from "../../model/session/login.js";
import { requestVerificationLink, signIn } from "../../model/session/sessionService.js";
import { retryAfterSeconds } from "../../model/user/userService.js";
import { LoginView } from "../../view/user/LoginView.js";
import { isLoginRefusal } from "../../view/user/loginMessages.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/session/sessionMapper.js").Session} Session */

export class LoginController {
  /**
   * @param {{ view?: Pick<LoginView, "isReady" | "bind" | "readValues" | "showFieldErrors" | "showSubmitting" | "showResending"
   *   | "endSubmitting" | "showError" | "showRefusal" | "showRateLimited" | "showLinkSent" | "showAlreadyVerified" | "clearMessages">,
   *   login?: typeof signIn, resend?: typeof requestVerificationLink, next?: string|null,
   *   session?: { set: (session: Session) => void }, go?: (href: string) => void }} [options]
   */
  constructor({
    view = new LoginView(), login = signIn, resend = requestVerificationLink, next = null,
    session = currentSession, go = (href) => location.assign(href),
  } = {}) {
    this.view = view;
    this.login = login;
    this.resend = resend;
    this.next = next;
    this.session = session;
    this.go = go;
    this.started = false;
    this.sender = this.senderFor(undefined);
    this.resender = this.senderFor(undefined, { resending: true });
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  start({ signal } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.sender = this.senderFor(signal);
    this.resender = this.senderFor(signal, { resending: true });
    this.view.bind({ onSubmit: () => this.submit(), onResend: () => this.sendNewLink() }, signal);
  }

  /** Verifie les champs dans le navigateur ; false (erreurs affichees) s'ils sont vides ou mal formes. */
  checked() {
    const errors = validateLogin(this.view.readValues());
    if (Object.keys(errors).length === 0) return true;
    this.view.clearMessages();
    this.view.showFieldErrors(errors);
    return false;
  }

  async submit() {
    if (this.sender.busy || this.resender.busy || !this.checked()) return;
    const values = this.view.readValues();
    this.view.clearMessages();
    await this.sender.run((signal) => this.login(values, { signal }), {
      onSuccess: (session) => {
        this.session.set(session);
        this.go(this.destination());
      },
      onError: (error) => this.handleRefusal(error),
    });
  }

  /** Bouton propose apres EMAIL_NOT_VERIFIED : meme e-mail et mot de passe, un nouveau lien part. */
  async sendNewLink() {
    if (this.sender.busy || this.resender.busy || !this.checked()) return;
    const values = this.view.readValues();
    await this.resender.run((signal) => this.resend(values, { signal }), {
      onSuccess: (link) => this.view.showLinkSent(values.email.trim(), link.demoConfirmationUrl),
      onError: (error) => {
        if (isApiError(error) && error.code === "EMAIL_ALREADY_VERIFIED") {
          this.view.showAlreadyVerified();
          return true;
        }
        return this.handleRefusal(error);
      },
    });
  }

  /**
   * Page demandee avant la connexion (`?next=`), si c'est bien une page de l'app (jamais la connexion elle-meme) ;
   * l'accueil sinon. Chargement complet : la page repart avec la session du cookie.
   */
  destination() {
    const home = routeUrl("/");
    const next = safeNext(this.next, location.origin, home);
    return new URL(next).pathname === frontUrl(LOGIN_PATH).pathname ? home : next;
  }

  /** @param {unknown} error @returns {boolean} true si traitee ici */
  handleRefusal(error) {
    if (!isApiError(error)) return false;
    if (isLoginRefusal(error.code)) {
      this.view.showRefusal(error.code);
      return true;
    }
    if (error.status === 429) {
      this.view.showRateLimited(retryAfterSeconds(error));
      return true;
    }
    if (error.isValidation) {
      this.view.showFieldErrors(Object.fromEntries(Object.keys(error.details ?? {}).map((field) => [field, "invalid"])));
      return true;
    }
    return false;
  }

  /**
   * Envoi par PageLoader : un a la fois, message d'erreur, rien apres le depart de la page.
   * @param {AbortSignal|undefined} signal @param {{ resending?: boolean }} [options]
   */
  senderFor(signal, { resending = false } = {}) {
    const view = this.view;
    return new PageLoader({
      showLoading: () => (resending ? view.showResending() : view.showSubmitting()),
      endLoading: () => view.endSubmitting(),
      showError: (message) => view.showError(message),
    }, { signal });
  }
}
