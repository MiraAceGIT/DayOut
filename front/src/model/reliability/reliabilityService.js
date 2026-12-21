import { api } from "../../core/api.js";
import { toAdminReliability, toMyReliability } from "./reliabilityMapper.js";

/** @typedef {import("./reliability.js").MyReliability} MyReliability */
/** @typedef {import("./reliability.js").AdminReliability} AdminReliability */

/**
 * Mon niveau de fiabilite (recalcule par l'API a chaque lecture).
 * @param {{ signal?: AbortSignal }} [options] @returns {Promise<MyReliability>}
 */
export async function fetchMyReliability({ signal } = {}) {
  return toMyReliability(await api.get("/me/reliability", { signal }));
}

/** @param {string} userId */
function absencesPath(userId) {
  return `/admin/users/${encodeURIComponent(userId)}/absences`;
}

/**
 * Back-office : score, niveau, pause et absences d'un membre.
 * @param {string} userId @param {{ signal?: AbortSignal }} [options] @returns {Promise<AdminReliability>}
 */
export async function fetchUserReliability(userId, { signal } = {}) {
  return toAdminReliability(await api.get(absencesPath(userId), { signal }));
}

/**
 * Back-office : corrige une absence avec un motif court (aucun justificatif envoye).
 * @param {string} userId @param {string} registrationId @param {string} reason @returns {Promise<AdminReliability>}
 */
export async function correctAbsence(userId, registrationId, reason) {
  return toAdminReliability(await api.post(`${absencesPath(userId)}/${encodeURIComponent(registrationId)}/correction`, { reason }));
}
