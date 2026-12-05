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
const MAX_ZOOM_WITH_ROUTE = 16;
const ROUTE_COLOR = "#2563eb";

/** @typedef {{ path: { lat: number, lng: number }[], color: string|null, onFoot: boolean }} RouteSegment */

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
    this.routeLayer = null;
    /** @type {any} */
    this.originMarker = null;
    /** @type {RouteSegment[]} */
    this.routeSegments = [];
    /** @type {{ lat: number, lng: number }|null} */
    this.routeOrigin = null;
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

    containerEl.setAttribute("role", "region");
    containerEl.setAttribute("aria-label",
      `Carte du lieu : ${event.venueName || event.city || event.title}. Utiliser + et − pour zoomer.`);
    this.drawRoute();
    return true;
  }

  /**
   * Un tracé par section : couleur de la ligne en transports, pointillés pour la marche.
   * Gardé si la carte n'est pas encore prête : show() le dessine.
   * @param {RouteSegment[]} segments
   * @param {{ lat: number, lng: number }} origin
   */
  setRoute(segments, origin) {
    this.routeSegments = segments.filter((segment) => segment.path.length > 1);
    this.routeOrigin = origin;
    this.drawRoute();
  }

  clearRoute() {
    this.routeSegments = [];
    this.routeOrigin = null;
    this.removeRoute();
  }

  removeRoute() {
    this.routeLayer?.remove();
    this.routeLayer = null;
    this.originMarker?.remove();
    this.originMarker = null;
  }

  drawRoute() {
    this.removeRoute();
    const origin = this.routeOrigin;
    if (!this.map || !origin || this.routeSegments.length === 0) return;
    const L = /** @type {any} */ (this.L);

    this.routeLayer = L.featureGroup(this.routeSegments.map((segment) => L.polyline(segment.path.map((p) => [p.lat, p.lng]), {
      color: segment.color ?? ROUTE_COLOR,
      weight: segment.onFoot ? 4 : 5,
      opacity: 0.85,
      dashArray: segment.onFoot ? "2 8" : null,
      lineJoin: "round",
      lineCap: "round",
    }))).addTo(this.map);

    const originIcon = L.divIcon({
      className: "map-origin",
      html: '<div class="map-origin__dot"></div>',
      iconSize: [16, 16],
      iconAnchor: [8, 8],
    });
    this.originMarker = L.marker([origin.lat, origin.lng], { icon: originIcon, keyboard: false })
      .bindTooltip(h("span", {}, "Ton départ"), { direction: "top" })
      .addTo(this.map);

    if (this.marker) {
      const bounds = this.routeLayer.getBounds().extend(this.marker.getLatLng()).extend(this.originMarker.getLatLng());
      this.map.fitBounds(bounds, { padding: [24, 24], maxZoom: MAX_ZOOM_WITH_ROUTE, animate: false });
    }
  }

  destroy() {
    this.ticket += 1;
    if (!this.map) return;
    // Leaflet 1.9 plante s'il finit un zoom anime sur une carte detruite (_onZoomTransitionEnd).
    this.map._animatingZoom = false;
    this.map.remove();
    this.map = null;
    this.marker = null;
    this.routeLayer = null;
    this.originMarker = null;
  }
}
