import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { creatorDto, eventDto } from "../fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { ApiError } = await import("../../src/core/api.js");
const { toEvent } = await import("../../src/model/event/eventMapper.js");
const { EventRegistrationController } = await import("../../src/controller/event/EventRegistrationController.js");
delete globalThis.window;

const NOW = new Date("2030-01-10T10:00:00Z");
const STUDENT = { id: "0193a1b2-0000-7000-8000-000000000009" };

/** Evenement gratuit qui commence le 12/01/2030, 20 places dont 12 prises. */
const freeEvent = (overrides = {}) => toEvent(eventDto({
  id: "d5200000-0000-0000-0000-000000000001", isPaid: false, price: { amount: "0.00", currency: "EUR" },
  startAt: "2030-01-12T18:00:00+00:00", endAt: "2030-01-12T22:00:00+00:00", capacity: 20, registeredCount: 12, ...overrides,
}));
const registrationOf = (event) => ({ id: "e5200000-0000-0000-0000-000000000001", status: "registered", registeredAt: "2030-01-10T09:00:00+00:00", event });
const problem = (status, code) => new ApiError(code, { status, code });

/** Vue factice : garde le dernier etat affiche et les messages ; `answer` = reponse a la fenetre de desinscription. */
function viewStub(answer = true) {
  return {
    state: null, busy: false, places: null, success: null, error: null, handlers: null, confirmed: null, questions: 0, registerQuestions: 0,
    bindRegistration(handlers) { this.handlers = handlers; },
    showRegistration(state, { busy = false, schoolName = null } = {}) { this.state = state; this.busy = busy; this.schoolName = schoolName; },
    showPlaces(event) { this.places = event; },
    showRegistrationSuccess(kind) { this.success = kind; this.error = null; },
    showRegistrationError(code, fallback) { this.error = { code, fallback }; this.success = null; },
    clearRegistrationMessage() { this.success = null; this.error = null; },
    lateQuestions: 0,
    async confirmUnregister(late = false) { this.questions++; if (late) this.lateQuestions++; return answer; },
    async confirmRegister(_event, _conflicts) { this.registerQuestions++; return answer; },
    showRegistrationConfirmed(event) { this.confirmed = event; },
  };
}

/** @param {object} [options] */
function setup({ user = STUDENT, mine = null, myRegistrations = [], answer = true, ...overrides } = {}) {
  const view = viewStub(answer);
  const calls = { lookups: 0, registers: 0, unregisters: 0, reloads: 0, myRegs: 0 };
  const controller = new EventRegistrationController({
    view,
    sessionStore: /** @type {any} */ ({ user }),
    loadRegistration: async () => { calls.lookups++; return mine; },
    loadMyRegistrations: async () => { calls.myRegs++; return myRegistrations; },
    register: async (id) => { calls.registers++; return registrationOf(freeEvent({ id, registeredCount: 13 })); },
    unregister: async () => { calls.unregisters++; },
    loadEvent: async (id) => { calls.reloads++; return freeEvent({ id, registeredCount: 11 }); },
    now: () => NOW,
    ...overrides,
  });
  controller.bind();
  return { view, calls, controller };
}

describe("affichage du bloc d'inscription", () => {
  it("visiteur (meme sur un evenement complet), evenement payant, admin ou son propre evenement : aucun appel a l'API", async () => {
    const cases = [
      { options: { user: null }, event: freeEvent(), expected: "visitor" },
      { options: {}, event: freeEvent({ isPaid: true, price: { amount: "12.00", currency: "EUR" } }), expected: "paid" },
      { options: { user: { id: creatorDto().id } }, event: freeEvent(), expected: "own" },
      { options: { user: { id: "c0000000-0000-0000-0000-000000000001", role: "admin" } }, event: freeEvent(), expected: "admin" },
      { options: { user: null }, event: freeEvent({ registeredCount: 20 }), expected: "full" },
    ];
    for (const { options, event, expected } of cases) {
      const { view, calls, controller } = setup(options);
      await controller.show(event);
      assert.equal(view.state, expected);
      assert.equal(view.busy, false);
      assert.equal(calls.lookups, 0, expected);
    }
  });

  it("demande mon inscription a l'API pour choisir entre « Je m'inscris » et « Me désinscrire »", async () => {
    const open = setup({ mine: null });
    await open.controller.show(freeEvent());
    assert.equal(open.view.state, "open");
    assert.equal(open.calls.lookups, 1);

    const registered = setup({ mine: registrationOf(freeEvent()) });
    await registered.controller.show(freeEvent());
    assert.equal(registered.view.state, "registered");
    assert.equal(registered.view.busy, false);
  });

  it("reserve a une autre ecole : etat « restricted » avec le nom de l'ecole pour le bandeau", async () => {
    const { view, controller } = setup({ user: { ...STUDENT, school: { id: "a0000000-0000-0000-0000-000000000002" } } });
    await controller.show(freeEvent({ schoolRestricted: { id: "a0000000-0000-0000-0000-000000000001", shortName: "ISEP" } }));
    assert.equal(view.state, "restricted");
    assert.equal(view.schoolName, "ISEP");
  });

  it("si cette lecture echoue, la page reste utilisable : bouton « Je m'inscris », sans message d'erreur", async () => {
    const { view, controller } = setup({ loadRegistration: async () => { throw new ApiError("Offline", { type: "network" }); } });
    await controller.show(freeEvent());
    assert.equal(view.state, "open");
    assert.equal(view.busy, false);
    assert.equal(view.error, null);
  });
});

describe("inscription et desinscription", () => {
  it("s'inscrit apres confirmation : places de la reponse, fenetre de confirmation, bouton « Me désinscrire »", async () => {
    const { view, calls, controller } = setup();
    await controller.show(freeEvent());
    await view.handlers.onRegister();
    assert.equal(view.registerQuestions, 1, "demande confirmation avant l'inscription");
    assert.equal(calls.registers, 1);
    assert.equal(view.places.registeredCount, 13);
    assert.equal(view.confirmed?.registeredCount, 13, "la fenetre recoit l'evenement de la reponse");
    assert.equal(view.state, "registered");
    assert.equal(view.busy, false);
  });

  it("« Annuler » dans la popup d'inscription : aucun appel a l'API", async () => {
    const { view, calls, controller } = setup({ answer: false });
    await controller.show(freeEvent());
    await view.handlers.onRegister();
    assert.equal(view.registerQuestions, 1);
    assert.equal(calls.registers, 0);
    assert.equal(view.state, "open");
  });

  it("ignore un second clic pendant la requete", async () => {
    /** @type {(value?: unknown) => void} */
    let release = () => {};
    let confirmCalled = 0;
    const view = viewStub();
    // La confirmation retourne immediatement true, mais on bloque dans register()
    view.confirmRegister = async () => { confirmCalled++; return true; };
    const calls = { registers: 0 };
    const controller = new EventRegistrationController({
      view,
      sessionStore: /** @type {any} */ ({ user: STUDENT }),
      loadRegistration: async () => null,
      loadMyRegistrations: async () => [],
      register: async (id) => { calls.registers++; await new Promise((resolve) => { release = resolve; }); return registrationOf(freeEvent({ id })); },
      unregister: async () => {},
      loadEvent: async (id) => freeEvent({ id }),
      now: () => NOW,
    });
    controller.bind();
    await controller.show(freeEvent());
    const first = view.handlers.onRegister();
    // Attendre que la confirmation soit passee et que busy soit true
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(view.busy, true);
    await view.handlers.onRegister();
    release();
    await first;
    assert.equal(calls.registers, 1, "un seul appel a register malgre deux clics");
    assert.equal(view.state, "registered");
  });

  it("derniere place prise entre-temps : recharge l'evenement et affiche « Complet » avec le message", async () => {
    const { view, calls, controller } = setup({
      register: async () => { throw problem(409, "EVENT_FULL"); },
      loadEvent: async (id) => { calls.reloads++; return freeEvent({ id, registeredCount: 20 }); },
    });
    await controller.show(freeEvent({ registeredCount: 19 }));
    await view.handlers.onRegister();
    assert.equal(calls.reloads, 1);
    assert.equal(view.places.remainingPlaces, 0);
    assert.equal(view.state, "full");
    assert.equal(view.error.code, "EVENT_FULL");
  });

  it("deja inscrit (autre onglet) : passe sur « Me désinscrire » et l'explique", async () => {
    const { view, controller } = setup({ register: async () => { throw problem(409, "ALREADY_REGISTERED"); } });
    await controller.show(freeEvent());
    await view.handlers.onRegister();
    assert.equal(view.state, "registered");
    assert.equal(view.error.code, "ALREADY_REGISTERED");
  });

  it("un refus de l'API (ecole, score, e-mail) est transmis tel quel, l'etat ne change pas", async () => {
    for (const code of ["EVENT_SCHOOL_RESTRICTED", "RELIABILITY_TOO_LOW", "EMAIL_NOT_VERIFIED"]) {
      const { view, controller } = setup({ register: async () => { throw problem(403, code); } });
      await controller.show(freeEvent());
      await view.handlers.onRegister();
      assert.equal(view.error.code, code);
      assert.equal(view.state, "open");
    }
  });

  it("une panne reseau donne le message generique", async () => {
    const { view, controller } = setup({ register: async () => { throw new ApiError("Offline", { type: "network" }); } });
    await controller.show(freeEvent());
    await view.handlers.onRegister();
    assert.equal(view.error.code, null);
    assert.match(view.error.fallback, /Impossible de joindre le serveur/);
  });

  it("« Rester inscrit » dans la fenetre : aucun appel a l'API, toujours inscrit", async () => {
    const { view, calls, controller } = setup({ mine: registrationOf(freeEvent()), answer: false });
    await controller.show(freeEvent());
    await view.handlers.onUnregister();
    assert.equal(view.questions, 1);
    assert.equal(calls.unregisters, 0);
    assert.equal(view.state, "registered");
    assert.equal(view.success, null);
  });

  it("se desinscrit apres confirmation : message, place liberee relue, bouton « Je m'inscris »", async () => {
    const { view, calls, controller } = setup({ mine: registrationOf(freeEvent()) });
    await controller.show(freeEvent());
    await view.handlers.onUnregister();
    assert.equal(view.questions, 1);
    assert.equal(calls.unregisters, 1);
    assert.equal(calls.reloads, 1);
    assert.equal(view.places.registeredCount, 11);
    assert.equal(view.success, "unregistered");
    assert.equal(view.state, "open");
    assert.equal(view.lateQuestions, 0, "more than 24 h before the start: no warning");
  });

  it("moins de 24 h avant le debut : la fenetre previent que cela compte pour la fiabilite", async () => {
    const tomorrow = freeEvent({ startAt: "2030-01-11T08:00:00+00:00", endAt: "2030-01-11T12:00:00+00:00" });
    const { view, calls, controller } = setup({ mine: registrationOf(tomorrow) });
    await controller.show(tomorrow);
    await view.handlers.onUnregister();
    assert.equal(view.lateQuestions, 1);
    assert.equal(calls.unregisters, 1);
  });

  it("apres le debut de l'evenement : « Inscriptions closes » ou inscription verrouillee", async () => {
    const started = () => new Date("2030-01-12T19:00:00Z");
    const closed = setup({ now: started });
    await closed.controller.show(freeEvent());
    assert.equal(closed.view.state, "closed");

    const locked = setup({ now: started, mine: registrationOf(freeEvent()) });
    await locked.controller.show(freeEvent());
    assert.equal(locked.view.state, "registeredLocked");
  });

  it("detecte les conflits horaires avec les inscriptions existantes", async () => {
    // Evenement existant : 12/01 18h-22h
    const conflictingEvent = freeEvent({ id: "conflict-id", title: "Conflit", startAt: "2030-01-12T17:00:00+00:00", endAt: "2030-01-12T19:00:00+00:00" });
    const myRegs = [registrationOf(conflictingEvent)];
    let detectedConflicts = [];
    const view = viewStub();
    view.confirmRegister = async (_event, conflicts) => { detectedConflicts = conflicts; return true; };
    const controller = new EventRegistrationController({
      view,
      sessionStore: /** @type {any} */ ({ user: STUDENT }),
      loadRegistration: async () => null,
      loadMyRegistrations: async () => myRegs,
      register: async (id) => registrationOf(freeEvent({ id, registeredCount: 13 })),
      unregister: async () => {},
      loadEvent: async (id) => freeEvent({ id }),
      now: () => NOW,
    });
    controller.bind();
    await controller.show(freeEvent());
    await view.handlers.onRegister();
    assert.equal(detectedConflicts.length, 1);
    assert.equal(detectedConflicts[0].event.title, "Conflit");
  });
});
