/** @typedef {import("./routeDto.js").RouteDto} RouteDto */
/** @typedef {import("./routeDto.js").RouteSectionDto} RouteSectionDto */
/** @typedef {"transit"|"walking"|"cycling"|"driving"} TravelMode */
/** @typedef {"metro"|"train"|"tram"|"bus"} TransitMode */
/** @typedef {RouteSectionDto["type"]} SectionType */
/** @typedef {{ lat: number, lng: number }} Position */

/**
 * @typedef {object} RouteSection
 * @property {SectionType} type
 * @property {number} duration - secondes
 * @property {number|null} distance - mètres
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
 * @typedef {object} Route
 * @property {TravelMode} mode
 * @property {number} duration - secondes
 * @property {number|null} distance - mètres, null en transports en commun
 * @property {Date} departureAt
 * @property {Date} arrivalAt
 * @property {number} transfers
 * @property {RouteSection[]} sections
 */

/** ~10 m : assez pour l'itinéraire, sans transmettre la position exacte (le serveur arrondit aussi). */
export const ORIGIN_DECIMALS = 4;

export const TRAVEL_MODES = /** @type {const} */ (["transit", "walking", "cycling", "driving"]);

export const TRANSIT_MODES = /** @type {const} */ (["metro", "train", "tram", "bus"]);

const SECTION_TYPES = ["walk", "cycle", "drive", "transit", "transfer", "wait"];

/** @param {unknown} value @returns {string|null} */
const text = (value) => (typeof value === "string" && value.trim() !== "" ? value.trim() : null);

/** @param {unknown} value @returns {string|null} */
const color = (value) => (typeof value === "string" && /^#[0-9A-Fa-f]{6}$/.test(value) ? value : null);

/** @param {unknown} value @returns {number} */
const count = (value) => Math.max(0, Number(value) || 0);

/** @param {unknown} value @returns {number|null} */
const optionalCount = (value) => (value === null || value === undefined || !Number.isFinite(Number(value)) ? null : count(value));

/** @param {unknown} path @returns {Position[]} */
function toPath(path) {
  if (!Array.isArray(path)) return [];
  return path
    .map((point) => ({ lat: Number(point?.[0]), lng: Number(point?.[1]) }))
    .filter(({ lat, lng }) => Number.isFinite(lat) && Number.isFinite(lng));
}

/** @param {RouteSectionDto} dto @returns {RouteSection|null} */
export function toRouteSection(dto) {
  const type = dto?.type;
  if (!SECTION_TYPES.includes(type)) return null;
  return {
    type,
    duration: count(dto.durationSeconds),
    distance: optionalCount(dto.distanceMeters),
    mode: TRANSIT_MODES.includes(/** @type {TransitMode} */ (dto.mode)) ? dto.mode : null,
    line: text(dto.line),
    color: color(dto.color),
    textColor: color(dto.textColor),
    direction: text(dto.direction),
    from: text(dto.from),
    to: text(dto.to),
    stopCount: count(dto.stopCount),
    path: toPath(dto.path),
  };
}

/** @param {RouteDto} dto @returns {Route} */
export function toRoute(dto) {
  if (!dto || !TRAVEL_MODES.includes(dto.mode) || !Array.isArray(dto.sections)) throw new TypeError("Invalid route response");
  return {
    mode: dto.mode,
    duration: count(dto.durationSeconds),
    distance: optionalCount(dto.distanceMeters),
    departureAt: new Date(dto.departureAt),
    arrivalAt: new Date(dto.arrivalAt),
    transfers: count(dto.transfers),
    sections: dto.sections.map(toRouteSection).filter((section) => section !== null),
  };
}
