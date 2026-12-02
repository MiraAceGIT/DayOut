import { loadLeaflet } from "../../../core/leaflet.js";
import { LeafletMap } from "./LeafletMap.js";
import { MapLegend } from "./MapLegend.js";
import { MapStatus } from "./MapStatus.js";

export class MapView {
  /** @param {ParentNode} [root] */
  constructor(root = document) {
    this.leaflet = new LeafletMap(root.querySelector("#home-map"));
    this.legend = new MapLegend(root.querySelector("#home-legend"));
    this.status = new MapStatus(root.querySelector("#home-map-status"));
  }

  get isAvailable() {
    return this.leaflet.isAvailable;
  }

  /** Charge Leaflet a la demande puis cree la carte ; resolu quand la carte est prete (ou indisponible). */
  async init(options) {
    const L = await loadLeaflet();
    if (options.signal?.aborted) return;
    this.leaflet.L = L;
    if (this.leaflet.init(options) === "unavailable") this.status.unavailable();
  }

  destroy() {
    this.leaflet.destroy();
  }

  setOrigin(point, radiusKm) {
    this.leaflet.setOrigin(point, radiusKm);
  }

  setRadius(km) {
    this.leaflet.setRadius(km);
  }

  showEvents(items, selectedId) {
    this.leaflet.showEvents(items, selectedId);
  }

  select(id, options) {
    this.leaflet.select(id, options);
  }

  renderLegend(categories) {
    this.legend.render(categories);
  }

  clearMessage() {
    this.status.clear();
  }

  showLocating() {
    this.status.locating();
  }

  showLocated() {
    this.status.located();
  }

  showOutOfArea(areaName, from) {
    this.status.outOfArea(areaName, from);
  }

  showLocateError(code) {
    this.status.locateFailed(code);
  }
}
