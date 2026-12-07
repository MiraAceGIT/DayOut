/**
 * @typedef {object} LoginCreateDto
 * @property {string} email
 * @property {string} password
 */

/**
 * @typedef {object} SessionSchoolDto
 * @property {string} id
 * @property {string} shortName
 * @property {number|null} latitude
 * @property {number|null} longitude
 */

/**
 * @typedef {object} SessionUserDto
 * @property {string} id               - identifiant public (UUID)
 * @property {string} firstName
 * @property {string} role             - participant | creator | admin
 * @property {string} creatorStatus    - none | pending | approved | rejected
 * @property {SessionSchoolDto|null} school
 */

/**
 * @typedef {object} SessionDto
 * @property {SessionUserDto} user
 * @property {string} csrfToken        - a renvoyer en X-CSRF-Token sur les ecritures
 * @property {string} expiresAt
 */

/**
 * @typedef {object} VerificationLinkDto
 * @property {string|null} demoConfirmationUrl  - mode demo du back seulement
 */

export {};
