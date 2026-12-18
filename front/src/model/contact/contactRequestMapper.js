import { toPageQuery } from "../common/pageQueryMapper.js";

/**
 * Query string de `GET /v1/admin/contact-messages` : fenetre lue dans l'adresse (`?offset=`), ordre fixe cote API.
 * @param {URLSearchParams} params @param {number} limit @returns {URLSearchParams}
 */
export function toContactMessagesQuery(params, limit) {
  const offset = params.get("offset")?.trim();
  return toPageQuery({ limit, offset: offset ? Number(offset) : 0 });
}
