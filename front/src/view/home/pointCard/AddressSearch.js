import { h } from "../../../shared/dom.js";

/** @typedef {import("../../../model/mappers/addressMapper.js").AddressSuggestion} AddressSuggestion */

// Le champ affiche le point choisi et sert aussi a le changer : on tape, on choisit une suggestion.
// Combobox ARIA 1.2 : le focus reste dans le champ, l'option active est designee par aria-activedescendant.
// Fleches, Entree, Echap ; souris et doigt sur les options. Sans choix, le champ reprend le point actuel.
export class AddressSearch {
  constructor({ formEl, inputEl, listEl, statusEl }) {
    this.formEl = formEl;
    this.inputEl = inputEl;
    this.listEl = listEl;
    this.statusEl = statusEl;
    /** @type {AddressSuggestion[]} */
    this.items = [];
    this.active = -1;
    this.current = inputEl?.value ?? "";
  }

  get isReady() {
    return Boolean(this.formEl && this.inputEl && this.listEl && this.statusEl);
  }

  /**
   * @param {{ onInput: (text: string) => void, onChoose: (item: AddressSuggestion) => void, onCancel: () => void }} handlers
   * @param {AbortSignal} [signal]
   */
  bind({ onInput, onChoose, onCancel }, signal) {
    if (!this.isReady) return;
    this.onChoose = onChoose;
    this.onCancel = onCancel;
    // Tout selectionner : la premiere frappe remplace le point actuel au lieu de s'y ajouter.
    this.inputEl.addEventListener("focus", () => this.inputEl.select(), { signal });
    this.inputEl.addEventListener("input", () => {
      // Les suggestions affichees correspondent a l'ancien texte : Entree ne doit plus pouvoir en choisir une.
      this.showSuggestions([], "");
      this.setStatus("");
      onInput(this.inputEl.value);
    }, { signal });
    this.inputEl.addEventListener("keydown", (e) => this.onKeydown(e), { signal });
    this.inputEl.addEventListener("blur", () => this.reset(), { signal });
    this.formEl.addEventListener("submit", (e) => {
      e.preventDefault();
      this.choose(this.active >= 0 ? this.active : 0);
    }, { signal });
    // mousedown : sans ca, le champ perd le focus (blur -> reset) avant le click sur l'option.
    this.listEl.addEventListener("mousedown", (e) => e.preventDefault(), { signal });
    this.listEl.addEventListener("click", (e) => {
      const option = /** @type {HTMLElement|null} */ (/** @type {HTMLElement} */ (e.target).closest("[role=option]"));
      if (option) this.choose(Number(option.dataset.index));
    }, { signal });
  }

  /** Le point a change (adresse, glisse sur la carte, Me localiser) : le champ l'affiche. */
  setValue(label) {
    this.current = label;
    // Pendant la frappe, on n'ecrase pas la saisie (geolocalisation ou adresse arrivee entre-temps) :
    // le champ reprendra le point a la sortie (blur -> reset).
    if (this.inputEl && !this.isEditing()) this.inputEl.value = label;
  }

  isEditing() {
    return typeof document !== "undefined" && document.activeElement === this.inputEl;
  }

  /** Abandon sans choix : on retire les suggestions et le champ reprend le point actuel. */
  reset() {
    if (!this.isReady) return;
    this.onCancel?.();
    this.showSuggestions([], "");
    this.inputEl.value = this.current;
  }

  /** @param {AddressSuggestion[]} items @param {string} text */
  showSuggestions(items, text) {
    this.items = items;
    this.active = -1;
    this.listEl.replaceChildren(...items.map((item, index) => h("li", {
      id: `${this.listEl.id}-${index}`,
      class: "address-search__option",
      role: "option",
      "aria-selected": "false",
      dataset: { index },
    }, item.label)));
    this.listEl.hidden = items.length === 0;
    this.inputEl.setAttribute("aria-expanded", String(items.length > 0));
    this.inputEl.removeAttribute("aria-activedescendant");
    if (!text) return;
    this.setStatus(items.length === 0
      ? "Aucune adresse trouvée en Île-de-France. Vérifie l'orthographe ou fais glisser le point sur la carte."
      : `${items.length} suggestion${items.length > 1 ? "s" : ""}. Flèches pour choisir, Entrée pour valider.`);
  }

  showError() {
    this.showSuggestions([], "");
    this.setStatus("La recherche d'adresse ne répond pas. Réessaie ou fais glisser le point sur la carte.");
  }

  setStatus(message) {
    this.statusEl.textContent = message;
  }

  onKeydown(e) {
    if (e.key === "Escape") {
      e.preventDefault();
      if (this.items.length > 0) this.showSuggestions([], "");
      else this.reset();
      return;
    }
    if (e.key !== "ArrowDown" && e.key !== "ArrowUp") return;
    if (this.items.length === 0) return;
    e.preventDefault();
    const step = e.key === "ArrowDown" ? 1 : -1;
    this.setActive((this.active + step + this.items.length) % this.items.length);
  }

  setActive(index) {
    const options = [...this.listEl.children];
    options.forEach((el, i) => el.setAttribute("aria-selected", String(i === index)));
    this.active = index;
    const current = options[index];
    if (!current) return;
    this.inputEl.setAttribute("aria-activedescendant", current.id);
    current.scrollIntoView({ block: "nearest" });
  }

  choose(index) {
    const item = this.items[index];
    if (!item) return;
    this.showSuggestions([], "");
    this.current = item.label;
    this.inputEl.value = item.label;
    this.onChoose?.(item);
  }
}
