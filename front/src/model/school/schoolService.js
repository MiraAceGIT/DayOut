import { api } from "../../core/api.js";
import { toSchools } from "./schoolMapper.js";

/** @typedef {import("./schoolMapper.js").School} School */

/**
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<School[]>}
 */
export async function fetchSchools({ signal } = {}) {
  const schools = await api.get("/schools", { signal });
  if (!Array.isArray(schools)) throw new TypeError("Invalid schools response");
  return toSchools(schools);
}
