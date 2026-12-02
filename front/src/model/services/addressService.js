import { buildSignal } from "../../shared/signal.js";
import { isInCoverageArea } from "../domain/coverageArea/coverageArea.js";
import { toAddressSuggestions } from "../mappers/addressMapper.js";

// Geocodage de l'IGN (Geoplateforme), successeur de api-adresse.data.gouv.fr : gratuit, sans cle, CORS ouvert.
// Ce que la personne tape est envoye a l'IGN (mentionne sous le champ et dans le README).
export const GEOCODER_URL = "https://data.geopf.fr/geocodage/search";
export const MIN_ADDRESS_LENGTH = 3; // en dessous, l'API refuse la requete
const MAX_ADDRESS_LENGTH = 200;
const MAX_SUGGESTIONS = 5;
// On demande plus que ce qu'on affiche : les resultats hors Ile-de-France sont retires ensuite.
const FETCH_LIMIT = 10;
// Sans delai maximal, un IGN qui ne repond pas laisserait la recherche en attente pour toujours.
export const GEOCODER_TIMEOUT_MS = 5000;
// Minimisation : ~1 km suffit pour favoriser les resultats proches, ~10 m pour nommer un point.
const NEAR_DECIMALS = 2;
const REVERSE_DECIMALS = 4;

/** @typedef {import("../mappers/addressMapper.js").AddressSuggestion} AddressSuggestion */

export function toGeocoderUrl(text, near) {
  const params = new URLSearchParams({
    q: text.trim().slice(0, MAX_ADDRESS_LENGTH),
    autocomplete: "1",
    index: "address,poi",
    limit: String(FETCH_LIMIT),
  });
  // Favorise les resultats proches du point actuel (sans exclure les autres).
  if (near && Number.isFinite(near.lat) && Number.isFinite(near.lng)) {
    params.set("lat", near.lat.toFixed(NEAR_DECIMALS));
    params.set("lon", near.lng.toFixed(NEAR_DECIMALS));
  }
  return `${GEOCODER_URL}?${params}`;
}

/**
 * @param {string} text
 * @param {{ near?: { lat: number, lng: number }, signal?: AbortSignal, fetchImpl?: typeof fetch }} [options]
 * @returns {Promise<AddressSuggestion[]>} adresses et lieux d'Ile-de-France uniquement
 */
export async function searchAddresses(text, { near, signal, fetchImpl = globalThis.fetch } = {}) {
  if (typeof text !== "string" || text.trim().length < MIN_ADDRESS_LENGTH) return [];
  const response = await fetchImpl(toGeocoderUrl(text, near), {
    signal: buildSignal(signal, GEOCODER_TIMEOUT_MS),
    headers: { Accept: "application/json" },
    credentials: "omit",
    referrerPolicy: "no-referrer",
  });
  if (!response.ok) throw new Error(`Geocodage indisponible (HTTP ${response.status})`);
  return toAddressSuggestions(await response.json())
    .filter((suggestion) => isInCoverageArea(suggestion))
    .slice(0, MAX_SUGGESTIONS);
}

export const REVERSE_GEOCODER_URL = "https://data.geopf.fr/geocodage/reverse";

/**
 * Adresse la plus proche d'un point (Me localiser, point glisse sur la carte).
 * @param {{ lat: number, lng: number }} point
 * @param {{ signal?: AbortSignal, fetchImpl?: typeof fetch }} [options]
 * @returns {Promise<string|null>} null si aucune adresse connue a proximite
 */
export async function reverseGeocode(point, { signal, fetchImpl = globalThis.fetch } = {}) {
  if (!point || !Number.isFinite(point.lat) || !Number.isFinite(point.lng)) return null;
  const params = new URLSearchParams({
    lat: point.lat.toFixed(REVERSE_DECIMALS),
    lon: point.lng.toFixed(REVERSE_DECIMALS),
    index: "address",
    limit: "1",
  });
  const response = await fetchImpl(`${REVERSE_GEOCODER_URL}?${params}`, {
    signal: buildSignal(signal, GEOCODER_TIMEOUT_MS),
    headers: { Accept: "application/json" },
    credentials: "omit",
    referrerPolicy: "no-referrer",
  });
  if (!response.ok) throw new Error(`Geocodage inverse indisponible (HTTP ${response.status})`);
  return toAddressSuggestions(await response.json())[0]?.label ?? null;
}
