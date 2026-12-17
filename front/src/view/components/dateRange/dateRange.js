/** Jour local "AAAA-MM-JJ" (format des champs date). */
const today = () => new Date().toLocaleDateString("sv-SE");

/** Plage « Du … au … » : deux champs date, jours passes exclus, fin jamais avant le debut. */
export class DateRange {
  /** @param {ParentNode} root @param {string} prefix ids `${prefix}-start` et `${prefix}-end` */
  constructor(root, prefix) {
    this.startEl = /** @type {HTMLInputElement} */ (root.querySelector(`#${prefix}-start`));
    this.endEl = /** @type {HTMLInputElement} */ (root.querySelector(`#${prefix}-end`));
  }

  get isReady() {
    return Boolean(this.startEl && this.endEl);
  }

  /** @param {(start: string | null, end: string | null) => void} onChange @param {AbortSignal} [signal] */
  bind(onChange, signal) {
    const changed = () => onChange(this.startEl.value || null, this.endEl.value || null);
    this.startEl.addEventListener("change", changed, { signal });
    this.endEl.addEventListener("change", changed, { signal });
  }

  /** @param {{ startDate: string | null, endDate: string | null }} range */
  set({ startDate, endDate }) {
    this.startEl.value = startDate ?? "";
    this.endEl.value = endDate ?? "";
    this.startEl.min = today();
    this.endEl.min = startDate ?? today();
    for (const input of [this.startEl, this.endEl]) input.closest(".date-range")?.classList.toggle("is-active", Boolean(startDate || endDate));
  }
}
