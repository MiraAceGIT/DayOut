/** @typedef {import("./journeyDto.js").JourneyDto} JourneyDto */
/** @typedef {import("./journeyDto.js").JourneySectionDto} JourneySectionDto */
/** @typedef {"metro"|"train"|"tram"|"bus"} TransitMode */
/** @typedef {{ lat: number, lng: number }} Position */

/**
 * @typedef {object} JourneySection
 * @property {"walk"|"transit"|"transfer"|"wait"} type
 * @property {number} duration - secondes
 * @property {TransitMode|null} mode
 * @property {string|null} line
 * @property {string|null} color
 * @property {string|null} textColor
 * @property {string|null} direction
 * @property {string|null} from
 * @property {string|null} to
 * @property {number} stopCount
 * @property {Position[]} path
 */

/**
 * @typedef {object} Journey
 * @property {number} duration - secondes
 * @property {Date} departureAt
 * @property {Date} arrivalAt
 * @property {number} transfers
 * @property {JourneySection[]} sections
 * @property {Position[]} geometry - tracé complet, sections bout à bout
 */

const SECTION_TYPES = ["walk", "transit", "transfer", "wait"];

export const TRANSIT_MODES = /** @type {const} */ (["metro", "train", "tram", "bus"]);

/** @param {unknown} value @returns {string|null} */
const text = (value) => (typeof value === "string" && value.trim() !== "" ? value.trim() : null);

/** @param {unknown} value @returns {string|null} */
const color = (value) => (typeof value === "string" && /^#[0-9A-Fa-f]{6}$/.test(value) ? value : null);

/** @param {unknown} path @returns {Position[]} */
function toPath(path) {
  if (!Array.isArray(path)) return [];
  return path
    .map((point) => ({ lat: Number(point?.[0]), lng: Number(point?.[1]) }))
    .filter(({ lat, lng }) => Number.isFinite(lat) && Number.isFinite(lng));
}

/** @param {JourneySectionDto} dto @returns {JourneySection|null} */
export function toJourneySection(dto) {
  const type = dto?.type;
  if (!SECTION_TYPES.includes(type)) return null;
  return {
    type,
    duration: Math.max(0, Number(dto.durationSeconds) || 0),
    mode: TRANSIT_MODES.includes(/** @type {TransitMode} */ (dto.mode)) ? dto.mode : null,
    line: text(dto.line),
    color: color(dto.color),
    textColor: color(dto.textColor),
    direction: text(dto.direction),
    from: text(dto.from),
    to: text(dto.to),
    stopCount: Math.max(0, Number(dto.stopCount) || 0),
    path: toPath(dto.path),
  };
}

/** @param {JourneyDto} dto @returns {Journey} */
export function toJourney(dto) {
  if (!dto || !Array.isArray(dto.sections)) throw new TypeError("Invalid journey response");
  const sections = dto.sections.map(toJourneySection).filter((section) => section !== null);
  return {
    duration: Math.max(0, Number(dto.durationSeconds) || 0),
    departureAt: new Date(dto.departureAt),
    arrivalAt: new Date(dto.arrivalAt),
    transfers: Math.max(0, Number(dto.transfers) || 0),
    sections,
    geometry: sections.flatMap((section) => section.path),
  };
}
