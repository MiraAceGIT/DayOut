import { frontUrl } from "./config.js";

const LEAFLET_JS = {
  url: frontUrl("assets/vendor/leaflet/leaflet.js").href,
  integrity: "sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=",
};
const LEAFLET_CSS = {
  url: frontUrl("assets/vendor/leaflet/leaflet.css").href,
  integrity: "sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=",
};

/** @type {Promise<any> | null} */
let loading = null;

function addStylesheet() {
  if (document.querySelector(`link[href="${LEAFLET_CSS.url}"]`)) return;
  const link = document.createElement("link");
  link.rel = "stylesheet";
  link.href = LEAFLET_CSS.url;
  link.integrity = LEAFLET_CSS.integrity;
  document.head.append(link);
}

/** @returns {Promise<any>} */
export function loadLeaflet() {
  if (window.L) return Promise.resolve(window.L);
  loading ??= new Promise((resolve) => {
    addStylesheet();
    const script = document.createElement("script");
    script.src = LEAFLET_JS.url;
    script.integrity = LEAFLET_JS.integrity;
    script.onload = () => resolve(window.L ?? null);
    script.onerror = () => {
      script.remove();
      loading = null;
      resolve(null);
    };
    document.head.append(script);
  });
  return loading;
}

/**
 * Charge Leaflet et leve une erreur explicite si le chargement echoue.
 * @returns {Promise<any>}
 * @throws {Error} si Leaflet ne peut pas etre charge
 */
export async function requireLeaflet() {
  const L = await loadLeaflet();
  if (!L) {
    throw new Error("Leaflet n'a pas pu etre charge. Verifiez votre connexion ou rechargez la page.");
  }
  return L;
}
