/** @typedef {import("./categoryDto.js").CategoryDto} CategoryDto */
/** @typedef {import("./creatorDto.js").CreatorDto} CreatorDto */

/**
 * @typedef {object} PriceDto
 * @property {string} amount     "15.00"
 * @property {string} currency   "EUR"
 */

/**
 * @typedef {object} EventDto
 * @property {number} id
 * @property {string} title
 * @property {string} slug
 * @property {string} description
 * @property {string|null} coverImageUrl
 * @property {string} startAt             ISO 8601 UTC
 * @property {string} endAt               ISO 8601 UTC
 * @property {string|null} venueName
 * @property {string|null} addressLine
 * @property {string|null} city
 * @property {string|null} postalCode
 * @property {number|null} latitude
 * @property {number|null} longitude
 * @property {number|null} capacity       null = illimitee
 * @property {number} registeredCount
 * @property {boolean} isPaid
 * @property {PriceDto} price            montant en chaine decimale, jamais un flottant (ADR 0002)
 * @property {string|null} externalTicketUrl
 * @property {boolean} schoolRestricted
 * @property {"draft"|"published"|"cancelled"|"archived"} status
 * @property {CategoryDto[]} categories
 * @property {CreatorDto} creator
 */

/**
 * Reponse de GET /v1/events (EventController::index).
 * @typedef {object} EventPageDto
 * @property {EventDto[]} items
 * @property {number} limit
 * @property {number} offset
 * @property {boolean} hasMore
 * @property {number|null} total
 */

export {};
