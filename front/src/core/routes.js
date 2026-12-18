import { FRONT_ROOT, frontUrl } from "./config.js";

export const LOGIN_PATH = "login";
export const WELCOME_PATH = "welcome";

// `next` est verifie a l'arrivee (safeNext) : la connexion ne renvoie jamais vers un autre site.
export function loginUrl(next = location.pathname + location.search + location.hash) {
  const url = frontUrl(LOGIN_PATH);
  url.searchParams.set("next", next);
  return url.href;
}

// Landing page pour les visiteurs non connectes.
export function welcomeUrl() {
  return frontUrl(WELCOME_PATH).href;
}

/**
 * Retour apres connexion (`?next=`) : un chemin de l'app seulement, sinon `fallback`. Refuse un autre site
 * (`//evil.fr`, `https://autre.fr`, `/\evil.fr`) et tout autre schema (`javascript:`) : pas de redirection ouverte.
 * @param {string|null} next
 * @param {string} origin
 * @param {string} fallback
 * @returns {string}
 */
export function safeNext(next, origin, fallback) {
  if (typeof next !== "string" || !/^\/(?![/\\])/.test(next)) return fallback;
  try {
    const url = new URL(next, origin);
    return url.origin === origin ? url.href : fallback;
  } catch {
    return fallback;
  }
}

/** @param {string} path */
export function routeUrl(path) {
  return frontUrl(path.slice(1)).href;
}

/** @param {string|number} id @param {string} [path] page de l'app qui reçoit `?id=` */
export function detailUrl(id, path = "/event") {
  const url = frontUrl(path.slice(1));
  url.searchParams.set("id", String(id));
  return url.href;
}

export function currentRoute(pathname = location.pathname) {
  const base = FRONT_ROOT.pathname;
  const rest = pathname.startsWith(base) ? pathname.slice(base.length) : pathname.slice(1);
  return `/${rest.replace(/^index\.html$/, "").replace(/\/+$/, "")}`;
}
