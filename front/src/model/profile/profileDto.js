/**
 * @typedef {object} ProfileSchoolDto
 * @property {string} id
 * @property {string} name
 * @property {string|null} shortName
 */

/**
 * @typedef {object} ProfileDto
 * @property {string} id
 * @property {string} firstName
 * @property {string} lastName
 * @property {string} email
 * @property {string|null} avatarUrl
 * @property {string|null} pendingEmail
 * @property {string} role
 * @property {string} creatorStatus
 * @property {ProfileSchoolDto|null} school
 * @property {string[]} interests
 * @property {number} searchRadiusKm
 */

/**
 * @typedef {object} ProfileUpdateDto
 * @property {string} firstName
 * @property {string} lastName
 * @property {string[]} interests
 * @property {number} searchRadiusKm
 */

/**
 * @typedef {object} PasswordChangeDto
 * @property {string} currentPassword
 * @property {string} newPassword
 */

/**
 * @typedef {object} EmailChangeDto
 * @property {string} pendingEmail
 * @property {string|null} demoConfirmationUrl
 */

/**
 * @typedef {{ organizationName: string } | { individual: true }} CreatorRequestCreateDto
 */

export {};
