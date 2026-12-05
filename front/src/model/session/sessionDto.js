// Miroir de back/src/Model/Session (LoginDto, SessionDto, SessionUserDto) et Model/User/VerificationLinkDto.

/**
 * Corps de POST /v1/sessions et de POST /v1/verification-links.
 * @typedef {object} LoginCreateDto
 * @property {string} email
 * @property {string} password
 */

/**
 * Ecole de l'utilisateur pour la session.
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
 * Reponse de POST /v1/sessions et GET /v1/sessions/current (null pour un visiteur). Le jeton de session reste dans le
 * cookie httpOnly : il n'est jamais lisible ici.
 * @typedef {object} SessionDto
 * @property {SessionUserDto} user
 * @property {string} csrfToken        - a renvoyer en X-CSRF-Token sur les ecritures
 * @property {string} expiresAt
 */

/**
 * Reponse de POST /v1/verification-links.
 * @typedef {object} VerificationLinkDto
 * @property {string|null} demoConfirmationUrl  - mode demo du back seulement
 */

export {};
