import { loginUrl } from "../../core/routes.js";
import { confirmDialog, infoDialog } from "../components/dialog/dialog.js";
import { presentEventDetail } from "./eventDetailPresenter.js";
import { LATE_UNREGISTER_CONFIRMATION, presentRegistration, REGISTRATION_SUCCESS_MESSAGES, registrationConfirmation,
  registrationConfirmationPrompt, registrationErrorMessage, UNREGISTER_CONFIRMATION } from "./registrationPresenter.js";

/** @typedef {import("./registrationPresenter.js").RegistrationState} RegistrationState */
/** @typedef {import("./registrationPresenter.js").RegistrationSuccess} RegistrationSuccess */

/** Bloc « Inscription » de la page d'un evenement : places, bouton, bandeau d'etat, messages et fenetres de confirmation. */
export class EventRegistrationView {
  /** @param {HTMLElement} root */
  constructor(root) {
    this.root = root;
    this.registrationEl = /** @type {HTMLElement} */ (root.querySelector("#event-registration"));
    this.registerEl = /** @type {HTMLButtonElement} */ (root.querySelector("#event-register"));
    this.unregisterEl = /** @type {HTMLButtonElement} */ (root.querySelector("#event-unregister"));
    this.registerLoginEl = /** @type {HTMLAnchorElement} */ (root.querySelector("#event-register-login"));
    this.registrationStatusEl = /** @type {HTMLElement} */ (root.querySelector("#event-registration-status"));
    this.registrationHelpEl = /** @type {HTMLElement} */ (root.querySelector("#registration-help"));
    this.registrationSuccessEl = /** @type {HTMLElement} */ (root.querySelector("#event-registration-success"));
    this.registrationErrorEl = /** @type {HTMLElement} */ (root.querySelector("#event-registration-error"));
  }

  /** @param {string} selector @returns {HTMLElement} */
  el(selector) {
    return /** @type {HTMLElement} */ (this.root.querySelector(selector));
  }

  /** Places restantes, jauge et nombre d'inscrits : a l'affichage, puis apres une inscription ou une desinscription. */
  /** @param {import("./eventDetailPresenter.js").Event} event */
  showPlaces(event) {
    const view = presentEventDetail(event);
    const places = this.el("#event-places");
    places.textContent = view.places;
    places.setAttribute("data-availability", view.availability);
    this.el("#event-registration-count").textContent = view.registrations;
    const progress = /** @type {HTMLProgressElement} */ (this.el("#event-capacity"));
    progress.hidden = view.capacity === null;
    if (view.capacity !== null) {
      progress.max = view.capacity.max;
      progress.value = view.capacity.value;
      progress.textContent = view.capacity.label;
    }
  }

  /** @param {{ onRegister: () => void, onUnregister: () => void }} handlers @param {AbortSignal} [signal] */
  bindRegistration({ onRegister, onUnregister }, signal) {
    this.registerEl.addEventListener("click", onRegister, { signal });
    this.unregisterEl.addEventListener("click", onUnregister, { signal });
  }

  /**
   * Pendant une requete (`busy`), les boutons restent focusables mais signales indisponibles (aria-disabled) :
   * un vrai `disabled` ferait perdre le focus clavier. Le controleur ignore les clics pendant ce temps.
   * @param {RegistrationState} state @param {{ busy?: boolean, schoolName?: string | null }} [options] schoolName : ecole de l'evenement
   */
  showRegistration(state, { busy = false, schoolName = null } = {}) {
    const { register, unregister, login, banner, help } = presentRegistration(state, { schoolName });
    const buttons = [this.unregisterEl, this.registerEl];
    const focused = buttons.find((button) => button === document.activeElement) ?? null;

    this.registerEl.hidden = !register;
    this.unregisterEl.hidden = !unregister;
    this.registerLoginEl.hidden = !login;
    if (login) this.registerLoginEl.href = loginUrl();
    this.registrationStatusEl.hidden = banner === null;
    if (banner !== null) {
      this.registrationStatusEl.textContent = banner.text;
      this.registrationStatusEl.setAttribute("data-tone", banner.tone);
    }
    this.registrationHelpEl.textContent = help;

    this.registrationEl.setAttribute("aria-busy", String(busy));
    for (const button of buttons) {
      if (busy) button.setAttribute("aria-disabled", "true");
      else button.removeAttribute("aria-disabled");
    }
    // Le bouton clique a disparu (inscrit -> « Me désinscrire », ou « Complet ») : le focus passe sur ce qui le remplace.
    if (focused?.hidden) (buttons.find((button) => !button.hidden) ?? (banner ? this.registrationStatusEl : null))?.focus();
  }

  /** @param {RegistrationSuccess} kind */
  showRegistrationSuccess(kind) {
    this.registrationErrorEl.textContent = "";
    this.registrationSuccessEl.textContent = REGISTRATION_SUCCESS_MESSAGES[kind];
  }

  /** @param {string|null} code @param {string} fallback */
  showRegistrationError(code, fallback) {
    this.registrationSuccessEl.textContent = "";
    this.registrationErrorEl.textContent = registrationErrorMessage(code, fallback);
  }

  /**
   * @param {boolean} [late] moins de 24 h avant le debut : la fenetre previent que cela compte pour la fiabilite
   * @returns {Promise<boolean>} true si l'utilisateur confirme sa desinscription
   */
  confirmUnregister(late = false) {
    return confirmDialog(late ? LATE_UNREGISTER_CONFIRMATION : UNREGISTER_CONFIRMATION);
  }

  /**
   * Demande confirmation avant inscription, en affichant les conflits horaires eventuels.
   * @param {import("./eventDetailPresenter.js").Event} event l'evenement auquel on veut s'inscrire
   * @param {Array<{ event: Pick<import("../../model/event/event.js").Event, "id" | "title" | "startAt" | "endAt"> }>} conflicts
   * @returns {Promise<boolean>} true si l'utilisateur confirme son inscription
   */
  confirmRegister(event, conflicts) {
    return confirmDialog(registrationConfirmationPrompt(event, conflicts));
  }

  /** @param {import("./eventDetailPresenter.js").Event} event l'evenement renvoye par l'API */
  showRegistrationConfirmed(event) {
    this.clearRegistrationMessage();
    void infoDialog(registrationConfirmation(event));
  }

  clearRegistrationMessage() {
    this.registrationSuccessEl.textContent = "";
    this.registrationErrorEl.textContent = "";
  }
}
