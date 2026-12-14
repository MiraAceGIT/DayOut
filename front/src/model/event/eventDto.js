/** @typedef {import("../category/categoryDto.js").CategoryDto} CategoryDto */
/** @typedef {import("../creator/creatorDto.js").CreatorDto} CreatorDto */

/**
 * @typedef {object} PriceDto
 * @property {string} amount
 * @property {string} currency
 */

/**
 * Ecole a laquelle l'evenement est reserve (schema EventSchool).
 * @typedef {object} EventSchoolDto
 * @property {string} id
 * @property {string} shortName
 */

/**
* @typedef {object} EventDto
 * @property {string} id
 * @property {string} title
 * @property {string} slug
 * @property {string} description
 * @property {string|null} coverImageUrl
 * @property {string} startAt
 * @property {string} endAt
 * @property {string|null} venueName
 * @property {string|null} addressLine
 * @property {string|null} city
 * @property {string|null} postalCode
 * @property {number|null} latitude
 * @property {number|null} longitude
 * @property {number|null} capacity
 * @property {number} registeredCount
 * @property {boolean} isPaid
 * @property {PriceDto} price
 * @property {string|null} externalTicketUrl
 * @property {EventSchoolDto|null} schoolRestricted
 * @property {boolean} isOutdoor
 * @property {"draft"|"published"|"cancelled"|"archived"} status
 * @property {CategoryDto[]} categories
 * @property {CreatorDto} creator
 * @property {number} [ticketClicksCount]
 * @property {number} [participationsEstimees]
 */

/**
 * @typedef {object} EventPageDto
 * @property {EventDto[]} items
 * @property {number} limit
 * @property {number} offset
 * @property {boolean} hasMore
 * @property {number|null} total
 */

export {};
