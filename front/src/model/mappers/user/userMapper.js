/** @typedef {import("../../dto/userDto.js").RegisteredUserDto} RegisteredUserDto */
/** @typedef {import("../../dto/userDto.js").EmailVerificationDto} EmailVerificationDto */

/**
 * @typedef {object} RegisteredUser
 * @property {string} email
 * @property {string} firstName
 * @property {string} role
 * @property {string} creatorStatus
 * @property {boolean} emailVerified
 * @property {string|null} demoConfirmationUrl
 */

/**
 * @typedef {object} EmailVerification
 * @property {boolean} emailVerified
 * @property {boolean} creatorPending   - demande createur en attente d'un administrateur
 */

/** @param {RegisteredUserDto} dto @returns {RegisteredUser} */
export function toRegisteredUser(dto) {
  return {
    email: String(dto.email ?? ""),
    firstName: String(dto.firstName ?? ""),
    role: String(dto.role ?? ""),
    creatorStatus: String(dto.creatorStatus ?? "none"),
    emailVerified: dto.emailVerified === true,
    demoConfirmationUrl: typeof dto.demoConfirmationUrl === "string" ? dto.demoConfirmationUrl : null,
  };
}

/** @param {EmailVerificationDto} dto @returns {EmailVerification} */
export function toEmailVerification(dto) {
  return {
    emailVerified: dto.emailVerified === true,
    creatorPending: dto.creatorStatus === "pending",
  };
}
