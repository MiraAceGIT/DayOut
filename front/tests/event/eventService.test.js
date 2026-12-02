import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { eventDto, problem } from "../fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { ApiError } = await import("../../src/core/api.js");
const { fetchEvent, fetchUpcomingEventPage } = await import("../../src/model/services/eventService.js");
const { toEventQuery } = await import("../../src/model/mappers/event/eventRequestMapper.js");
delete globalThis.window;

const pageDto = (overrides = {}) => ({ items: [eventDto()], limit: 20, offset: 0, hasMore: false, total: 1, ...overrides });

describe("requete GET /events", () => {
  it("encode la pagination et la date avec fuseau", () => {
    assert.deepEqual(Object.fromEntries(toEventQuery({ limit: 50, offset: 10, from: "2026-11-10T12:00:00+01:00" })), {
      limit: "50", offset: "10", from: "2026-11-10T12:00:00+01:00",
    });
  });

  it("borne la taille des pages et rejette les offsets invalides", () => {
    /** @type {[number, string][]} */
    const cases = [[0, "1"], [-10, "1"], [2.9, "2"], [999, "100"]];
    for (const [input, expected] of cases) assert.equal(toEventQuery({ limit: input }).get("limit"), expected);
    for (const offset of [-1, 1.1, 10001, NaN, Infinity]) assert.throws(() => toEventQuery({ offset }), RangeError);
    for (const limit of [NaN, Infinity]) assert.throws(() => toEventQuery({ limit }), RangeError);
  });

  it("ajoute le mot-cle nettoye et coupe a la longueur acceptee par l'API", () => {
    assert.equal(toEventQuery({ keyword: "  jazz  " }).get("q"), "jazz");
    assert.equal(toEventQuery({ keyword: "   " }).has("q"), false);
    assert.equal(toEventQuery({ keyword: "a".repeat(150) }).get("q")?.length, 100);
  });

  it("transmet le centre (arrondi a ~100 m) et le rayon, ou rien si l'un manque", () => {
    const geo = Object.fromEntries(toEventQuery({ origin: { lat: 48.868912345, lng: 2.341 }, radiusKm: 3 }));
    assert.equal(geo.lat, "48.869");
    assert.equal(geo.lng, "2.341");
    assert.equal(geo.radius, "3");

    const partial = toEventQuery({ origin: { lat: 48.8689, lng: 2.341 } }); // pas de rayon
    assert.equal(partial.has("lat"), false);
    assert.equal(partial.has("lng"), false);
    assert.equal(partial.has("radius"), false);
  });

  it("borne le rayon sur [1, 20] km avant d'appeler l'API (meme regle qu'au backend)", () => {
    const origin = { lat: 48.8689, lng: 2.341 };
    assert.equal(toEventQuery({ origin, radiusKm: 0 }).get("radius"), "1");
    assert.equal(toEventQuery({ origin, radiusKm: 100 }).get("radius"), "20");
    assert.equal(toEventQuery({ origin, radiusKm: 5 }).get("radius"), "5");
  });
});

describe("service evenement", () => {
  it("appelle /events avec la requete et le signal, et convertit la page", async t => {
    const { signal } = new AbortController();
    t.mock.method(globalThis, "fetch", async (url, options) => {
      const requested = new URL(url);
      assert.equal(requested.pathname, "/v1/events");
      assert.deepEqual(Object.fromEntries(requested.searchParams), { limit: "50", offset: "10" });
      assert.equal(options.signal?.aborted, false);
      return Response.json({ data: pageDto({ limit: 50, offset: 10, total: 11 }) });
    });
    const page = await fetchUpcomingEventPage({ limit: 50, offset: 10, signal });
    assert.equal(page.items[0].creator.displayName, "Garage ISEP");
    assert.equal(page.total, 11);
    assert.equal(page.hasMore, false);
  });

  it("n'appelle pas l'API avec une pagination invalide", async t => {
    const fetchMock = t.mock.method(globalThis, "fetch", async () => Response.json({ data: pageDto() }));
    await assert.rejects(fetchUpcomingEventPage({ offset: -1 }), RangeError);
    assert.equal(fetchMock.mock.callCount(), 0);
  });

  it("laisse l'API valider l'identifiant, encode dans un seul segment du chemin", async t => {
    const paths = [];
    t.mock.method(globalThis, "fetch", async url => {
      paths.push(new URL(url).pathname);
      return Response.json({ data: eventDto() });
    });
    for (const id of ["9223372036854775807", "../faq", "1?x=2", 42]) await fetchEvent(id);
    assert.deepEqual(paths, ["/v1/events/9223372036854775807", "/v1/events/..%2Ffaq", "/v1/events/1%3Fx%3D2", "/v1/events/42"]);
  });

  it("une reponse 404 de l'API (identifiant invalide ou inconnu) devient une ApiError 404", async t => {
    t.mock.method(globalThis, "fetch", async () => problem(404, { code: "NOT_FOUND", detail: "Event not found" }));
    await assert.rejects(fetchEvent("abc"), error => error instanceof ApiError && error.status === 404);
  });

  it("preserve les erreurs HTTP et leur diagnostic", async t => {
    for (const status of [404, 422, 500]) {
      const mock = t.mock.method(globalThis, "fetch", async () => problem(status, {
        code: "TEST_ERROR", detail: "Failure", errors: [{ field: "q", message: "Too long" }], headers: { "X-Request-Id": "req-42" },
      }));
      for (const call of [() => fetchEvent(1), () => fetchUpcomingEventPage()]) {
        await assert.rejects(call(), error => error instanceof ApiError && error.message === "Failure"
          && error.status === status && error.code === "TEST_ERROR" && error.requestId === "req-42"
          && error.details?.q === "Too long");
      }
      mock.mock.restore();
    }
  });
});
