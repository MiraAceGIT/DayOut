import { loadLeaflet } from "../../../core/leaflet.js";
import { LeafletMap } from "./LeafletMap.js";
import { MapLegend } from "./MapLegend.js";
import { MapStatus } from "./MapStatus.js";

export class MapView {
  /** @param {ParentNode} [root] */
  constructor(root = document) {
    this.leaflet = new LeafletMap(/** @type {HTMLElement|null} */ (root.querySelector("#home-map")));
    this.legend = new MapLegend(/** @type {HTMLElement|null} */ (root.querySelector("#home-legend")));
    this.status = new MapStatus(/** @type {HTMLElement|null} */ (root.querySelector("#home-map-status")));
  }

  get isAvailable() {
    return this.leaflet.isAvailable;
  }

  /** @param {import("./LeafletMap.js").MapInitOptions} options */
  async init(options) {
    const L = await loadLeaflet();
    if (options.signal?.aborted) return;
    this.leaflet.L = L;
    if (this.leaflet.init(options) === "unavailable") this.status.unavailable();
  }

  destroy() {
    this.leaflet.destroy();
  }

  /** @param {{ lat: number, lng: number }} point @param {number} radiusKm */
  setOrigin(point, radiusKm) {
    this.leaflet.setOrigin(point, radiusKm);
  }

  /** @param {number} km */
  setRadius(km) {
    this.leaflet.setRadius(km);
  }

  /** @param {import("../../../model/event/eventSearch.js").SearchItem[]} items @param {string|null} selectedId */
  showEvents(items, selectedId) {
    this.leaflet.showEvents(items, selectedId);
  }

  /** @param {string|null} id @param {{ openPopup?: boolean }} [options] */
  select(id, options) {
    this.leaflet.select(id, options);
  }

  /** @param {import("../../../model/event/event.js").Category[]} categories */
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

  /** @param {string} areaName @param {string} from */
  showOutOfArea(areaName, from) {
    this.status.outOfArea(areaName, from);
  }

  /** @param {string|undefined} code */
  showLocateError(code) {
    this.status.locateFailed(code);
  }
}
