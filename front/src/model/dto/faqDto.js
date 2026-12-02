// Miroir de back/src/Model/Dto/Faq/FaqDto.php.

/**
 * @typedef {object} FaqDto
 * @property {number} id
 * @property {string} question
 * @property {string} answer
 * @property {number} sortOrder
 * @property {boolean} active
 */

/**
 * Reponse de GET /v1/faq (FaqController::findMany).
 * @typedef {object} FaqPageDto
 * @property {FaqDto[]} items
 * @property {number} limit
 * @property {number} offset
 * @property {boolean} hasMore
 * @property {number} total
 */

export {};
