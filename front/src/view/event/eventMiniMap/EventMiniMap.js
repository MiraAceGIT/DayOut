import { loadLeaflet } from "../../../core/leaflet.js";
import { categoryClass, colorCategoryOf } from "../../components/category/category.js";
import { pinIcon } from "../../components/icon/icon.js";
import { h } from "../../../shared/dom.js";

const TILE_URL = "https://tile.openstreetmap.org/{z}/{x}/{y}.png";
// Inseree en HTML par Leaflet : attribution OSM obligatoire (licence). Aucune donnee variable n'y entre.
const ATTRIBUTION = '<a href="https://leafletjs.com">Leaflet</a> · © '
  + '<a href="https://www.openstreetmap.org/copyright">contributeurs OpenStreetMap</a>';

const DEFAULT_ZOOM = 15;
const PIN_SIZE = 40;
const STOP_SIZE = 14;
const MAX_ZOOM_WITH_STOPS = 16;

export class EventMiniMap {
  /** @param {HTMLElement|null} containerEl @param {typeof window.L} [L] */
  constructor(containerEl, L = window.L) {
    this.containerEl = containerEl;
    this.L = L;
    /** @type {any} */
    this.map = null;
    /** @type {any} */
    this.marker = null;
    /** @type {any} */
    this.stopsLayer = null;
    /** @type {import("../../../model/transit/transitStopMapper.js").TransitStop[]} */
    this.stops = [];
    // Change a chaque show()/destroy() : une carte demandee avant un changement de page n'est pas creee apres.
    this.ticket = 0;
  }

  get isAvailable() {
    return Boolean(this.containerEl && this.L);
  }

  /** @param {import("../../../model/event/event.js").Event} event @returns {Promise<boolean>} */
  async show(event) {
    if (!this.containerEl || !event.position) return false;
    const ticket = ++this.ticket;
    this.stops = [];
    this.L ??= await loadLeaflet();
    if (ticket !== this.ticket || !this.isAvailable) return false;
    const L = /** @type {any} */ (this.L);
    const containerEl = /** @type {HTMLElement} */ (this.containerEl);
    const { lat, lng } = event.position;

    // Supprimer la carte precedente : Leaflet refuse d'initialiser deux fois sur le meme conteneur.
    this.destroy();

    const map = L.map(containerEl, { zoomControl: true, attributionControl: true, scrollWheelZoom: false });
    map.attributionControl.setPrefix(false);
    map.setView([lat, lng], DEFAULT_ZOOM);
    L.tileLayer(TILE_URL, { maxZoom: 19, noWrap: true, attribution: ATTRIBUTION }).addTo(map);

    const icon = L.divIcon({
      className: ["map-pin", categoryClass(colorCategoryOf(event))].filter(Boolean).join(" "),
      html: pinIcon({ size: PIN_SIZE }),
      iconSize: [PIN_SIZE, PIN_SIZE],
      iconAnchor: [PIN_SIZE / 2, PIN_SIZE - 2],
    });
    this.marker = L.marker([lat, lng], { icon, title: event.title, keyboard: false }).addTo(map);
    this.map = map;
    this.drawStops();

    containerEl.setAttribute("role", "region");
    containerEl.setAttribute("aria-label",
      `Carte du lieu : ${event.venueName || event.city || event.title}. Utiliser + et − pour zoomer.`);
    return true;
  }

  /** @param {import("../../../model/transit/transitStopMapper.js").TransitStop[]} stops */
  setStops(stops) {
    this.stops = stops;
    if (this.map) this.drawStops();
  }

  drawStops() {
    const L = /** @type {any} */ (this.L);
    this.stopsLayer?.remove();
    this.stopsLayer = null;
    if (!this.map || this.stops.length === 0) return;
    const icon = L.divIcon({ className: "map-stop", iconSize: [STOP_SIZE, STOP_SIZE] });
    // Contenu en noeud DOM, jamais en chaine : Leaflet insere les chaines en HTML (noms venus d'OpenStreetMap).
    this.stopsLayer = L.layerGroup(this.stops.map((stop) => L.marker([stop.position.lat, stop.position.lng], { icon, keyboard: false })
      .bindTooltip(h("span", {}, stop.name), { direction: "top" }))).addTo(this.map);
    const points = [this.marker.getLatLng(), ...this.stops.map((stop) => [stop.position.lat, stop.position.lng])];
    this.map.fitBounds(L.latLngBounds(points), { padding: [24, 24], maxZoom: MAX_ZOOM_WITH_STOPS, animate: false });
  }

  destroy() {
    this.ticket += 1;
    if (!this.map) return;
    // Leaflet 1.9 plante s'il finit un zoom anime sur une carte detruite (_onZoomTransitionEnd).
    this.map._animatingZoom = false;
    this.map.remove();
    this.map = null;
    this.marker = null;
    this.stopsLayer = null;
  }
}
