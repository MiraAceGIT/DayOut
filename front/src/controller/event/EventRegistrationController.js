import { isApiError, messageFor } from "../../core/errors.js";
import { fetchEvent } from "../../model/event/eventService.js";
import { findConflicts, isLateUnregistration, registrationState } from "../../model/eventRegistration/eventRegistration.js";
import { fetchMyRegistration, fetchMyUpcomingRegistrations, registerToEvent, unregisterFromEvent } from "../../model/eventRegistration/eventRegistrationService.js";
import { currentSession } from "../../model/session/SessionStore.js";
import { LatestTask } from "../../shared/LatestTask.js";

/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {import("../../model/eventRegistration/eventRegistration.js").RegistrationState} RegistrationState */
/** @typedef {import("../../model/eventRegistration/eventRegistration.js").EventRegistration} EventRegistration */
/** @typedef {Pick<import("../../view/event/EventRegistrationView.js").EventRegistrationView, "bindRegistration" | "showRegistration" | "showPlaces"
 *   | "showRegistrationSuccess" | "showRegistrationError" | "clearRegistrationMessage" | "confirmUnregister" | "confirmRegister"
 *   | "showRegistrationConfirmed">} RegistrationView */

export class EventRegistrationController {
  /** @param {{ view: RegistrationView, sessionStore?: typeof currentSession, loadRegistration?: typeof fetchMyRegistration,
   *   loadMyRegistrations?: typeof fetchMyUpcomingRegistrations, register?: typeof registerToEvent, unregister?: typeof unregisterFromEvent,
   *   loadEvent?: typeof fetchEvent, now?: () => Date }} options */
  constructor({ view, sessionStore = currentSession, loadRegistration = fetchMyRegistration,
    loadMyRegistrations = fetchMyUpcomingRegistrations, register = registerToEvent,
    unregister = unregisterFromEvent, loadEvent = fetchEvent, now = () => new Date() }) {
    this.view = view;
    this.sessionStore = sessionStore;
    this.loadRegistration = loadRegistration;
    this.loadMyRegistrations = loadMyRegistrations;
    this.registerToEvent = register;
    this.unregisterFromEvent = unregister;
    this.loadEvent = loadEvent;
    this.now = now;
    this.event = null;
    this.registered = false;
    this.busy = false;
    this.signal = undefined;
    this.checking = new LatestTask();
  }

  /** @param {AbortSignal} [signal] */
  bind(signal) {
    this.signal = signal;
    this.view.bindRegistration({ onRegister: () => this.register(), onUnregister: () => this.unregister() }, signal);
    signal?.addEventListener("abort", () => this.checking.cancel(), { once: true });
  }

  get state() {
    return this.event ? registrationState(this.event, this.sessionStore.user, this.registered, this.now()) : null;
  }

  render() {
    const state = this.state;
    if (state !== null) this.view.showRegistration(state, { busy: this.busy, schoolName: this.event?.schoolRestricted?.shortName ?? null });
  }

  /** @param {Event} event */
  async show(event) {
    this.event = event;
    this.registered = false;
    this.view.showPlaces(event);
    this.view.clearRegistrationMessage();
    const state = this.state;
    if (!this.sessionStore.user || state === "paid" || state === "admin" || state === "own") {
      this.render();
      return;
    }
    const task = this.checking.start();
    const signal = this.signal ? AbortSignal.any([this.signal, task.signal]) : task.signal;
    this.busy = true;
    this.render();
    try {
      this.registered = (await this.loadRegistration(event.id, { signal })) !== null;
    } catch (error) {
      if (!isApiError(error)) console.error(error);
    }
    if (!task.isCurrent() || signal.aborted) return;
    this.busy = false;
    this.render();
  }

  async register() {
    const event = this.event;
    if (!event || this.busy) return;

    // Recuperer les inscriptions en cours pour detecter les conflits
    /** @type {EventRegistration[]} */
    let myRegistrations = [];
    try {
      myRegistrations = await this.loadMyRegistrations({ signal: this.signal });
    } catch (error) {
      // En cas d'erreur reseau, on continue sans verification des conflits
      if (!isApiError(error)) console.error(error);
    }

    // Trouver les conflits horaires
    const conflicts = findConflicts(event, myRegistrations);

    // Demander confirmation (avec ou sans conflits affiches)
    if (!(await this.view.confirmRegister(event, conflicts))) return;

    await this.run(async () => {
      const registration = await this.registerToEvent(event.id);
      this.event = registration.event;
      this.registered = true;
      this.view.showPlaces(registration.event);
      this.view.showRegistrationConfirmed(registration.event);
    });
  }

  async unregister() {
    const event = this.event;
    if (!event || this.busy) return;
    // « Rester inscrit » ou Echap : rien ne part vers l'API.
    if (!(await this.view.confirmUnregister(isLateUnregistration(event, this.now())))) return;
    await this.run(async () => {
      await this.unregisterFromEvent(event.id);
      this.registered = false;
      this.view.showRegistrationSuccess("unregistered");
      await this.refreshEvent(); // 204 sans corps : on relit l'evenement pour afficher la place liberee
    });
  }

  /** @param {() => Promise<void>} action */
  async run(action) {
    this.busy = true;
    this.view.clearRegistrationMessage();
    this.render();
    try {
      await action();
    } catch (error) {
      if (!this.signal?.aborted) await this.handleError(error);
    } finally {
      this.busy = false;
      if (!this.signal?.aborted) this.render();
    }
  }

  /** @param {unknown} error */
  async handleError(error) {
    if (!isApiError(error)) console.error(error);
    const code = isApiError(error) ? error.code : null;
    if (code === "ALREADY_REGISTERED") this.registered = true;
    if (code === "REGISTRATION_NOT_FOUND") this.registered = false;
    if (code === "EVENT_FULL") await this.refreshEvent(); // la derniere place vient d'etre prise : afficher « Complet »
    this.view.showRegistrationError(code, messageFor(error));
  }

  async refreshEvent() {
    if (!this.event) return;
    try {
      const event = await this.loadEvent(this.event.id, { signal: this.signal });
      this.event = event;
      this.view.showPlaces(event);
    } catch (error) {
      if (!isApiError(error)) console.error(error);
    }
  }
}
