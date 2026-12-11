import { isApiError, messageFor } from "../../core/errors.js";
import { isCheckInOpen } from "../../model/checkIn/checkInWindow.js";
import { fetchEvent } from "../../model/event/eventService.js";
import { registrationState } from "../../model/eventRegistration/eventRegistration.js";
import { fetchMyRegistration, registerToEvent, unregisterFromEvent } from "../../model/eventRegistration/eventRegistrationService.js";
import { currentSession } from "../../model/session/SessionStore.js";
import { LatestTask } from "../../shared/LatestTask.js";

/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {import("../../model/eventRegistration/eventRegistration.js").RegistrationState} RegistrationState */
/** @typedef {Pick<import("../../view/event/EventRegistrationView.js").EventRegistrationView, "bindRegistration" | "showRegistration" | "showPlaces"
 *   | "showRegistrationSuccess" | "showRegistrationError" | "clearRegistrationMessage" | "confirmUnregister"
 *   | "showRegistrationConfirmed">} RegistrationView */

export class EventRegistrationController {
  /** @param {{ view: RegistrationView, sessionStore?: typeof currentSession, loadRegistration?: typeof fetchMyRegistration,
   *   register?: typeof registerToEvent, unregister?: typeof unregisterFromEvent, loadEvent?: typeof fetchEvent,
   *   now?: () => Date }} options */
  constructor({ view, sessionStore = currentSession, loadRegistration = fetchMyRegistration, register = registerToEvent,
    unregister = unregisterFromEvent, loadEvent = fetchEvent, now = () => new Date() }) {
    this.view = view;
    this.sessionStore = sessionStore;
    this.loadRegistration = loadRegistration;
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
    if (state === null || !this.event) return;
    const event = this.event;
    this.view.showRegistration(state, {
      busy: this.busy,
      schoolName: event.schoolRestricted?.shortName ?? null,
      checkInEventId: state === "own" && isCheckInOpen(event, this.now()) ? event.id : null,
    });
  }

  /** @param {Event} event */
  async show(event) {
    this.event = event;
    this.registered = false;
    this.view.showPlaces(event);
    this.view.clearRegistrationMessage();
    const state = this.state;
    if (!this.sessionStore.user || state === "paid" || state === "own") {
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
    if (!(await this.view.confirmUnregister())) return;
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
