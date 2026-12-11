import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { event, problem } from "../fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { ApiError } = await import("../../src/core/api.js");
const { isCheckInCode, normalizeCheckInCode } = await import("../../src/model/checkIn/checkInCode.js");
const { isCheckInOpen } = await import("../../src/model/checkIn/checkInWindow.js");
const { checkInParticipant } = await import("../../src/model/checkIn/checkInService.js");
const { formatCheckInCode } = await import("../../src/shared/format.js");
const { CheckInController } = await import("../../src/controller/event/CheckInController.js");
delete globalThis.window;

const EVENT_ID = "d5600000-0000-0000-0000-000000000001";
const CODE = "3f9a1c0b77de0a419b2ec5f04d18e6a3";
const checkInDto = (overrides = {}) => ({
  registrationId: "e5600000-0000-0000-0000-000000000001", checkedInAt: "2030-01-12T18:30:00+00:00",
  participant: { firstName: "Yovanne", lastName: "Ponnou", school: "ISEP" }, ...overrides,
});
/** Gratuit, publie, le 12/01/2030 de 19 h a 23 h (Paris). */
const tonight = (overrides = {}) => event({
  id: EVENT_ID, status: "published", isPaid: false, price: { amount: "0.00", currency: "EUR" },
  startAt: "2030-01-12T18:00:00+00:00", endAt: "2030-01-12T22:00:00+00:00", ...overrides,
});

describe("code d'entree", () => {
  it("une saisie manuelle en groupes, avec tirets ou majuscules, redonne le code", () => {
    assert.equal(normalizeCheckInCode(" 3F9A 1C0B-77de 0a41 9b2e c5f0 4d18 e6a3 "), CODE);
    assert.equal(formatCheckInCode(CODE), "3f9a 1c0b 77de 0a41 9b2e c5f0 4d18 e6a3");
    assert.ok(isCheckInCode(CODE));
    for (const bad of ["", CODE.slice(1), `${CODE}0`, "g".repeat(32), "https://exemple.fr"]) assert.equal(isCheckInCode(bad), false, bad);
  });
});

describe("ouverture du controle des entrees", () => {
  it("du jour J a minuit (heure de Paris) jusqu'a la fin de l'evenement", () => {
    assert.equal(isCheckInOpen(tonight(), new Date("2030-01-11T22:59:59Z")), false, "veille, 23 h 59 a Paris");
    assert.equal(isCheckInOpen(tonight(), new Date("2030-01-11T23:00:00Z")), true, "minuit a Paris");
    assert.equal(isCheckInOpen(tonight(), new Date("2030-01-12T21:59:59Z")), true);
    assert.equal(isCheckInOpen(tonight(), new Date("2030-01-12T22:00:00Z")), false, "termine");
  });

  it("jamais pour un evenement payant, brouillon ou annule", () => {
    const now = new Date("2030-01-12T18:30:00Z");
    assert.equal(isCheckInOpen(tonight({ isPaid: true }), now), false);
    assert.equal(isCheckInOpen(tonight({ status: "draft" }), now), false);
    assert.equal(isCheckInOpen(tonight({ status: "cancelled" }), now), false);
  });
});

describe("validation d'une entree (API)", () => {
  it("envoie le code normalise et renvoie le participant", async (t) => {
    /** @type {any} */
    let sent;
    t.mock.method(globalThis, "fetch", async (url, options) => {
      sent = { url: String(url), method: options.method, body: JSON.parse(options.body) };
      return Response.json({ data: checkInDto() }, { status: 201 });
    });
    const result = await checkInParticipant(EVENT_ID, formatCheckInCode(CODE).toUpperCase());
    assert.ok(sent.url.endsWith(`/v1/events/${EVENT_ID}/check-ins`));
    assert.deepEqual([sent.method, sent.body], ["POST", { token: CODE }]);
    assert.deepEqual(result, { outcome: "present", checkIn: checkInDto() });
  });

  it("deja scanne : renvoie qui est entre et quand", async (t) => {
    t.mock.method(globalThis, "fetch", async () => problem(409, { code: "ALREADY_CHECKED_IN", detail: "x", checkIn: checkInDto() }));
    assert.deepEqual(await checkInParticipant(EVENT_ID, CODE), { outcome: "alreadyCheckedIn", checkIn: checkInDto() });
  });

  it("code refuse par l'API, ou controle ferme : un resultat, pas une erreur", async (t) => {
    t.mock.method(globalThis, "fetch", async () => problem(422, { code: "CHECK_IN_TOKEN_INVALID", detail: "x" }));
    assert.deepEqual(await checkInParticipant(EVENT_ID, CODE), { outcome: "invalid" });
    t.mock.method(globalThis, "fetch", async () => problem(409, { code: "CHECK_IN_NOT_OPEN", detail: "x" }));
    assert.deepEqual(await checkInParticipant(EVENT_ID, CODE), { outcome: "notOpen" });
  });

  it("un QR code etranger n'appelle pas l'API", async (t) => {
    const fetch = t.mock.method(globalThis, "fetch", async () => Response.json({}));
    assert.deepEqual(await checkInParticipant(EVENT_ID, "https://exemple.fr/promo"), { outcome: "invalid" });
    assert.equal(fetch.mock.callCount(), 0);
  });

  it("droits, limite de scans ou panne : l'erreur remonte", async (t) => {
    t.mock.method(globalThis, "fetch", async () => problem(429, { code: "TOO_MANY_REQUESTS", detail: "x", retryAfter: 600 }));
    await assert.rejects(checkInParticipant(EVENT_ID, CODE), (error) => error instanceof ApiError && error.status === 429);
  });
});

function viewStub() {
  return {
    isReady: true, unavailable: "", error: "", scanner: /** @type {any} */ (null), results: /** @type {any[]} */ ([]),
    camera: /** @type {string[]} */ ([]), onCode: /** @type {((text: string) => void) | null} */ (null), stopped: 0,
    showLoading() {}, endLoading() {},
    showError(message) { this.error = message; },
    showUnavailable(message) { this.unavailable = message; },
    showScanner(shownEvent, handlers) { this.scanner = { event: shownEvent, handlers }; },
    async startCamera(onCode) { this.onCode = onCode; return /** @type {const} */ ("started"); },
    stopCamera() { this.stopped++; },
    showCameraState(state) { this.camera.push(state); },
    showChecking() {},
    showResult(result) { this.results.push(result); },
  };
}

/** @param {{ fetchEvent?: () => Promise<any>, checkIn?: (id: string, code: string) => Promise<any>, now?: string }} [options] */
function controller({ fetchEvent = async () => tonight(), checkIn = async () => ({ outcome: "present", checkIn: checkInDto() }),
  now = "2030-01-12T18:30:00Z" } = {}) {
  const view = viewStub();
  let clock = 0;
  const instance = new CheckInController({
    view, eventId: EVENT_ID, api: { fetchEvent, checkIn }, now: () => new Date(now), clock: () => clock,
  });
  return { view, instance, tick: (/** @type {number} */ ms) => { clock += ms; } };
}

describe("page « Scanner les entrees »", () => {
  it("le jour J, affiche le scanneur ; sinon explique pourquoi", async () => {
    const open = controller();
    await open.instance.start();
    assert.equal(open.view.scanner.event.id, EVENT_ID);

    const before = controller({ now: "2030-01-10T12:00:00Z" });
    await before.instance.start();
    assert.equal(before.view.scanner, null);
    assert.match(before.view.unavailable, /jour de l’événement/);

    const paid = controller({ fetchEvent: async () => tonight({ isPaid: true }) });
    await paid.instance.start();
    assert.match(paid.view.unavailable, /payant/);
  });

  it("sans evenement dans l'URL : rien a scanner", async () => {
    const view = viewStub();
    await new CheckInController({ view, eventId: null }).start();
    assert.match(view.unavailable, /Aucun événement/);
  });

  it("evenement d'un autre createur : message d'erreur de l'API", async () => {
    const { view, instance } = controller({ fetchEvent: async () => { throw new ApiError("x", { status: 403, code: "EVENT_FORBIDDEN" }); } });
    await instance.start();
    assert.equal(view.scanner, null);
    assert.ok(view.error);
  });

  it("le meme QR code lu en rafale n'est envoye qu'une fois, puis de nouveau apres une pause", async () => {
    const codes = [];
    const { view, instance, tick } = controller({ checkIn: async (_id, code) => (codes.push(code), { outcome: "present", checkIn: checkInDto() }) });
    await instance.start();
    await view.scanner.handlers.onToggleCamera();
    assert.deepEqual(view.camera, ["started"]);

    view.onCode?.(CODE);
    await Promise.resolve();
    view.onCode?.(CODE);
    tick(1000);
    view.onCode?.(CODE);
    tick(3000);
    view.onCode?.(CODE);
    await new Promise((resolve) => setImmediate(resolve));
    assert.deepEqual(codes, [CODE, CODE]);
    assert.equal(view.results.length, 2);
  });

  it("un scan a la fois : un code lu pendant la verification attend", async () => {
    /** @type {(value: any) => void} */
    let answer = () => {};
    const codes = [];
    const { view, instance } = controller({ checkIn: (_id, code) => (codes.push(code), new Promise((resolve) => { answer = resolve; })) });
    await instance.start();
    view.scanner.handlers.onManualCode(CODE);
    view.scanner.handlers.onManualCode("autre");
    answer({ outcome: "invalid" });
    await new Promise((resolve) => setImmediate(resolve));
    assert.deepEqual(codes, [CODE]);
    assert.deepEqual(view.results, [{ outcome: "invalid" }]);
  });

  it("panne pendant un scan : message d'erreur, la page reste utilisable", async () => {
    let fail = true;
    const { view, instance } = controller({
      checkIn: async () => { if (fail) throw new ApiError("x", { type: "network" }); return { outcome: "invalid" }; },
    });
    await instance.start();
    await view.scanner.handlers.onManualCode(CODE);
    assert.ok(view.error);
    fail = false;
    await view.scanner.handlers.onManualCode(CODE);
    assert.deepEqual(view.results, [{ outcome: "invalid" }]);
  });

  it("page quittee : la camera s'arrete", async () => {
    const abort = new AbortController();
    const { view, instance } = controller();
    await instance.start({ signal: abort.signal });
    await view.scanner.handlers.onToggleCamera();
    abort.abort();
    assert.equal(view.stopped, 1);
  });
});
