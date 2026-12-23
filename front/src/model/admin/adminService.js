import { api } from "../../core/api.js";

/** @typedef {"participant" | "creator" | "admin"} Role */

/**
 * @typedef {object} AdminUser
 * @property {string} id
 * @property {string} firstName
 * @property {string} lastName
 * @property {string} email
 * @property {string|null} schoolName
 * @property {Role} role
 * @property {boolean} suspended
 * @property {string} createdAt
 * @property {number} reliabilityScore score de fiabilite enregistre (D14)
 * @property {import("../reliability/reliabilityDto.js").ReliabilityLevelDto} reliabilityLevel
 */

/** @typedef {{ items: AdminUser[], limit: number, offset: number, hasMore: boolean, total: number }} AdminUserPage */
/** @typedef {{ usersByRole: Record<Role, number>, events: number, pendingReports: number }} AdminStats */

export const ADMIN_PAGE_SIZE = 20;

const FILTERS = ["q", "role", "schoolId", "offset"];

/** @param {{ signal?: AbortSignal }} [options] @returns {Promise<AdminStats>} */
export function fetchAdminStats({ signal } = {}) {
  return api.get("/admin/stats", { signal });
}

/**
 * Filtres vides ignores ; l'API valide le reste.
 * @param {URLSearchParams} filters @param {{ signal?: AbortSignal }} [options] @returns {Promise<AdminUserPage>}
 */
export async function fetchAdminUsers(filters, { signal } = {}) {
  const query = new URLSearchParams({ limit: String(ADMIN_PAGE_SIZE) });
  for (const name of FILTERS) {
    const value = filters.get(name)?.trim();
    if (value) query.set(name, value);
  }
  const page = await api.get(`/admin/users?${query}`, { signal });
  if (!Array.isArray(page?.items)) throw new TypeError("Invalid admin users response");
  return page;
}

/** @param {string} id @param {{ role?: Role, suspended?: boolean }} changes @returns {Promise<AdminUser>} */
export function updateAdminUser(id, changes) {
  return api.patch(`/admin/users/${encodeURIComponent(id)}`, changes);
}

/** @param {string} id */
export function deleteAdminUser(id) {
  return api.del(`/admin/users/${encodeURIComponent(id)}`);
}
