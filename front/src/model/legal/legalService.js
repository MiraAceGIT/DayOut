import { api } from "../../core/api.js";
import { toLegalPage } from "./legalMapper.js";

/** @typedef {import("./legalDto.js").LegalPageDto} LegalPageDto */
/** @typedef {import("./legalDto.js").LegalUpdateDto} LegalUpdateDto */
/** @typedef {import("./legalMapper.js").LegalPage} LegalPage */

/**
 * @param {string} slug
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<LegalPage>}
 */
export async function fetchLegalPage(slug, { signal } = {}) {
  /** @type {LegalPageDto} */
  const dto = await api.get(`/legal/${encodeURIComponent(slug)}`, { signal });
  return toLegalPage(dto);
}

/**
 * Back-office (admin) : enregistre le titre et le contenu, renvoie la page avec sa nouvelle date.
 * @param {string} slug
 * @param {LegalUpdateDto} input
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<LegalPage>}
 */
export async function updateLegalPage(slug, input, { signal } = {}) {
  /** @type {LegalPageDto} */
  const dto = await api.patch(`/legal/${encodeURIComponent(slug)}`, input, { signal });
  return toLegalPage(dto);
}
