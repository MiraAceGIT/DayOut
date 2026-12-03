import { api } from "../../core/api.js";
import { toEventPath } from "../event/eventRequestMapper.js";
import { toTransitStops } from "./transitStopMapper.js";

/** @typedef {import("./transitStopMapper.js").TransitStop} TransitStop */

/** @param {number|string} eventId @param {{ signal?: AbortSignal }} [options] @returns {Promise<TransitStop[]>} */
export async function fetchTransitStops(eventId, { signal } = {}) {
  return toTransitStops(await api.get(`${toEventPath(eventId)}/transit-stops`, { signal }));
}
