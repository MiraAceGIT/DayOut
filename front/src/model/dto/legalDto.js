// Miroir de back/src/Model/Dto/Legal/LegalPageDto.php et LegalPageUpdateDto.php.

/**
 * Reponse de GET et PATCH /legal/{type}.
 * @typedef {object} LegalPageDto
 * @property {"cgu"|"mentions"} type
 * @property {string} title
 * @property {string} body_md
 * @property {string} updated_at
 */

/**
 * Corps de PATCH /legal/{type} (LegalController::update).
 * @typedef {object} LegalPageUpdateDto
 * @property {string} title
 * @property {string} body_md
 */

export {};
