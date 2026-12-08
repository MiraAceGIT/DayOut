import { loadLeaflet } from "../../core/leaflet.js";
import { h } from "../../shared/dom.js";
import { clearFieldErrors, showFieldErrors } from "../../shared/forms.js";
import { infoDialog } from "../components/dialog/dialog.js";
import { savedConfirmation } from "./eventActionsPresenter.js";

/** @typedef {import("../../model/event/eventForm.js").EventFormValues} EventFormValues */
/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {{ lat: number, lng: number }} Position */

const TILE_URL = "https://tile.openstreetmap.org/{z}/{x}/{y}.png";
const ATTRIBUTION = '© <a href="https://www.openstreetmap.org/copyright">contributeurs OpenStreetMap</a>';
const PARIS = { lat: 48.8566, lng: 2.3522 };

/** Date ISO -> valeur d'un <input type="datetime-local"> (heure locale). @param {string} iso */
function toLocalInput(iso) {
  const date = new Date(iso);
  return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}

export class EventFormView {
  /** @param {ParentNode} root */
  constructor(root) {
    this.form = /** @type {HTMLFormElement} */ (root.querySelector("#event-form"));
    this.heading = /** @type {HTMLElement} */ (root.querySelector("#event-form-title"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#event-form-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#event-form-error"));
    this.categories = /** @type {HTMLElement} */ (root.querySelector("#event-categories"));
    this.address = /** @type {HTMLInputElement} */ (root.querySelector("#event-address"));
    this.addressOptions = /** @type {HTMLDataListElement} */ (root.querySelector("#event-address-options"));
    this.mapEl = /** @type {HTMLElement} */ (root.querySelector("#event-form-map"));
    this.paidFields = /** @type {HTMLElement} */ (root.querySelector("#event-paid-fields"));
    this.schoolOnly = /** @type {HTMLInputElement} */ (root.querySelector("#event-school-only"));
    this.submit = /** @type {HTMLButtonElement} */ (root.querySelector("#event-form-submit"));
    /** @type {Position | null} */
    this.position = null;
    /** @type {import("leaflet").Marker | null} */
    this.marker = null;
    /** @type {import("leaflet").Map | null} */
    this.map = null;
    /** @type {Map<string, Position>} */
    this.suggestions = new Map();
  }

  get isReady() {
    return Boolean(this.form && this.heading && this.status && this.error && this.categories && this.address
      && this.addressOptions && this.mapEl && this.paidFields && this.schoolOnly && this.submit);
  }

  /** @param {{ onSubmit: (values: EventFormValues) => void, onAddressInput: (text: string) => void }} handlers @param {AbortSignal} [signal] */
  bind({ onSubmit, onAddressInput }, signal) {
    this.form.addEventListener("submit", (e) => {
      e.preventDefault();
      onSubmit(this.values());
    }, { signal });
    this.form.addEventListener("change", () => { this.paidFields.hidden = !this.field("paid"); }, { signal });
    this.address.addEventListener("input", () => {
      const chosen = this.suggestions.get(this.address.value);
      if (chosen) return this.moveMarker(chosen);
      this.position = null; // adresse retapee : choisir une suggestion ou deplacer le repere
      this.marker?.setOpacity(0);
      onAddressInput(this.address.value);
    }, { signal });
  }

  /** @param {{ slug: string, label: string }[]} categories @param {boolean} hasSchool */
  showForm(categories, hasSchool) {
    this.categories.replaceChildren(...categories.map((c) =>
      h("label", { class: "event-form__check" }, h("input", { type: "checkbox", name: "categories", value: c.slug }), ` ${c.label}`)));
    this.schoolOnly.disabled = !hasSchool;
    this.form.hidden = false;
    this.status.textContent = "";
    return this.showMap(null);
  }

  /** Mode modification : champs pre-remplis. @param {Event} event */
  fill(event) {
    this.heading.textContent = "Modifier l'événement";
    const set = (/** @type {string} */ name, /** @type {string} */ value) => {
      const el = this.form.elements.namedItem(name);
      if (el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement) el.value = value;
    };
    set("title", event.title);
    set("description", event.description);
    set("startAt", toLocalInput(event.startAt));
    set("endAt", toLocalInput(event.endAt));
    set("addressLine", event.addressLine ?? "");
    set("capacity", event.capacity === null ? "" : String(event.capacity));
    set("price.amount", event.isPaid ? (event.priceCents / 100).toFixed(2) : "");
    set("externalTicketUrl", event.externalTicketUrl ?? "");
    const slugs = event.categories.map((c) => c.slug);
    for (const box of this.form.querySelectorAll('input[name="categories"]')) {
      /** @type {HTMLInputElement} */ (box).checked = slugs.includes(/** @type {HTMLInputElement} */ (box).value);
    }
    this.check("isOutdoor", "on", event.isOutdoor);
    this.check("restrictedSchoolId", event.schoolRestricted ? "school" : "", true);
    this.check("paid", event.isPaid ? "paid" : "", true);
    this.paidFields.hidden = !event.isPaid;
    if (event.position) this.moveMarker(event.position);
  }

  /** @param {string} name @param {string} value @param {boolean} checked */
  check(name, value, checked) {
    const el = [...this.form.querySelectorAll(`input[name="${name}"]`)].find((i) => /** @type {HTMLInputElement} */ (i).value === value);
    if (el) /** @type {HTMLInputElement} */ (el).checked = checked;
  }

  /** @param {{ label: string, lat: number, lng: number }[]} suggestions */
  showAddressSuggestions(suggestions) {
    this.suggestions = new Map(suggestions.map((s) => [s.label, { lat: s.lat, lng: s.lng }]));
    this.addressOptions.replaceChildren(...suggestions.map((s) => h("option", { value: s.label })));
  }

  /** Mini-carte : le repere se deplace a la souris ou au clavier. @param {Position | null} position */
  async showMap(position) {
    const L = await loadLeaflet();
    if (!L || this.marker) return;
    const map = L.map(this.mapEl, { scrollWheelZoom: false }).setView([PARIS.lat, PARIS.lng], 12);
    L.tileLayer(TILE_URL, { maxZoom: 19, attribution: ATTRIBUTION }).addTo(map);
    this.marker = L.marker([PARIS.lat, PARIS.lng], { draggable: true, title: "Lieu de l'événement", opacity: 0 }).addTo(map);
    this.marker.on("dragend", () => {
      const { lat, lng } = this.marker.getLatLng();
      this.position = { lat, lng };
      this.marker.setOpacity(1);
    });
    this.map = map;
    if (position ?? this.position) this.moveMarker(/** @type {Position} */ (position ?? this.position));
  }

  /** @param {Position} position */
  moveMarker(position) {
    this.position = position;
    if (!this.marker) return;
    this.marker.setLatLng([position.lat, position.lng]).setOpacity(1);
    this.map.setView([position.lat, position.lng], 16);
  }

  /** @param {string} name */
  field(name) {
    const el = this.form.elements.namedItem(name);
    if (el instanceof RadioNodeList) return el.value;
    if (el instanceof HTMLInputElement && el.type === "checkbox") return el.checked ? "on" : "";
    return el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement ? el.value : "";
  }

  /** @returns {EventFormValues} */
  values() {
    const file = /** @type {HTMLInputElement} */ (this.form.elements.namedItem("cover")).files?.[0] ?? null;
    return {
      title: this.field("title"),
      description: this.field("description"),
      categories: [...this.form.querySelectorAll('input[name="categories"]:checked')].map((i) => /** @type {HTMLInputElement} */ (i).value),
      startAt: this.field("startAt"),
      endAt: this.field("endAt"),
      addressLine: this.field("addressLine"),
      position: this.position,
      capacity: this.field("capacity"),
      isOutdoor: this.field("isOutdoor") === "on",
      schoolOnly: this.field("restrictedSchoolId") === "school",
      paid: this.field("paid") === "paid",
      price: this.field("price.amount"),
      externalTicketUrl: this.field("externalTicketUrl"),
      cover: file,
    };
  }

  /** « Evenement cree » ou « Modifications enregistrees » ; se resout a la fermeture. @param {Event} event @param {boolean} created */
  showSaved(event, created) {
    return infoDialog(savedConfirmation(event, created));
  }

  /** @param {boolean} busy */
  setBusy(busy) {
    this.submit.disabled = busy;
    this.form.setAttribute("aria-busy", String(busy));
    this.status.textContent = busy ? "Enregistrement…" : "";
  }

  /** Erreurs par champ ; celles sans champ (ex. latitude) vont dans le message general. @param {Record<string, string>} errors */
  showFieldErrors(errors) {
    const rest = showFieldErrors(this.form, errors);
    this.error.textContent = Object.values(rest).join(" ");
  }

  clearErrors() {
    clearFieldErrors(this.form);
    this.error.textContent = "";
  }

  showLoading() {
    this.status.textContent = "Chargement…";
    this.error.textContent = "";
  }

  endLoading() {}

  /** @param {string} message */
  showError(message) {
    this.status.textContent = "";
    this.error.textContent = message;
  }
}
