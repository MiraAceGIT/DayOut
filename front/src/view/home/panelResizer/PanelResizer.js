import { h } from "../../../shared/dom.js";
import { icon } from "../../components/icon/icon.js";

const STORAGE_KEY = "dayout.homePanel";
export const PANEL_WIDTH = { min: 300, default: 380, max: 720 };
const KEY_STEP = 24;
// En dessous, le panneau passe sous la carte (home.css) : ni repli ni redimensionnement.
const DESKTOP = "(min-width: 901px)";

/** @param {number} width @param {number} viewport */
export function clampPanelWidth(width, viewport) {
  const max = Math.max(PANEL_WIDTH.min, Math.min(PANEL_WIDTH.max, Math.round(viewport * 0.6)));
  return Math.min(max, Math.max(PANEL_WIDTH.min, Math.round(width)));
}

/** @returns {{ width: number, collapsed: boolean }} */
function readPrefs() {
  try {
    const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? "null");
    return {
      width: Number.isFinite(saved?.width) ? saved.width : PANEL_WIDTH.default,
      collapsed: saved?.collapsed === true,
    };
  } catch {
    return { width: PANEL_WIDTH.default, collapsed: false };
  }
}

/** @param {{ width: number, collapsed: boolean }} prefs */
function savePrefs(prefs) {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(prefs));
  } catch {
    // Stockage refuse (navigation privee) : la preference vaut pour cette visite seulement.
  }
}

export class PanelResizer {
  /** @param {ParentNode} root */
  constructor(root) {
    this.panel = /** @type {HTMLElement|null} */ (root.querySelector("#home-panel"));
    this.layout = this.panel?.parentElement ?? null;
    this.handle = /** @type {HTMLElement|null} */ (root.querySelector("#home-panel-resizer"));
    this.toggle = /** @type {HTMLButtonElement|null} */ (root.querySelector("#home-panel-toggle"));
    this.prefs = readPrefs();
  }

  get isReady() {
    return Boolean(this.layout && this.panel && this.handle && this.toggle);
  }

  /** @param {AbortSignal} [signal] */
  bind(signal) {
    if (!this.isReady) return;
    const handle = /** @type {HTMLElement} */ (this.handle);
    const toggle = /** @type {HTMLButtonElement} */ (this.toggle);

    this.applyCollapsed();
    this.applyWidth();
    toggle.addEventListener("click", () => this.setCollapsed(!this.prefs.collapsed), { signal });
    handle.addEventListener("pointerdown", (e) => this.startDrag(e), { signal });
    handle.addEventListener("dblclick", () => this.setWidth(PANEL_WIDTH.default), { signal });
    handle.addEventListener("keydown", (e) => this.onKey(e), { signal });
    window.addEventListener("resize", () => this.applyWidth(), { signal });
  }

  get viewport() {
    return window.innerWidth;
  }

  applyWidth() {
    const layout = /** @type {HTMLElement} */ (this.layout);
    const handle = /** @type {HTMLElement} */ (this.handle);
    const width = clampPanelWidth(this.prefs.width, this.viewport);
    layout.style.setProperty("--panel-width", `${width}px`);
    handle.setAttribute("aria-valuemin", String(PANEL_WIDTH.min));
    handle.setAttribute("aria-valuemax", String(clampPanelWidth(PANEL_WIDTH.max, this.viewport)));
    handle.setAttribute("aria-valuenow", String(width));
    handle.setAttribute("aria-valuetext", `${width} pixels`);
  }

  applyCollapsed() {
    const toggle = /** @type {HTMLButtonElement} */ (this.toggle);
    const collapsed = this.prefs.collapsed;
    const label = collapsed ? "Afficher la liste" : "Replier la liste";
    /** @type {HTMLElement} */ (this.layout).classList.toggle("map-layout--collapsed", collapsed);
    /** @type {HTMLElement} */ (this.handle).hidden = collapsed;
    toggle.setAttribute("aria-expanded", String(!collapsed));
    toggle.title = label;
    toggle.replaceChildren(
      icon(collapsed ? "panel-left-open" : "panel-left-close", { size: 20 }),
      h("span", { class: "panel-toggle__label" }, label),
    );
  }

  /** @param {boolean} collapsed */
  setCollapsed(collapsed) {
    this.prefs = { ...this.prefs, collapsed };
    savePrefs(this.prefs);
    this.applyCollapsed();
  }

  /** @param {number} width */
  setWidth(width) {
    this.prefs = { ...this.prefs, width: clampPanelWidth(width, this.viewport) };
    savePrefs(this.prefs);
    this.applyWidth();
  }

  /** @param {KeyboardEvent} e */
  onKey(e) {
    const width = clampPanelWidth(this.prefs.width, this.viewport);
    const next = {
      ArrowLeft: width - KEY_STEP,
      ArrowRight: width + KEY_STEP,
      Home: PANEL_WIDTH.min,
      End: PANEL_WIDTH.max,
    }[e.key];
    if (next === undefined) return;
    e.preventDefault();
    this.setWidth(next);
  }

  /** @param {PointerEvent} e */
  startDrag(e) {
    if (e.button !== 0 || !window.matchMedia(DESKTOP).matches) return;
    e.preventDefault();
    const layout = /** @type {HTMLElement} */ (this.layout);
    const handle = /** @type {HTMLElement} */ (this.handle);
    const left = layout.getBoundingClientRect().left;
    handle.setPointerCapture(e.pointerId);
    layout.classList.add("map-layout--resizing");

    /** @param {PointerEvent} move */
    const onMove = (move) => {
      this.prefs = { ...this.prefs, width: clampPanelWidth(move.clientX - left, this.viewport) };
      this.applyWidth();
    };
    const onEnd = () => {
      handle.removeEventListener("pointermove", onMove);
      handle.removeEventListener("pointerup", onEnd);
      handle.removeEventListener("pointercancel", onEnd);
      layout.classList.remove("map-layout--resizing");
      savePrefs(this.prefs);
    };
    handle.addEventListener("pointermove", onMove);
    handle.addEventListener("pointerup", onEnd);
    handle.addEventListener("pointercancel", onEnd);
  }
}
