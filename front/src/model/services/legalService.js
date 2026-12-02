import { api } from "../../core/api.js";
import { toLegalPage, toLegalPageUpdateDto } from "../mappers/legal/legalMapper.js";

/** @typedef {import("../domain/legalPage.js").LegalType} LegalType */
/** @typedef {import("../mappers/legal/legalMapper.js").LegalPage} LegalPage */
/** @typedef {import("../dto/legalDto.js").LegalPageDto} LegalPageDto */

const FIELDS = new Set(["title", "body_md"]);

/** @param {LegalType} type @param {{ signal?: AbortSignal }} [options] @returns {Promise<LegalPage>} */
export async function fetchLegalPage(type, { signal } = {}) {
  /** @type {LegalPageDto} */
  const dto = await api.get(`/legal/${encodeURIComponent(type)}`, { signal });
  return toLegalPage(dto);
}

/**
 * Enregistre le titre et le texte ; la reponse porte la nouvelle date de mise a jour.
 * @param {LegalType} type
 * @param {{ title: string, bodyMd: string }} values
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<LegalPage>}
 */
export async function updateLegalPage(type, values, { signal } = {}) {
  /** @type {LegalPageDto} */
  const dto = await api.patch(`/legal/${encodeURIComponent(type)}`, toLegalPageUpdateDto(values), { signal });
  return toLegalPage(dto);
}

/**
 * Champs du formulaire refuses par une 422 du back.
 * @param {import("../../core/api.js").ApiError} error
 * @returns {string[]}
 */
export function rejectedLegalFields(error) {
  return Object.keys(error.details ?? {}).filter((field) => FIELDS.has(field));
}
