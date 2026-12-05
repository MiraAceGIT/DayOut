/**
 * @typedef {object} FaqDto
 * @property {string} id
 * @property {string} question
 * @property {string} answer
 * @property {number} sortOrder
 * @property {boolean} active
 */

/**
 * @typedef {object} FaqPageDto
 * @property {FaqDto[]} items
 * @property {number} limit
 * @property {number} offset
 * @property {boolean} hasMore
 * @property {number} total
 */

export {};
