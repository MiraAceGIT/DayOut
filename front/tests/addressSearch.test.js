import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { AddressLookup } from "../src/controller/AddressLookup.js";
import { toAddressSuggestions } from "../src/model/mappers/addressMapper.js";
import { reverseGeocode, searchAddresses, toGeocoderUrl } from "../src/model/services/addressService.js";

// Extraits reels de https://data.geopf.fr/geocodage/search (adresse puis lieu).
const HAUSSMANN = {
  type: "Feature",
  geometry: { type: "Point", coordinates: [2.332434, 48.873199] },
  properties: { label: "40 Boulevard Haussmann 75009 Paris", _type: "address" },
};
const SAINT_LAZARE = {
  type: "Feature",
  geometry: { type: "Point", coordinates: [2.324805, 48.877478] },
  properties: { toponym: "Gare Saint-Lazare", postcode: ["75008"], city: ["Paris 8e Arrondissement", "Paris"], _type: "poi" },
};
const LA_FARLEDE = {
  type: "Feature",
  geometry: { type: "Point", coordinates: [6.043452, 43.17108] },
  properties: { label: "Rue Saint Lazare 83210 La Farlède", _type: "address" },
};

function fetchReturning(body, { ok = true, status = 200 } = {}) {
  const calls = [];
  const fetchImpl = async (url, init) => {
    calls.push({ url: String(url), init });
    return { ok, status, json: async () => body };
  };
  return { fetchImpl: /** @type {any} */ (fetchImpl), calls };
}

const tick = (ms = 0) => new Promise((resolve) => setTimeout(resolve, ms));

describe("toAddressSuggestions", () => {
  it("lit les adresses (label) et les lieux (toponym), sans doublon ni entree invalide", () => {
    const broken = { geometry: { coordinates: ["x", 1] }, properties: { label: "Sans coordonnees" } };
    assert.deepEqual(toAddressSuggestions({ features: [HAUSSMANN, SAINT_LAZARE, HAUSSMANN, broken, null] }), [
      { label: "40 Boulevard Haussmann 75009 Paris", lat: 48.873199, lng: 2.332434 },
      { label: "Gare Saint-Lazare, 75008 Paris 8e Arrondissement", lat: 48.877478, lng: 2.324805 },
    ]);
    assert.deepEqual(toAddressSuggestions(null), []);
  });
});

describe("searchAddresses", () => {
  it("ne garde que l'Ile-de-France et n'envoie ni cookie ni referer", async () => {
    const { fetchImpl, calls } = fetchReturning({ features: [LA_FARLEDE, SAINT_LAZARE] });
    const items = await searchAddresses("saint lazare", { fetchImpl, near: { lat: 48.8748, lng: 2.3347 } });
    assert.deepEqual(items.map((i) => i.label), ["Gare Saint-Lazare, 75008 Paris 8e Arrondissement"]);
    const url = new URL(calls[0].url);
    assert.equal(url.origin + url.pathname, "https://data.geopf.fr/geocodage/search");
    assert.equal(url.searchParams.get("q"), "saint lazare");
    // Minimisation : ~1 km suffit pour orienter la recherche.
    assert.equal(url.searchParams.get("lat"), "48.87");
    assert.equal(url.searchParams.get("lon"), "2.33");
    assert.equal(calls[0].init.credentials, "omit");
    assert.equal(calls[0].init.referrerPolicy, "no-referrer");
  });

  it("n'appelle pas l'API sous 3 caracteres et signale une reponse en erreur", async () => {
    const { fetchImpl, calls } = fetchReturning({ features: [] });
    assert.deepEqual(await searchAddresses("  ab ", { fetchImpl }), []);
    assert.equal(calls.length, 0);
    const failing = fetchReturning({}, { ok: false, status: 503 });
    await assert.rejects(searchAddresses("haussmann", { fetchImpl: failing.fetchImpl }));
  });

  it("tronque une saisie trop longue", () => {
    assert.equal(new URL(toGeocoderUrl("a".repeat(500))).searchParams.get("q").length, 200);
  });
});

describe("AddressLookup", () => {
  it("attend la fin de la frappe et ne lance que la derniere recherche", async () => {
    const searched = [];
    const results = [];
    const lookup = new AddressLookup({
      delayMs: 5,
      search: async (text) => { searched.push(text); return [{ label: text, lat: 48.8, lng: 2.3 }]; },
      onResults: (items, text) => results.push({ items, text }),
      onError: () => assert.fail("pas d'erreur attendue"),
    });
    lookup.input("has");
    lookup.input("hauss");
    lookup.input(" haussmann ");
    await tick(20);
    assert.deepEqual(searched, ["haussmann"]);
    assert.deepEqual(results.map((r) => r.text), ["haussmann"]);
  });

  it("vide les suggestions sous 3 caracteres et ignore une reponse arrivee apres annulation", async () => {
    const results = [];
    /** @type {(items: any[]) => void} */
    let resolve = () => {};
    const lookup = new AddressLookup({
      delayMs: 0,
      search: () => new Promise((done) => { resolve = done; }),
      onResults: (items, text) => results.push({ items, text }),
      onError: () => assert.fail("pas d'erreur attendue"),
    });
    lookup.input("ab");
    assert.deepEqual(results, [{ items: [], text: "ab" }]);
    lookup.input("haussmann");
    await tick(5);
    lookup.cancel();
    resolve([{ label: "trop tard", lat: 48.8, lng: 2.3 }]);
    await tick(5);
    assert.equal(results.length, 1);
  });

  it("signale l'erreur de la recherche en cours", async () => {
    let errors = 0;
    const lookup = new AddressLookup({
      delayMs: 0,
      search: async () => { throw new Error("HTTP 503"); },
      onResults: () => assert.fail("pas de resultat attendu"),
      onError: () => { errors += 1; },
    });
    lookup.input("haussmann");
    await tick(5);
    assert.equal(errors, 1);
  });
});

describe("reverseGeocode", () => {
  it("renvoie l'adresse la plus proche, ou null s'il n'y en a pas", async () => {
    const { fetchImpl, calls } = fetchReturning({ features: [HAUSSMANN] });
    assert.equal(await reverseGeocode({ lat: 48.8738, lng: 2.332 }, { fetchImpl }), "40 Boulevard Haussmann 75009 Paris");
    const url = new URL(calls[0].url);
    assert.equal(url.origin + url.pathname, "https://data.geopf.fr/geocodage/reverse");
    assert.equal(url.searchParams.get("lon"), "2.3320"); // ~10 m, pas plus
    assert.ok(calls[0].init.signal instanceof AbortSignal, "delai maximal pose");
    assert.equal(calls[0].init.credentials, "omit");
    assert.equal(await reverseGeocode({ lat: 48.8, lng: 2.3 }, { fetchImpl: fetchReturning({ features: [] }).fetchImpl }), null);
  });
});
