import { isApiError } from "../core/errors.js";
import { validateContact } from "../model/contact/contact.js";
import { sendContactMessage } from "../model/contact/contactService.js";
import { fetchProfile } from "../model/profile/profileService.js";
import { currentSession } from "../model/session/SessionStore.js";
import { PageLoader } from "./PageLoader.js";

/** @typedef {Pick<import("../view/contact/ContactView.js").ContactView,
 *   "isReady" | "bind" | "prefill" | "readValues" | "showFieldErrors" | "showLoading" | "endLoading" | "showSent" | "showError"
 * >} ContactViewPort */

export class ContactController {
  /**
   * @param {{ view: ContactViewPort, send?: typeof sendContactMessage, loadProfile?: typeof fetchProfile,
   *   session?: { user: unknown } }} options
   */
  constructor({ view, send = sendContactMessage, loadProfile = fetchProfile, session = currentSession }) {
    this.view = view;
    this.send = send;
    this.loadProfile = loadProfile;
    this.session = session;
    this.sender = new PageLoader(view);
    this.started = false;
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  async start({ signal } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.sender = new PageLoader(this.view, { signal });
    this.view.bind({ onSubmit: () => this.submit() }, signal);
    await this.prefill(signal);
  }

  /** Visiteur : rien a lire (et pas de 401). Echec : le formulaire reste utilisable, a remplir a la main. @param {AbortSignal} [signal] */
  async prefill(signal) {
    if (this.session.user === null) return;
    try {
      const profile = await this.loadProfile({ signal });
      if (!signal?.aborted) this.view.prefill({ name: `${profile.firstName} ${profile.lastName}`, email: profile.email });
    } catch (error) {
      if (!signal?.aborted) console.warn("Pré-remplissage du formulaire de contact impossible :", error);
    }
  }

  async submit() {
    if (this.sender.busy) return;
    const values = this.view.readValues();
    const errors = validateContact(values);
    this.view.showFieldErrors(errors);
    if (Object.keys(errors).length > 0) return;
    await this.sender.run((signal) => this.send(values, { signal }), {
      onSuccess: (receipt) => this.view.showSent(receipt.email),
      onError: (error) => {
        if (!isApiError(error) || !error.isValidation) return false;
        this.view.showFieldErrors(Object.fromEntries(Object.keys(error.details ?? {}).map((field) => [field, "rejected"])));
        return true;
      },
    });
  }
}
