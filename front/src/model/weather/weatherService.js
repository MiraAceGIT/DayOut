import { api } from "../../core/api.js";
import { toEventPath } from "../event/eventRequestMapper.js";
import { toWeather } from "./weatherMapper.js";

/** @typedef {import("./weatherMapper.js").Weather} Weather */

/**
 * Météo prévue d'un événement (le back interroge Open-Meteo et garde la réponse 1 h).
 * @param {string} eventId
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<Weather>}
 */
export async function fetchWeather(eventId, { signal } = {}) {
  return toWeather(await api.get(`${toEventPath(eventId)}/weather`, { signal }));
}
