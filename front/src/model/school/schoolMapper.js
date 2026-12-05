/** @typedef {import("./schoolDto.js").SchoolDto} SchoolDto */

/**
 * @typedef {object} School
 * @property {string} id
 * @property {string} name
 * @property {string|null} shortName
 * @property {string} emailDomain
 * @property {string|null} city
 * @property {{ lat: number, lng: number } | null} position
 */

/** @param {unknown} lat @param {unknown} lng */
const toPosition = (lat, lng) => (typeof lat === "number" && typeof lng === "number" ? { lat, lng } : null);

/** @param {SchoolDto} dto @returns {School} */
export function toSchool(dto) {
  return {
    id: dto.id,
    name: String(dto.name ?? ""),
    shortName: dto.shortName ?? null,
    emailDomain: String(dto.emailDomain ?? "").toLowerCase(),
    city: dto.city ?? null,
    position: toPosition(dto.latitude, dto.longitude),
  };
}

/** @param {SchoolDto[]} dtos @returns {School[]} */
export function toSchools(dtos) {
  return dtos.map(toSchool);
}
