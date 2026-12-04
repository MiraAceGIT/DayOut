import { normalizeEmail } from "../user/registration.js";

/** @typedef {import("./sessionDto.js").SessionDto} SessionDto */
/** @typedef {import("./sessionDto.js").VerificationLinkDto} VerificationLinkDto */
/** @typedef {import("./sessionDto.js").LoginCreateDto} LoginCreateDto */
/** @typedef {import("./access.js").Role} Role */
/** @typedef {import("./login.js").LoginValues} LoginValues */

/**
 * Ecole de l'utilisateur connecte.
 * @typedef {object} SessionSchool
 * @property {number} id
 * @property {string} shortName
 * @property {{ lat: number, lng: number } | null} position
 */

/**
 * @typedef {object} SessionUser
 * @property {string} id
 * @property {string} firstName
 * @property {Role} role
 * @property {string} creatorStatus
 * @property {SessionSchool | null} school
 */

/**
 * @typedef {object} Session
 * @property {SessionUser} user
 * @property {string} csrfToken
 * @property {string} expiresAt
 */

const ROLES = new Set(["participant", "creator", "admin"]);

/**
 * Transforme le DTO ecole en objet front avec position.
 * @param {import("./sessionDto.js").SessionSchoolDto|null|undefined} schoolDto
 * @returns {SessionSchool|null}
 */
function toSessionSchool(schoolDto) {
  if (!schoolDto || typeof schoolDto !== "object") return null;
  const hasPosition = typeof schoolDto.latitude === "number" && typeof schoolDto.longitude === "number";
  return {
    id: Number(schoolDto.id),
    shortName: String(schoolDto.shortName ?? ""),
    position: hasPosition ? { lat: /** @type {number} */ (schoolDto.latitude), lng: /** @type {number} */ (schoolDto.longitude) } : null,
  };
}

/** @param {SessionDto|null|undefined} dto @returns {Session|null} */
export function toSession(dto) {
  if (!dto || typeof dto !== "object" || !dto.user) return null;
  const role = String(dto.user.role ?? "");
  return {
    user: {
      id: String(dto.user.id ?? ""),
      firstName: String(dto.user.firstName ?? ""),
      // Role inconnu : traite comme le moins de droits.
      role: /** @type {Role} */ (ROLES.has(role) ? role : "participant"),
      creatorStatus: String(dto.user.creatorStatus ?? "none"),
      school: toSessionSchool(dto.user.school),
    },
    csrfToken: String(dto.csrfToken ?? ""),
    expiresAt: String(dto.expiresAt ?? ""),
  };
}

/** @param {VerificationLinkDto} dto @returns {{ demoConfirmationUrl: string|null }} */
export function toVerificationLink(dto) {
  return { demoConfirmationUrl: typeof dto?.demoConfirmationUrl === "string" ? dto.demoConfirmationUrl : null };
}

/** Saisie du formulaire de connexion -> corps de POST /v1/sessions (et /v1/verification-links). @param {LoginValues} values @returns {LoginCreateDto} */
export function toLoginCreateDto(values) {
  return { email: normalizeEmail(values.email), password: values.password };
}
