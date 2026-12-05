/**
 * Formulaire de creation / modification d'un evenement (createur). Les noms de champs sont ceux de l'API, pour
 * afficher au meme endroit les erreurs du navigateur et celles du serveur (`price.amount`...).
 * @typedef {object} EventFormValues
 * @property {string} title
 * @property {string} description
 * @property {string[]} categories
 * @property {string} startAt valeur de <input type="datetime-local">
 * @property {string} endAt
 * @property {string} addressLine
 * @property {{ lat: number, lng: number } | null} position
 * @property {string} capacity
 * @property {boolean} isOutdoor
 * @property {boolean} schoolOnly
 * @property {boolean} paid
 * @property {string} price en euros, ex. "12.50"
 * @property {string} externalTicketUrl
 * @property {File | null} cover
 */

export const MAX_CATEGORIES = 5;
export const MAX_COVER_BYTES = 2 * 1024 * 1024;
export const COVER_TYPES = ["image/jpeg", "image/png", "image/webp"];

/** @param {string} value @returns {string|null} ISO UTC */
function toIso(value) {
  const date = new Date(value);
  return value && !Number.isNaN(date.getTime()) ? date.toISOString() : null;
}

/** @param {string} value */
function isHttpsUrl(value) {
  try {
    return new URL(value).protocol === "https:";
  } catch {
    return false;
  }
}

/**
 * @param {EventFormValues} v
 * @param {{ now?: Date }} [options]
 * @returns {Record<string, string>} champ -> message (vide si tout est bon)
 */
export function validateEventForm(v, { now = new Date() } = {}) {
  /** @type {Record<string, string>} */
  const errors = {};
  if (!v.title.trim()) errors.title = "Donne un titre à l'événement.";
  if (!v.description.trim()) errors.description = "Décris l'événement.";
  if (v.categories.length === 0 || v.categories.length > MAX_CATEGORIES) errors.categories = `Choisis entre 1 et ${MAX_CATEGORIES} catégories.`;
  const start = toIso(v.startAt);
  const end = toIso(v.endAt);
  if (!start) errors.startAt = "Indique la date et l'heure de début.";
  else if (new Date(start) <= now) errors.startAt = "Le début doit être dans le futur.";
  if (!end) errors.endAt = "Indique la date et l'heure de fin.";
  else if (start && end <= start) errors.endAt = "La fin doit être après le début.";
  if (!v.position) errors.addressLine = "Choisis une adresse dans la liste, puis ajuste le repère sur la carte si besoin.";
  if (v.capacity !== "" && !(Number.isInteger(Number(v.capacity)) && Number(v.capacity) > 0)) errors.capacity = "Le nombre de places doit être un entier supérieur à 0.";
  if (v.paid) {
    if (!/^\d+(?:[.,]\d{1,2})?$/.test(v.price) || Number(v.price.replace(",", ".")) <= 0) errors["price.amount"] = "Indique un prix supérieur à 0 (ex. 12.50).";
    if (!isHttpsUrl(v.externalTicketUrl)) errors.externalTicketUrl = "Indique l'adresse https de la billetterie.";
  }
  if (v.cover && (!COVER_TYPES.includes(v.cover.type) || v.cover.size > MAX_COVER_BYTES)) errors.cover = "Image JPEG, PNG ou WebP de 2 Mo maximum.";
  return errors;
}

/** Slug unique a partir du titre (accents retires, suffixe aleatoire). @param {string} title */
export function toSlug(title) {
  const base = title.normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase()
    .replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, "").slice(0, 180) || "evenement";
  return `${base}-${crypto.getRandomValues(new Uint32Array(1))[0].toString(36)}`;
}

/**
 * Corps de l'API (EventCreate) ; `schoolId` = ecole du createur pour « reserve a mon ecole ».
 * @param {EventFormValues} v @param {string|null} schoolId
 */
export function toEventBody(v, schoolId) {
  return {
    title: v.title.trim(),
    description: v.description.trim(),
    categories: [...v.categories].sort(),
    startAt: toIso(v.startAt),
    endAt: toIso(v.endAt),
    addressLine: v.addressLine.trim() || null,
    latitude: v.position ? Number(v.position.lat.toFixed(6)) : null,
    longitude: v.position ? Number(v.position.lng.toFixed(6)) : null,
    capacity: v.capacity === "" ? null : Number(v.capacity),
    isOutdoor: v.isOutdoor,
    restrictedSchoolId: v.schoolOnly ? schoolId : null,
    price: { amount: v.paid ? Number(v.price.replace(",", ".")).toFixed(2) : "0.00", currency: "EUR" },
    externalTicketUrl: v.paid ? v.externalTicketUrl.trim() || null : null,
  };
}

/**
 * Modification : seuls les champs changes partent (l'API refuse un champ verrouille meme inchange).
 * @param {Record<string, unknown>} body @param {Record<string, unknown>} original
 */
export function changedFields(body, original) {
  return Object.fromEntries(Object.entries(body).filter(([key, value]) => JSON.stringify(value) !== JSON.stringify(original[key])));
}

/**
 * Corps equivalent a l'event enregistre, pour changedFields().
 * @param {import("./event.js").Event} event @param {string|null} schoolId
 * @returns {Record<string, unknown>}
 */
export function bodyOfEvent(event, schoolId) {
  return {
    title: event.title,
    description: event.description,
    categories: event.categories.map((c) => c.slug).sort(),
    startAt: new Date(event.startAt).toISOString(),
    endAt: new Date(event.endAt).toISOString(),
    addressLine: event.addressLine,
    latitude: event.position?.lat ?? null,
    longitude: event.position?.lng ?? null,
    capacity: event.capacity,
    isOutdoor: event.isOutdoor,
    restrictedSchoolId: event.schoolRestricted ? schoolId : null,
    price: { amount: (event.priceCents / 100).toFixed(2), currency: event.currency },
    externalTicketUrl: event.externalTicketUrl,
  };
}
