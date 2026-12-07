const TILE_URL = "https://tile.openstreetmap.org/{z}/{x}/{y}.png";
// Inseree en HTML par Leaflet : attribution OSM obligatoire (licence). Aucune donnee variable n'y entre.
const ATTRIBUTION = '<a href="https://leafletjs.com">Leaflet</a> · © '
  + '<a href="https://www.openstreetmap.org/copyright">contributeurs OpenStreetMap</a>';

/** @param {any} L @param {HTMLElement} containerEl @param {Record<string, unknown>} options @returns {any} */
export function createMap(L, containerEl, options) {
  const map = L.map(containerEl, { attributionControl: true, ...options });
  map.attributionControl.setPrefix(false);
  L.tileLayer(TILE_URL, { maxZoom: 19, noWrap: true, attribution: ATTRIBUTION }).addTo(map);
  return map;
}

/** @param {any} map */
export function removeMap(map) {
  // Leaflet 1.9 plante s'il finit un zoom anime sur une carte detruite (_onZoomTransitionEnd).
  map._animatingZoom = false;
  map.remove();
}
