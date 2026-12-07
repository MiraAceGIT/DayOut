/** @typedef {import("./legalDto.js").LegalPageDto} LegalPageDto */

/**
 * @typedef {object} LegalPage
 * @property {string} slug
 * @property {string} title
 * @property {string} content
 * @property {Date} updatedAt
 */

/**
 * @param {LegalPageDto} dto
 * @returns {LegalPage}
 */
export function toLegalPage(dto) {
  return {
    slug: String(dto.slug ?? ""),
    title: String(dto.title ?? ""),
    content: String(dto.content ?? ""),
    updatedAt: new Date(dto.updatedAt),
  };
}

/**
 * @param {LegalPage} page
 * @returns {LegalPageDto}
 */
export function toLegalDto(page) {
  return {
    slug: page.slug,
    title: page.title,
    content: page.content,
    updatedAt: page.updatedAt.toISOString(),
  };
}
