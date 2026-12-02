/** @typedef {"participant" | "creator" | "admin"} Role */

/**
 * Acces d'une page ou d'un lien : `user` = tout compte connecte, `creator` = createur ou admin, `admin` = admin seul.
 * @typedef {"user" | "creator" | "admin"} Access
 */

/** @typedef {"allow" | "login" | "forbidden"} AccessDecision */

/**
 * Visiteur sur une page protegee -> connexion ; role insuffisant -> page 403 ; un admin passe partout.
 * @param {Access|undefined} access
 * @param {{ role: string } | null} user
 * @returns {AccessDecision}
 */
export function accessDecision(access, user) {
  if (!access) return "allow";
  if (!user) return "login";
  if (access === "user" || user.role === "admin") return "allow";
  return access === user.role ? "allow" : "forbidden";
}
