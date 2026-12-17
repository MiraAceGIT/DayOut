import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { creatorDto, eventDto, problem } from "../fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { ApiError } = await import("../../src/core/api.js");
const { toEvent } = await import("../../src/model/event/eventMapper.js");
const { registrationState } = await import("../../src/model/eventRegistration/eventRegistration.js");
const { toEventRegistration } = await import("../../src/model/eventRegistration/eventRegistrationMapper.js");
const { fetchMyRegistration, fetchMyUpcomingRegistrations, registerToEvent, unregisterFromEvent } =
  await import("../../src/model/eventRegistration/eventRegistrationService.js");
delete globalThis.window;

const NOW = new Date("2030-01-10T10:00:00Z");
const CREATOR_ID = creatorDto().id;
const STUDENT = { id: "0193a1b2-0000-7000-8000-000000000009" };

/** Evenement gratuit qui commence le 12/01/2030, 20 places dont 12 prises. */
const freeEventDto = (overrides = {}) => eventDto({
  id: "d5200000-0000-0000-0000-000000000001", isPaid: false, price: { amount: "0.00", currency: "EUR" },
  startAt: "2030-01-12T18:00:00+00:00", endAt: "2030-01-12T22:00:00+00:00", capacity: 20, registeredCount: 12, ...overrides,
});
const freeEvent = (overrides = {}) => toEvent(freeEventDto(overrides));
const registrationDto = (overrides = {}) => ({
  id: "e5200000-0000-0000-0000-000000000001", status: "registered", registeredAt: "2030-01-10T09:00:00+00:00",
  event: freeEventDto({ registeredCount: 13 }), ...overrides,
});

describe("etat du bloc d'inscription", () => {
  it("un evenement payant passe par sa billetterie, pour tout le monde", () => {
    const paid = freeEvent({ isPaid: true, price: { amount: "12.00", currency: "EUR" } });
    for (const user of [null, STUDENT, { id: CREATOR_ID }]) assert.equal(registrationState(paid, user, false, NOW), "paid");
  });

  it("un visiteur est invite a se connecter, un createur ne s'inscrit pas a son evenement", () => {
    assert.equal(registrationState(freeEvent(), null, false, NOW), "visitor");
    assert.equal(registrationState(freeEvent(), { id: CREATOR_ID }, false, NOW), "own");
  });

  it("un admin modere : il ne s'inscrit a aucun evenement, meme ouvert ou reserve", () => {
    const admin = { id: "c0000000-0000-0000-0000-000000000001", role: "admin", school: null };
    assert.equal(registrationState(freeEvent(), admin, false, NOW), "admin");
    assert.equal(registrationState(freeEvent({ registeredCount: 20 }), admin, false, NOW), "admin");
  });

  it("complet ou commence : un visiteur voit le meme etat qu'un compte connecte", () => {
    assert.equal(registrationState(freeEvent({ registeredCount: 20 }), null, false, NOW), "full");
    assert.equal(registrationState(freeEvent({ startAt: "2030-01-10T09:00:00+00:00" }), null, false, NOW), "closed");
  });

  it("ouvert tant qu'il reste de la place et que l'evenement n'a pas commence", () => {
    assert.equal(registrationState(freeEvent(), STUDENT, false, NOW), "open");
    assert.equal(registrationState(freeEvent({ registeredCount: 20 }), STUDENT, false, NOW), "full");
    assert.equal(registrationState(freeEvent({ startAt: "2030-01-10T10:00:00+00:00" }), STUDENT, false, NOW), "closed");
    assert.equal(registrationState(freeEvent({ startAt: "2030-01-10T10:00:01+00:00" }), STUDENT, false, NOW), "open");
  });

  it("reserve a une ecole : bloque les comptes des autres ecoles, pas ceux de l'ecole ni les visiteurs", () => {
    const ISEP = { id: "a0000000-0000-0000-0000-000000000001" };
    const reserved = (overrides = {}) => freeEvent({ schoolRestricted: { ...ISEP, shortName: "ISEP" }, ...overrides });
    const fromEpita = { ...STUDENT, school: { id: "a0000000-0000-0000-0000-000000000002" } };
    assert.equal(registrationState(reserved(), fromEpita, false, NOW), "restricted");
    assert.equal(registrationState(reserved(), { ...STUDENT, school: null }, false, NOW), "restricted", "compte sans ecole");
    assert.equal(registrationState(reserved(), { ...STUDENT, school: ISEP }, false, NOW), "open");
    assert.equal(registrationState(reserved(), null, false, NOW), "visitor", "ecole d'un visiteur inconnue");
    assert.equal(registrationState(reserved({ registeredCount: 20 }), fromEpita, false, NOW), "restricted", "avant « complet »");
    assert.equal(registrationState(freeEvent(), fromEpita, false, NOW), "open", "evenement ouvert a toutes les ecoles");
  });

  it("un inscrit peut se desinscrire jusqu'au debut, meme si l'evenement est complet", () => {
    assert.equal(registrationState(freeEvent({ registeredCount: 20 }), STUDENT, true, NOW), "registered");
    assert.equal(registrationState(freeEvent({ startAt: "2030-01-10T09:00:00+00:00" }), STUDENT, true, NOW), "registeredLocked");
  });
});

describe("mapper des inscriptions", () => {
  it("convertit l'evenement imbrique comme le detail d'un evenement", () => {
    const registration = toEventRegistration(registrationDto());
    assert.equal(registration.id, "e5200000-0000-0000-0000-000000000001");
    assert.equal(registration.status, "registered");
    assert.equal(registration.registeredAt, "2030-01-10T09:00:00+00:00");
    assert.deepEqual(registration.event, toEvent(freeEventDto({ registeredCount: 13 })));
    assert.equal(registration.event.remainingPlaces, 7);
  });
});

describe("appels a l'API des inscriptions", () => {
  it("lit mon inscription, ou null si je ne suis pas inscrit", async (t) => {
    const urls = [];
    t.mock.method(globalThis, "fetch", async (url) => {
      urls.push(String(url));
      return Response.json({ data: registrationDto() });
    });
    const registration = await fetchMyRegistration("d5200000-0000-0000-0000-000000000001");
    assert.equal(registration?.id, "e5200000-0000-0000-0000-000000000001");
    assert.ok(urls[0].endsWith("/v1/events/d5200000-0000-0000-0000-000000000001/registration"), urls[0]);

    t.mock.method(globalThis, "fetch", async () => problem(404, { code: "REGISTRATION_NOT_FOUND", detail: "x" }));
    assert.equal(await fetchMyRegistration("d5200000-0000-0000-0000-000000000001"), null);
  });

  it("ne confond pas un evenement introuvable avec une absence d'inscription", async (t) => {
    t.mock.method(globalThis, "fetch", async () => problem(404, { code: "EVENT_NOT_FOUND", detail: "x" }));
    await assert.rejects(fetchMyRegistration("x"), (error) => error instanceof ApiError && error.code === "EVENT_NOT_FOUND");
  });

  it("encode l'identifiant dans le chemin", async (t) => {
    const urls = [];
    t.mock.method(globalThis, "fetch", async (url) => (urls.push(String(url)), Response.json({ data: registrationDto() })));
    await fetchMyRegistration("../faq?x=1");
    assert.ok(urls[0].endsWith("/v1/events/..%2Ffaq%3Fx%3D1/registration"), urls[0]);
  });

  it("s'inscrit en POST sans corps et renvoie l'evenement a jour", async (t) => {
    /** @type {RequestInit|undefined} */
    let sent;
    t.mock.method(globalThis, "fetch", async (url, options) => {
      sent = options;
      return Response.json({ data: registrationDto() }, { status: 201 });
    });
    const registration = await registerToEvent("d5200000-0000-0000-0000-000000000001");
    assert.equal(sent?.method, "POST");
    assert.equal(sent?.body, undefined);
    assert.equal(registration.event.registeredCount, 13);
  });

  it("transmet le code d'un refus (complet, autre ecole, score...)", async (t) => {
    t.mock.method(globalThis, "fetch", async () => problem(409, { code: "EVENT_FULL", detail: "Event is full" }));
    await assert.rejects(registerToEvent("x"), (error) => error instanceof ApiError && error.status === 409 && error.code === "EVENT_FULL");
  });

  it("se desinscrit en DELETE (204, sans contenu)", async (t) => {
    /** @type {RequestInit|undefined} */
    let sent;
    t.mock.method(globalThis, "fetch", async (url, options) => {
      sent = options;
      return new Response(null, { status: 204 });
    });
    assert.equal(await unregisterFromEvent("d5200000-0000-0000-0000-000000000001"), undefined);
    assert.equal(sent?.method, "DELETE");
  });

  it("liste mes evenements a venir et refuse une reponse mal formee", async (t) => {
    const urls = [];
    t.mock.method(globalThis, "fetch", async (url) => (urls.push(String(url)), Response.json({ data: { items: [registrationDto()] } })));
    const list = await fetchMyUpcomingRegistrations();
    assert.equal(list.length, 1);
    assert.equal(list[0].event.id, "d5200000-0000-0000-0000-000000000001");
    assert.ok(urls[0].endsWith("/v1/me/registrations"), urls[0]);

    t.mock.method(globalThis, "fetch", async () => Response.json({ data: [] }));
    await assert.rejects(fetchMyUpcomingRegistrations(), TypeError);
  });
});
