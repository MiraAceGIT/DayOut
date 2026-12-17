/** @typedef {"participant" | "creator" | "admin"} Role */

/**
 * "user" : tout compte connecte ; "member" : participant ou createur ; "creator", "admin" : ce role seulement.
 * L'admin administre : il n'a ni planning, ni inscriptions, ni evenements a lui.
 * @typedef {"user" | "member" | "creator" | "admin"} Access
 */

/** @typedef {"allow" | "login" | "forbidden"} AccessDecision */

/**
 * Visiteur sur une page protegee -> connexion ; role insuffisant -> page 403.
 * @param {Access|undefined} access
 * @param {{ role: string } | null} user
 * @returns {AccessDecision}
 */
export function accessDecision(access, user) {
  if (!access) return "allow";
  if (!user) return "login";
  if (access === "user") return "allow";
  if (access === "member") return user.role === "participant" || user.role === "creator" ? "allow" : "forbidden";
  return access === user.role ? "allow" : "forbidden";
}
