/** @typedef {{ label: string, lat: number, lng: number }} AddressSuggestion */

/** @param {unknown} value @returns {unknown} */
function first(value) {
  return Array.isArray(value) ? value[0] : value;
}

/** @param {any} [properties] */
function labelOf(properties = {}) {
  if (typeof properties.label === "string" && properties.label.trim() !== "") return properties.label.trim();
  const name = first(properties.toponym) ?? first(properties.name);
  if (typeof name !== "string" || name.trim() === "") return "";
  const city = first(properties.city);
  const postcode = first(properties.postcode);
  return [name.trim(), [postcode, city].filter(Boolean).join(" ")].filter(Boolean).join(", ");
}

/** @param {any} feature @returns {AddressSuggestion | null} */
export function toAddressSuggestion(feature) {
  const [lng, lat] = feature?.geometry?.coordinates ?? [];
  const label = labelOf(feature?.properties);
  if (!label || !Number.isFinite(lat) || !Number.isFinite(lng)) return null;
  return { label, lat, lng };
}

/** @param {any} collection @returns {AddressSuggestion[]} */
export function toAddressSuggestions(collection) {
  /** @type {Set<string>} */
  const seen = new Set();
  /** @type {AddressSuggestion[]} */
  const suggestions = [];
  for (const feature of Array.isArray(collection?.features) ? collection.features : []) {
    const suggestion = toAddressSuggestion(feature);
    if (!suggestion || seen.has(suggestion.label)) continue;
    seen.add(suggestion.label);
    suggestions.push(suggestion);
  }
  return suggestions;
}
