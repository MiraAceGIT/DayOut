import { accessDecision } from "../../model/session/access.js";
import { fetchCurrentSession, signOut } from "../../model/session/sessionService.js";
import { currentSession } from "../../model/session/SessionStore.js";

/** @typedef {import("../../model/session/access.js").Access} Access */
/** @typedef {import("../../model/session/access.js").AccessDecision} AccessDecision */
/** @typedef {import("../../model/session/sessionMapper.js").SessionUser} SessionUser */

/**
 * Session de l'application, pour app/boot.js : chargee avant la premiere page, jeton CSRF pour le client API,
 * garde des routes, deconnexion. Seul controleur importe par app/ (regle de dependances du README).
 */
export class AppSessionController {
  /**
   * @param {{ store?: typeof currentSession, fetchSession?: typeof fetchCurrentSession, logout?: typeof signOut }} [options]
   */
  constructor({ store = currentSession, fetchSession = fetchCurrentSession, logout = signOut } = {}) {
    this.store = store;
    this.fetchSession = fetchSession;
    this.logout = logout;
  }

  /** API injoignable : la page s'affiche quand meme, en visiteur (une page protegee renverra vers la connexion). */
  async load() {
    try {
      this.store.set(await this.fetchSession());
    } catch (error) {
      console.warn("Session non chargee :", error);
      this.store.set(null);
    }
  }

  /** @returns {string|null} */
  get csrfToken() {
    return this.store.csrfToken;
  }

  /** @returns {SessionUser|null} */
  get user() {
    return this.store.user;
  }

  /** @param {(user: SessionUser|null) => void} listener */
  subscribe(listener) {
    return this.store.subscribe(listener);
  }

  /** @param {Access|undefined} access @returns {AccessDecision} */
  accessFor(access) {
    return accessDecision(access, this.store.user);
  }

  /** Session expiree ou supprimee cote serveur (401) : l'onglet l'oublie aussi. */
  forget() {
    this.store.clear();
  }

  /** Deconnexion : meme si l'API ne repond pas, l'onglet oublie la session (le cookie expirera seul). */
  async signOut() {
    try {
      await this.logout();
    } finally {
      this.store.clear();
    }
  }
}
