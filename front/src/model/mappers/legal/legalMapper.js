/** @typedef {import("../../dto/legalDto.js").LegalPageDto} LegalPageDto */
/** @typedef {import("../../dto/legalDto.js").LegalPageUpdateDto} LegalPageUpdateDto */
/** @typedef {import("../../domain/legalPage.js").LegalType} LegalType */

/**
 * @typedef {object} LegalPage
 * @property {LegalType} type
 * @property {string} title
 * @property {string} bodyMd Markdown brut, jamais interprete comme du HTML
 * @property {string} updatedAt ISO 8601
 */

/** @param {LegalPageDto} dto @returns {LegalPage} */
export function toLegalPage(dto) {
  return {
    type: dto.type,
    title: String(dto.title ?? ""),
    bodyMd: String(dto.body_md ?? ""),
    updatedAt: String(dto.updated_at ?? ""),
  };
}

/** @param {{ title: string, bodyMd: string }} values @returns {LegalPageUpdateDto} */
export function toLegalPageUpdateDto({ title, bodyMd }) {
  return { title, body_md: bodyMd };
}
