import { api } from "../../core/api.js";
import { toLegalPage } from "./legalMapper.js";

/** @typedef {import("./legalDto.js").LegalPageDto} LegalPageDto */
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
