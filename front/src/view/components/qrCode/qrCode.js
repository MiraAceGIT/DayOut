import { loadVendorScript } from "../../../core/vendorScript.js";

const SVG_NS = "http://www.w3.org/2000/svg";
// Marge blanche de 4 modules exigee par la norme QR : sans elle, les lecteurs decrochent.
const QUIET_ZONE = 4;

const QRCODE_GENERATOR = {
  path: "qrcode-generator/qrcode.js",
  integrity: "sha256-GK45n4EYK8nekW6cd7GV3yDMWNby1VpisIWimfG/F4A=",
  global: "qrcode",
};

/**
 * Un seul <path> (un carre par module sombre) : leger, net a toute taille, imprimable.
 * @param {{ getModuleCount(): number, isDark(row: number, col: number): boolean }} qr
 * @param {string} label
 */
function toSvg(qr, label) {
  const count = qr.getModuleCount();
  const size = count + 2 * QUIET_ZONE;
  let d = "";
  for (let row = 0; row < count; row++) {
    for (let col = 0; col < count; col++) {
      if (qr.isDark(row, col)) d += `M${col + QUIET_ZONE} ${row + QUIET_ZONE}h1v1h-1z`;
    }
  }
  const svg = document.createElementNS(SVG_NS, "svg");
  svg.setAttribute("viewBox", `0 0 ${size} ${size}`);
  svg.setAttribute("role", "img");
  svg.setAttribute("aria-label", label);
  svg.setAttribute("shape-rendering", "crispEdges");
  svg.classList.add("qr-code");
  const background = document.createElementNS(SVG_NS, "rect");
  background.setAttribute("width", String(size));
  background.setAttribute("height", String(size));
  background.setAttribute("fill", "#fff");
  const modules = document.createElementNS(SVG_NS, "path");
  modules.setAttribute("d", d);
  modules.setAttribute("fill", "#000");
  svg.append(background, modules);
  return svg;
}

/**
 * Dessine le QR code de `text` dans `container` des que la bibliotheque est chargee.
 * @param {Element} container
 * @param {string} text
 * @param {{ label: string }} options
 * @returns {Promise<boolean>} false si le QR code n'a pas pu etre dessine (le code reste affiche en texte)
 */
export async function renderQrCode(container, text, { label }) {
  const qrcode = await loadVendorScript(QRCODE_GENERATOR);
  if (!qrcode) return false;
  const qr = qrcode(0, "M");
  qr.addData(text);
  qr.make();
  container.replaceChildren(toSvg(qr, label));
  return true;
}
