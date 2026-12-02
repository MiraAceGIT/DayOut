import { frontUrl } from "../../../core/config.js";
import { isSafeUrl } from "../../../shared/dom.js";

const PLACEHOLDER = "assets/img/event-cover-placeholder.svg";

// https seulement : pas de contenu mixte, et une image en http laisserait lire (ou modifier) la requete en route.
/** @param {string|null|undefined} url @returns {url is string} */
export function isSecureImageUrl(url) {
  if (!url || !isSafeUrl(url)) return false;
  try {
    return new URL(url, document.baseURI).protocol === "https:";
  } catch {
    return false;
  }
}

/**
 * @param {HTMLImageElement} img
 * @param {string|null|undefined} url
 * @returns {HTMLImageElement}
 */
export function setCover(img, url) {
  const fallback = frontUrl(PLACEHOLDER).href;
  img.onerror = () => {
    img.onerror = null; // pas de boucle si l'illustration manque aussi
    img.src = fallback;
  };
  img.src = isSecureImageUrl(url) ? url : fallback;
  return img;
}
