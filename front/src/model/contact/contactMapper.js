/** @typedef {import("./contactDto.js").ContactSubject} ContactSubject */
/** @typedef {import("./contactDto.js").ContactMessageCreateDto} ContactMessageCreateDto */
/** @typedef {import("./contactDto.js").ContactMessageDto} ContactMessageDto */
/** @typedef {import("./contactDto.js").ContactMessagePageDto} ContactMessagePageDto */
/** @typedef {import("./contact.js").ContactValues} ContactValues */

/**
 * @typedef {object} ContactMessage
 * @property {string} id
 * @property {string} name
 * @property {string} email
 * @property {ContactSubject} subject
 * @property {string} message
 * @property {boolean} handled
 * @property {string|null} handledAt
 * @property {string} createdAt
 */

/** @typedef {{ items: ContactMessage[], limit: number, offset: number, hasMore: boolean, total: number }} ContactMessagePage */

/** Saisie deja validee (validateContact) : le sujet est une valeur de la liste. @param {ContactValues} values @returns {ContactMessageCreateDto} */
export function toContactMessageCreateDto(values) {
  return {
    name: values.name.trim(),
    email: values.email.trim(),
    subject: /** @type {ContactSubject} */ (values.subject),
    message: values.message.trim(),
    website: values.website,
  };
}

/** @param {ContactMessageDto} dto @returns {ContactMessage} */
export function toContactMessage(dto) {
  return {
    id: dto.id,
    name: dto.name,
    email: dto.email,
    subject: dto.subject,
    message: dto.message,
    handled: dto.handled,
    handledAt: dto.handledAt,
    createdAt: dto.createdAt,
  };
}

/** @param {ContactMessagePageDto} page @returns {ContactMessagePage} */
export function toContactMessagePage(page) {
  if (!Array.isArray(page?.items)) throw new TypeError("Invalid contact messages response");
  return { items: page.items.map(toContactMessage), limit: page.limit, offset: page.offset, hasMore: page.hasMore, total: page.total };
}
