import { api } from "../../core/api.js";
import { toLoginCreateDto, toSession, toVerificationLink } from "./sessionMapper.js";

/** @typedef {import("./sessionMapper.js").Session} Session */
/** @typedef {import("./login.js").LoginValues} LoginValues */

/** Chargee avant chaque page : courte, pour ne pas bloquer l'affichage si l'API ne repond pas. */
const CURRENT_SESSION_TIMEOUT_MS = 3000;

/**
 * GET /v1/sessions/current : la session du cookie, ou null pour un visiteur (jamais 401).
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<Session|null>}
 */
export async function fetchCurrentSession({ signal } = {}) {
  return toSession(await api.get("/sessions/current", { signal, timeout: CURRENT_SESSION_TIMEOUT_MS }));
}

/**
 * POST /v1/sessions : le navigateur garde le cookie de session. 401, 403, 422 et 429 arrivent en ApiError.
 * @param {LoginValues} values
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<Session>}
 */
export async function signIn(values, { signal } = {}) {
  const session = toSession(await api.post("/sessions", toLoginCreateDto(values), { signal }));
  if (!session) throw new TypeError("Invalid session response");
  return session;
}

/** DELETE /v1/sessions/current (X-CSRF-Token ajoute par api.js). */
export async function signOut() {
  await api.del("/sessions/current");
}

/**
 * POST /v1/verification-links : nouveau lien de confirmation, avec le mot de passe saisi.
 * @param {LoginValues} values
 * @param {{ signal?: AbortSignal }} [options]
 */
export async function requestVerificationLink(values, { signal } = {}) {
  return toVerificationLink(await api.post("/verification-links", toLoginCreateDto(values), { signal }));
}
