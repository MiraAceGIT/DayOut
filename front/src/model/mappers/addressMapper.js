// Reponse GeoJSON du geocodage IGN (Geoplateforme) -> suggestions { label, lat, lng }.
// Deux formes : les adresses ont un `label` ; les lieux (gares, monuments) un `toponym` et des listes.

/** @typedef {{ label: string, lat: number, lng: number }} AddressSuggestion */

function first(value) {
  return Array.isArray(value) ? value[0] : value;
}

function labelOf(properties = {}) {
  if (typeof properties.label === "string" && properties.label.trim() !== "") return properties.label.trim();
  const name = first(properties.toponym) ?? first(properties.name);
  if (typeof name !== "string" || name.trim() === "") return "";
  const city = first(properties.city);
  const postcode = first(properties.postcode);
  return [name.trim(), [postcode, city].filter(Boolean).join(" ")].filter(Boolean).join(", ");
}

/** @returns {AddressSuggestion | null} */
export function toAddressSuggestion(feature) {
  const [lng, lat] = feature?.geometry?.coordinates ?? [];
  const label = labelOf(feature?.properties);
  if (!label || !Number.isFinite(lat) || !Number.isFinite(lng)) return null;
  return { label, lat, lng };
}

/** @returns {AddressSuggestion[]} sans doublon de libelle, dans l'ordre de pertinence de l'API */
export function toAddressSuggestions(collection) {
  const seen = new Set();
  const suggestions = [];
  for (const feature of Array.isArray(collection?.features) ? collection.features : []) {
    const suggestion = toAddressSuggestion(feature);
    if (!suggestion || seen.has(suggestion.label)) continue;
    seen.add(suggestion.label);
    suggestions.push(suggestion);
  }
  return suggestions;
}
