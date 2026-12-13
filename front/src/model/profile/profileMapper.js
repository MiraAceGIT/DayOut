import { normalizeEmail } from "../user/registration.js";

/** @typedef {import("./profileDto.js").ProfileDto} ProfileDto */
/** @typedef {import("./profileDto.js").ProfileUpdateDto} ProfileUpdateDto */
/** @typedef {import("./profileDto.js").PasswordChangeDto} PasswordChangeDto */
/** @typedef {import("./profileDto.js").EmailChangeDto} EmailChangeDto */
/** @typedef {import("./profileDto.js").CreatorRequestCreateDto} CreatorRequestCreateDto */
/** @typedef {import("./profile.js").ProfileValues} ProfileValues */
/** @typedef {import("./profile.js").PasswordValues} PasswordValues */
/** @typedef {import("./profile.js").EmailChangeValues} EmailChangeValues */
/** @typedef {import("./profile.js").CreatorRequestValues} CreatorRequestValues */

/**
 * @typedef {object} Profile
 * @property {string} id
 * @property {string} firstName
 * @property {string} lastName
 * @property {string} email
 * @property {string|null} avatarUrl
 * @property {string|null} pendingEmail
 * @property {string} role
 * @property {string} creatorStatus
 * @property {{ id: string, name: string } | null} school
 * @property {string[]} interests
 * @property {number} searchRadiusKm
 */

/** @param {ProfileDto} dto @returns {Profile} */
export function toProfile(dto) {
  return {
    id: String(dto.id),
    firstName: String(dto.firstName ?? ""),
    lastName: String(dto.lastName ?? ""),
    email: String(dto.email ?? ""),
    avatarUrl: typeof dto.avatarUrl === "string" ? dto.avatarUrl : null,
    pendingEmail: typeof dto.pendingEmail === "string" ? dto.pendingEmail : null,
    role: String(dto.role ?? "participant"),
    creatorStatus: String(dto.creatorStatus ?? "none"),
    school: dto.school ? { id: String(dto.school.id), name: String(dto.school.name) } : null,
    interests: Array.isArray(dto.interests) ? dto.interests.map(String) : [],
    searchRadiusKm: Number(dto.searchRadiusKm),
  };
}

/** @param {ProfileValues} values @returns {ProfileUpdateDto} */
export function toProfileUpdateDto(values) {
  return {
    firstName: values.firstName.trim(),
    lastName: values.lastName.trim(),
    interests: [...new Set(values.interests)],
    searchRadiusKm: values.searchRadiusKm,
  };
}

/** @param {PasswordValues} values @returns {PasswordChangeDto} */
export function toPasswordChangeDto(values) {
  return { currentPassword: values.currentPassword, newPassword: values.newPassword };
}

/** @param {EmailChangeValues} values @returns {{ email: string, currentPassword: string }} */
export function toEmailChangeCreateDto(values) {
  return { email: normalizeEmail(values.email), currentPassword: values.currentPassword };
}

/** @param {EmailChangeDto} dto @returns {EmailChangeDto} */
export function toEmailChange(dto) {
  return {
    pendingEmail: String(dto?.pendingEmail ?? ""),
    demoConfirmationUrl: typeof dto?.demoConfirmationUrl === "string" ? dto.demoConfirmationUrl : null,
  };
}

/** @param {CreatorRequestValues} values @returns {CreatorRequestCreateDto} */
export function toCreatorRequestCreateDto(values) {
  return values.individual ? { individual: true } : { organizationName: values.organizationName.trim() };
}
