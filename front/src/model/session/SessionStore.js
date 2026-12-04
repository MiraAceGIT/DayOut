/** @typedef {import("./sessionMapper.js").Session} Session */
/** @typedef {import("./sessionMapper.js").SessionUser} SessionUser */

/** Utilisateur connecte, partage par le header, la garde des pages et le client API (jeton CSRF). */
export class SessionStore {
  constructor() {
    /** @type {Session|null} */
    this.session = null;
    /** @type {Set<(user: SessionUser|null) => void>} */
    this.listeners = new Set();
  }

  /** @returns {SessionUser|null} */
  get user() {
    return this.session?.user ?? null;
  }

  /** @returns {string|null} */
  get csrfToken() {
    return this.session?.csrfToken || null;
  }

  /** @param {Session|null} session */
  set(session) {
    this.session = session;
    for (const listener of this.listeners) listener(this.user);
  }

  clear() {
    if (this.session !== null) this.set(null);
  }

  /** @param {(user: SessionUser|null) => void} listener @returns {() => void} */
  subscribe(listener) {
    this.listeners.add(listener);
    return () => this.listeners.delete(listener);
  }
}

/** Session de l'onglet, unique : chargee au demarrage, mise a jour par la connexion et la deconnexion. */
export const currentSession = new SessionStore();
