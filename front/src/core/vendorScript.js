import { frontUrl } from "./config.js";

/**
 * @typedef {object} VendorScript
 * @property {string} path       chemin sous assets/vendor/
 * @property {string} integrity  empreinte SRI du fichier livre
 * @property {string} global     globale posee par le script
 */

/** @type {Map<string, Promise<any>>} */
const loading = new Map();

/**
 * Script classique de assets/vendor/, verifie par SRI et charge une seule fois, a la demande.
 * @param {VendorScript} script
 * @returns {Promise<any>} la globale du script, null si le chargement echoue (hors ligne, empreinte fausse)
 */
export function loadVendorScript({ path, integrity, global }) {
  const scope = /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (window));
  if (scope[global]) return Promise.resolve(scope[global]);
  const url = frontUrl(`assets/vendor/${path}`).href;
  const pending = loading.get(url) ?? new Promise((resolve) => {
    const element = document.createElement("script");
    element.src = url;
    element.integrity = integrity;
    element.onload = () => resolve(scope[global] ?? null);
    element.onerror = () => {
      element.remove();
      loading.delete(url);
      resolve(null);
    };
    document.head.append(element);
  });
  loading.set(url, pending);
  return pending;
}
