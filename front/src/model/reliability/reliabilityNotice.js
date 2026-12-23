import { toMyReliability } from "./reliabilityMapper.js";

/** @typedef {import("./reliability.js").MyReliability} MyReliability */

/**
 * Fenetre de fiabilite (D14) montree en arrivant sur la page qui suit la connexion : la page de connexion note le
 * niveau, le score et la fin de suspension du membre, la page suivante (chargement complet) les lit une seule fois.
 * sessionStorage : propre a l'onglet ; s'il est indisponible, pas de fenetre, la connexion marche quand meme.
 */
const KEY = "dayout.loginReliability";

/** @param {MyReliability} reliability @param {Pick<Storage, "setItem">} [storage] */
export function rememberReliability({ level, score, pausedUntil }, storage = globalThis.sessionStorage) {
  try {
    storage.setItem(KEY, JSON.stringify({ level, score, pausedUntil: pausedUntil ? pausedUntil.toISOString() : null }));
  } catch {
    // stockage indisponible (navigation privee stricte) : pas de fenetre
  }
}

/**
 * Lit puis efface la fiabilite notee a la connexion ; null si rien n'est note ou si la valeur est illisible.
 * @param {Pick<Storage, "getItem" | "removeItem">} [storage] @returns {MyReliability|null}
 */
export function takeReliability(storage = globalThis.sessionStorage) {
  try {
    const value = storage.getItem(KEY);
    if (value === null) return null;
    storage.removeItem(KEY);
    const reliability = toMyReliability(JSON.parse(value));
    return reliability.pausedUntil && Number.isNaN(reliability.pausedUntil.getTime()) ? null : reliability;
  } catch {
    return null;
  }
}
