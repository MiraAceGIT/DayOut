/** @typedef {"question" | "technical" | "report" | "partnership" | "other"} ContactSubject */

/**
 * @typedef {object} ContactMessageCreateDto
 * @property {string} name
 * @property {string} email
 * @property {ContactSubject} subject
 * @property {string} message
 * @property {string} website
 */

/**
 * @typedef {object} ContactReceiptDto
 * @property {string} name
 * @property {string} email
 * @property {ContactSubject} subject
 */

/**
 * @typedef {object} ContactMessageDto
 * @property {string} id
 * @property {string} name
 * @property {string} email
 * @property {ContactSubject} subject
 * @property {string} message
 * @property {boolean} handled
 * @property {string|null} handledAt
 * @property {string} createdAt
 */

/**
 * @typedef {object} ContactMessagePageDto
 * @property {ContactMessageDto[]} items
 * @property {number} limit
 * @property {number} offset
 * @property {boolean} hasMore
 * @property {number} total
 */

export {};
