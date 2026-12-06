import { loadLeaflet } from "../../../core/leaflet.js";

const TILE_URL = "https://tile.openstreetmap.org/{z}/{x}/{y}.png";
// Inseree en HTML par Leaflet : attribution OSM obligatoire (licence). Aucune donnee variable n'y entre.
const ATTRIBUTION = '<a href="https://leafletjs.com">Leaflet</a> · © '
  + '<a href="https://www.openstreetmap.org/copyright">contributeurs OpenStreetMap</a>';

const MARKER_SIZE = 32;
const SINGLE_STOP_ZOOM = 14;
const LINE_COLOR = "#241238";
const CONFLICT_COLOR = "#bf2b3b";

/**
 * @typedef {object} MapStop
 * @property {number} number
 * @property {string} title
 * @property {{ lat: number, lng: number }} position
 * @property {boolean} conflict - le trajet pour y arriver est en conflit
 */

/**
 * @typedef {object} MapLeg
 * @property {{ lat: number, lng: number }} from
 * @property {{ lat: number, lng: number }} to
 * @property {{ lat: number, lng: number }[]} path - itinéraire calculé, vide pour une estimation
 * @property {boolean} conflict
 */

/** Parcours de la journée : marqueurs numérotés, itinéraire en trait plein, estimation à vol d'oiseau en pointillés. */
export class PlanningMap {
  /** @param {HTMLElement|null} containerEl @param {typeof window.L} [L] */
  constructor(containerEl, L = window.L) {
    this.containerEl = containerEl;
    this.L = L;
    /** @type {any} */
    this.map = null;
    /** @type {any} */
    this.layer = null;
    /** @type {{ stops: MapStop[], legs: MapLeg[] }} */
    this.route = { stops: [], legs: [] };
    this.ticket = 0;
  }

  /** @param {MapStop[]} stops @param {MapLeg[]} legs @returns {Promise<boolean>} */
  async show(stops, legs) {
    this.route = { stops, legs };
    if (!this.containerEl) return false;
    if (stops.length === 0) {
      this.destroy();
      return false;
    }
    const ticket = ++this.ticket;
    this.L ??= await loadLeaflet();
    if (ticket !== this.ticket || !this.L || !this.containerEl) return false;
    this.ensureMap();
    this.draw();
    return true;
  }

  ensureMap() {
    if (this.map) return;
    const L = /** @type {any} */ (this.L);
    const map = L.map(this.containerEl, { zoomControl: true, attributionControl: true, scrollWheelZoom: false });
    map.attributionControl.setPrefix(false);
    L.tileLayer(TILE_URL, { maxZoom: 19, noWrap: true, attribution: ATTRIBUTION }).addTo(map);
    this.map = map;
  }

  draw() {
    const L = /** @type {any} */ (this.L);
    this.layer?.remove();
    const lines = this.route.legs.map((leg) => L.polyline(
      (leg.path.length > 1 ? leg.path : [leg.from, leg.to]).map((p) => [p.lat, p.lng]),
      {
        color: leg.conflict ? CONFLICT_COLOR : LINE_COLOR,
        weight: 4,
        opacity: 0.8,
        dashArray: leg.path.length > 1 ? null : "6 8",
        lineJoin: "round",
        lineCap: "round",
      },
    ));
    const markers = this.route.stops.map((stop) => L.marker([stop.position.lat, stop.position.lng], {
      icon: L.divIcon({
        className: stop.conflict ? "planning-marker planning-marker--conflict" : "planning-marker",
        // Seul le numero (entier) entre dans le HTML de Leaflet ; le titre passe par l'attribut title.
        html: `<span>${Number(stop.number)}</span>`,
        iconSize: [MARKER_SIZE, MARKER_SIZE],
        iconAnchor: [MARKER_SIZE / 2, MARKER_SIZE / 2],
      }),
      title: `${stop.number}. ${stop.title}`,
      keyboard: false,
    }));
    this.layer = L.featureGroup([...lines, ...markers]).addTo(this.map);

    if (this.route.stops.length === 1) {
      const { lat, lng } = this.route.stops[0].position;
      this.map.setView([lat, lng], SINGLE_STOP_ZOOM);
    } else {
      this.map.fitBounds(this.layer.getBounds(), { padding: [32, 32], animate: false });
    }
  }

  destroy() {
    this.ticket += 1;
    if (!this.map) return;
    // Leaflet 1.9 plante s'il finit un zoom anime sur une carte detruite (_onZoomTransitionEnd).
    this.map._animatingZoom = false;
    this.map.remove();
    this.map = null;
    this.layer = null;
  }
}
