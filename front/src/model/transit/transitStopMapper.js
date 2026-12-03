/** @typedef {import("./transitStopDto.js").TransitStopDto} TransitStopDto */

/** @typedef {"metro"|"train"|"tram"|"bus"} TransitMode */

/**
 * @typedef {object} TransitStop
 * @property {string} name
 * @property {TransitMode} mode
 * @property {string[]} lines
 * @property {{ lat: number, lng: number }} position
 * @property {number} walkingDistanceMeters
 * @property {number} walkingMinutes
 */

export const TRANSIT_MODES = /** @type {const} */ (["metro", "train", "tram", "bus"]);

/** @param {TransitStopDto} dto @returns {TransitStop|null} */
export function toTransitStop(dto) {
  const stop = {
    name: String(dto?.name ?? "").trim(),
    mode: dto?.mode,
    lines: Array.isArray(dto?.lines) ? dto.lines.map(String) : [],
    position: { lat: Number(dto?.latitude), lng: Number(dto?.longitude) },
    walkingDistanceMeters: Math.max(0, Number(dto?.walkingDistanceMeters) || 0),
    walkingMinutes: Math.max(1, Number(dto?.walkingMinutes) || 1),
  };
  const valid = stop.name !== "" && TRANSIT_MODES.includes(stop.mode)
    && Number.isFinite(stop.position.lat) && Number.isFinite(stop.position.lng);
  return valid ? stop : null;
}

/** @param {unknown} dtos @returns {TransitStop[]} */
export function toTransitStops(dtos) {
  if (!Array.isArray(dtos)) throw new TypeError("Invalid transit stops response");
  return dtos.map(toTransitStop).filter((stop) => stop !== null);
}
