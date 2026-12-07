import { api } from "../../core/api.js";
import { toFaqEntries, toFaqEntry } from "./faqMapper.js";

/** @typedef {import("./faqMapper.js").FaqEntry} FaqEntry */
/** @typedef {{ question: string, answer: string, sortOrder: number, active: boolean }} FaqInput */

/** Back-office : toutes les questions, masquees comprises, dans l'ordre d'affichage. @param {{ signal?: AbortSignal }} [options] */
export async function fetchAllFaq({ signal } = {}) {
  const list = await api.get("/admin/faq", { signal });
  if (!Array.isArray(list?.items)) throw new TypeError("Invalid FAQ response");
  return toFaqEntries(list.items);
}

/** Creation si `id` est null, sinon modification. @param {string|null} id @param {Partial<FaqInput>} input @returns {Promise<FaqEntry>} */
export async function saveFaq(id, input) {
  return toFaqEntry(id === null ? await api.post("/faq", input) : await api.patch(`/faq/${encodeURIComponent(id)}`, input));
}

/** @param {string} id */
export function deleteFaq(id) {
  return api.del(`/faq/${encodeURIComponent(id)}`);
}
