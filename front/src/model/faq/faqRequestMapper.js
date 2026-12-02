import { toPageQuery } from "../common/pageQueryMapper.js";

/** @param {{ limit?: number, offset?: number }} [page] */
export function toFaqQuery(page = {}) {
  return toPageQuery(page);
}
