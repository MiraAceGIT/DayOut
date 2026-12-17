import { h } from "../../../shared/dom.js";
import { categoryClass, colorCategoryOf } from "../../components/category/category.js";
import { renderEventPopup } from "../../components/event/eventPopup/eventPopup.js";
import { icon, pinIcon } from "../../components/icon/icon.js";
import { createMap, removeMap } from "../../components/map/baseMap.js";

// Le SVG de Leaflet ne lit pas les variables CSS.
/** @param {string} name */
function token(name) {
  return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
}

/**
 * @typedef {object} MapInitOptions
 * @property {{ lat: number, lng: number }} origin
 * @property {number} radiusKm
 * @property {typeof import("../../../model/address/coverageArea.js").COVERAGE_AREA} area
 * @property {{ onPick: (point: { lat: number, lng: number }) => void, onSelect: (id: string) => void, onLocate: () => void }} handlers
 * @property {AbortSignal} [signal]
 */

export class LeafletMap {
  /** @param {HTMLElement|null} containerEl @param {any} [L] */
  constructor(containerEl, L = window.L) {
    this.containerEl = containerEl;
    this.L = L;
    /** @type {any} */
    this.map = null;
    /** @type {Map<string, { marker: any, item: import("../../../model/event/eventSearch.js").SearchItem }>} */
    this.markers = new Map();
    /** @type {string|null} */
    this.selectedId = null;
    /** @type {ResizeObserver|null} */
    this.resizeObserver = null;
  }

  get isAvailable() {
    return Boolean(this.L && this.map);
  }

  /** @param {MapInitOptions} options */
  init({ origin, radiusKm, area, handlers, signal }) {
    if (!this.containerEl) return "absent";
    if (!this.L) {
      this.containerEl.classList.add("map-view__map--unavailable");
      return "unavailable";
    }
    const L = this.L;
    this.handlers = handlers;

    const bounds = L.latLngBounds([area.south, area.west], [area.north, area.east]).pad(0.2);

    // Vue initiale avant les couches : sans elle, circle.getBounds() echoue.
    this.map = createMap(L, this.containerEl, {
      zoomControl: false,
      maxBounds: bounds,
      maxBoundsViscosity: 1,
      minZoom: 9,
    }).setView([origin.lat, origin.lng], 14);
    L.control.zoom({ position: "topright", zoomInTitle: "Zoomer", zoomOutTitle: "Dézoomer" }).addTo(this.map);
    // Leaflet ne suit que la fenetre : le panneau replie ou elargi change la taille de la carte sans la prevenir.
    this.resizeObserver = new ResizeObserver(() => this.map?.invalidateSize({ pan: false }));
    this.resizeObserver.observe(this.containerEl);
    this.addLocateControl();

    // Sans role, l'aria-label d'une div n'est pas annonce.
    this.containerEl.setAttribute("role", "region");
    this.containerEl.setAttribute("aria-label",
      "Carte des événements. Flèches pour se déplacer, + et − pour zoomer, Entrée pour placer le point au centre.");

    this.addAreaMask(area.outline);

    const action = token("--color-action");
    this.circle = L.circle([origin.lat, origin.lng], {
      radius: radiusKm * 1000,
      color: action,
      weight: 2,
      dashArray: "8 8",
      fillColor: action,
      fillOpacity: .12,
      interactive: false,
    }).addTo(this.map);

    this.originMarker = L.marker([origin.lat, origin.lng], {
      icon: L.divIcon({
        className: "map-origin",
        html: h("span", { class: "map-origin__inner" },
          h("span", { class: "map-origin__dot" }),
          h("span", { class: "map-origin__label" }, "Point choisi")),
        iconSize: [32, 32],
        iconAnchor: [16, 16],
      }),
      draggable: true,
      autoPan: true,
      keyboard: false,
      title: "Point choisi : fais-le glisser pour le déplacer",
    }).addTo(this.map);
    this.originLatLng = L.latLng(origin.lat, origin.lng);

    this.markerLayer = L.layerGroup().addTo(this.map);
    this.map.fitBounds(this.circle.getBounds(), { padding: [24, 24] });

    this.originMarker.on("drag", (/** @type {any} */ e) => this.circle.setLatLng(e.target.getLatLng()));
    this.originMarker.on("dragend", (/** @type {any} */ e) => {
      const { lat, lng } = e.target.getLatLng();
      handlers.onPick({ lat, lng });
      this.originMarker.setLatLng(this.originLatLng);
      this.circle.setLatLng(this.originLatLng);
    });
    this.containerEl.addEventListener("keydown", (/** @type {KeyboardEvent} */ e) => {
      if (e.key !== "Enter" || e.target !== this.containerEl) return;
      const c = this.map.getCenter();
      handlers.onPick({ lat: c.lat, lng: c.lng });
    }, { signal });
    return "ready";
  }

  /** @param {ReadonlyArray<ReadonlyArray<number>>} outline */
  addAreaMask(outline) {
    const L = this.L;
    const brand = token("--color-brand");
    const world = [[-90, -180], [90, -180], [90, 180], [-90, 180]];
    L.polygon([world, outline], {
      stroke: false,
      fillColor: brand,
      fillOpacity: .35,
      interactive: false,
    }).addTo(this.map);
    L.polygon(outline, {
      color: brand,
      weight: 2,
      opacity: .7,
      fill: false,
      interactive: false,
    }).addTo(this.map);
  }

  addLocateControl() {
    const L = this.L;
    const onLocate = () => /** @type {MapInitOptions["handlers"]} */ (this.handlers).onLocate();
    const Locate = L.Control.extend({
      onAdd() {
        const button = h("button", {
          type: "button",
          class: "map-view__locate",
          title: "Me localiser",
          "aria-label": "Me localiser",
          onClick: onLocate,
        }, icon("locate-fixed"));
        const wrap = h("div", { class: "leaflet-bar map-view__locate-wrap" }, button);
        L.DomEvent.disableClickPropagation(wrap);
        return wrap;
      },
    });
    new Locate({ position: "topright" }).addTo(this.map);
  }

  destroy() {
    this.resizeObserver?.disconnect();
    this.resizeObserver = null;
    if (!this.map) return;
    removeMap(this.map);
    this.map = null;
  }

  /** @param {{ lat: number, lng: number }} point @param {number} radiusKm */
  setOrigin(point, radiusKm) {
    if (!this.isAvailable) return;
    const latlng = this.L.latLng(point.lat, point.lng);
    this.originLatLng = latlng;
    this.originMarker.setLatLng(latlng);
    this.circle.setLatLng(latlng);
    this.circle.setRadius(radiusKm * 1000);
    if (!this.map.getBounds().contains(latlng)) {
      this.map.fitBounds(this.circle.getBounds(), { padding: [24, 24] });
    }
  }

  /** @param {number} radiusKm */
  setRadius(radiusKm) {
    if (!this.isAvailable) return;
    this.circle.setRadius(radiusKm * 1000);
    this.map.fitBounds(this.circle.getBounds(), { padding: [24, 24] });
  }

  /** @param {import("../../../model/event/eventSearch.js").SearchItem} item @param {boolean} selected */
  pinFor(item, selected) {
    const size = selected ? 44 : 34;
    return this.L.divIcon({
      className: ["map-pin", categoryClass(colorCategoryOf(item.event)), selected && "map-pin--selected"]
        .filter(Boolean).join(" "),
      html: pinIcon({ size }),
      iconSize: [size, size],
      iconAnchor: [size / 2, size - 2],
      popupAnchor: [0, -size + 4],
    });
  }

  // clearLayers ferme la bulle ouverte : on la rouvre.
  /** @param {import("../../../model/event/eventSearch.js").SearchItem[]} items @param {string|null} [selectedId] */
  showEvents(items, selectedId = null) {
    if (!this.isAvailable) return;
    const wasOpen = this.markers.get(String(selectedId))?.marker.isPopupOpen() ?? false;
    this.markerLayer.clearLayers();
    this.markers.clear();
    this.selectedId = null;

    for (const item of items) {
      const { event } = item;
      if (!event.position) continue;
      const marker = this.L.marker([event.position.lat, event.position.lng], {
        icon: this.pinFor(item, false),
        keyboard: false,
        title: event.title,
        riseOnHover: true,
      });
      marker.bindPopup(() => renderEventPopup(item), {
        maxWidth: 320, autoPanPaddingTopLeft: [24, 72], autoPanPaddingBottomRight: [24, 24],
      });
      marker.on("click", () => /** @type {MapInitOptions["handlers"]} */ (this.handlers).onSelect(event.id));
      marker.addTo(this.markerLayer);
      this.markers.set(String(event.id), { marker, item });
    }
    if (selectedId !== null) this.select(selectedId, { openPopup: wasOpen });
  }

  /** @param {string|null} id @param {{ openPopup?: boolean }} [options] */
  select(id, { openPopup = true } = {}) {
    if (!this.isAvailable) return;
    const previous = this.markers.get(String(this.selectedId));
    if (previous) {
      previous.marker.setIcon(this.pinFor(previous.item, false));
      previous.marker.setZIndexOffset(0);
    }
    this.selectedId = id;
    const current = this.markers.get(String(id));
    if (!current) return;
    current.marker.setIcon(this.pinFor(current.item, true));
    current.marker.setZIndexOffset(1000);
    if (openPopup) current.marker.openPopup();
  }
}
