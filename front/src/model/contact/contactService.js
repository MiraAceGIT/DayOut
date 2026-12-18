import { api } from "../../core/api.js";
import { toContactMessageCreateDto } from "./contactMapper.js";

/** @typedef {import("./contact.js").ContactValues} ContactValues */
/** @typedef {import("./contactDto.js").ContactReceiptDto} ContactReceiptDto */

/** @param {ContactValues} values @param {{ signal?: AbortSignal }} [options] @returns {Promise<ContactReceiptDto>} */
export function sendContactMessage(values, { signal } = {}) {
  return api.post("/contact-messages", toContactMessageCreateDto(values), { signal });
}
