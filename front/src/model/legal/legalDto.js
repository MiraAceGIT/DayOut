/**
 * @typedef {object} LegalPageDto
 * @property {string} slug
 * @property {string} title
 * @property {string} content
 * @property {string} updatedAt
 */

/**
 * Corps de PATCH /legal/{slug} (back-office) : seuls les champs envoyes changent.
 * @typedef {object} LegalUpdateDto
 * @property {string} [title]
 * @property {string} [content]
 */

export {};
