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
    params.set("lat", near.lat.toFixed(4));
    params.set("lon", near.lng.toFixed(4));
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
    signal,
    headers: { Accept: "application/json" },
    credentials: "omit",
    referrerPolicy: "no-referrer",
  });
  if (!response.ok) throw new Error(`Geocodage indisponible (HTTP ${response.status})`);
  return toAddressSuggestions(await response.json())
    .filter((suggestion) => isInCoverageArea(suggestion))
    .slice(0, MAX_SUGGESTIONS);
}
