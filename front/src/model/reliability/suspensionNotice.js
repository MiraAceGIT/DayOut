/**
 * Fenetre de suspension (D14) montree en arrivant sur la page qui suit la connexion : la page de connexion note la fin
 * de la suspension, la page suivante (chargement complet) la lit une seule fois. sessionStorage : propre a l'onglet ;
 * s'il est indisponible, pas de fenetre, la connexion marche quand meme.
 */
const KEY = "dayout.suspendedUntil";

/** @param {Date} until @param {Pick<Storage, "setItem">} [storage] */
export function rememberSuspension(until, storage = globalThis.sessionStorage) {
  try {
    storage.setItem(KEY, until.toISOString());
  } catch {
    // stockage indisponible (navigation privee stricte) : pas de fenetre
  }
}

/** Lit puis efface la fin de suspension notee a la connexion. @param {Pick<Storage, "getItem" | "removeItem">} [storage] @returns {Date|null} */
export function takeSuspension(storage = globalThis.sessionStorage) {
  try {
    const value = storage.getItem(KEY);
    if (value === null) return null;
    storage.removeItem(KEY);
    const until = new Date(value);
    return Number.isNaN(until.getTime()) ? null : until;
  } catch {
    return null;
  }
}
