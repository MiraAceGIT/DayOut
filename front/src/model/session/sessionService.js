import { api } from "../../core/api.js";
import { toLoginCreateDto, toSession, toVerificationLink } from "./sessionMapper.js";

/** @typedef {import("./sessionMapper.js").Session} Session */
/** @typedef {import("./login.js").LoginValues} LoginValues */

/** Chargee avant chaque page : courte, pour ne pas bloquer l'affichage si l'API ne repond pas. */
const CURRENT_SESSION_TIMEOUT_MS = 3000;

/**
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<Session|null>}
 */
export async function fetchCurrentSession({ signal } = {}) {
  return toSession(await api.get("/sessions/current", { signal, timeout: CURRENT_SESSION_TIMEOUT_MS }));
}

/**
 * @param {LoginValues} values
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<Session>}
 */
export async function signIn(values, { signal } = {}) {
  const session = toSession(await api.post("/sessions", toLoginCreateDto(values), { signal }));
  if (!session) throw new TypeError("Invalid session response");
  return session;
}

export async function signOut() {
  await api.del("/sessions/current");
}

/**
 * @param {LoginValues} values
 * @param {{ signal?: AbortSignal }} [options]
 */
export async function requestVerificationLink(values, { signal } = {}) {
  return toVerificationLink(await api.post("/verification-links", toLoginCreateDto(values), { signal }));
}
