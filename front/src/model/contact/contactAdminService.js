import { api } from "../../core/api.js";
import { toContactMessage, toContactMessagePage } from "./contactMapper.js";
import { toContactMessagesQuery } from "./contactRequestMapper.js";

/** @typedef {import("./contactMapper.js").ContactMessage} ContactMessage */
/** @typedef {import("./contactMapper.js").ContactMessagePage} ContactMessagePage */

export const CONTACT_PAGE_SIZE = 20;

/**
 * Back-office : non traites d'abord, puis les plus recents (ordre fixe de l'API).
 * @param {URLSearchParams} params `offset` de l'adresse @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<ContactMessagePage>}
 */
export async function fetchContactMessages(params, { signal } = {}) {
  const query = toContactMessagesQuery(params, CONTACT_PAGE_SIZE);
  return toContactMessagePage(await api.get(`/admin/contact-messages?${query}`, { signal }));
}

/** @param {string} id @param {{ signal?: AbortSignal }} [options] @returns {Promise<ContactMessage>} */
export async function fetchContactMessage(id, { signal } = {}) {
  return toContactMessage(await api.get(`/admin/contact-messages/${encodeURIComponent(id)}`, { signal }));
}

/** @param {string} id @param {{ signal?: AbortSignal }} [options] @returns {Promise<ContactMessage>} */
export async function markContactMessageHandled(id, { signal } = {}) {
  return toContactMessage(await api.patch(`/admin/contact-messages/${encodeURIComponent(id)}`, { handled: true }, { signal }));
}
