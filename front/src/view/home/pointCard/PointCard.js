import { formatCoordinates } from "../../../shared/format.js";
import { AddressSearch } from "./AddressSearch.js";

/** @type {Record<string, string>} */
const SOURCE_LABELS = {
  device: "Ta position",
};

export class PointCard {
  /** @param {ParentNode} root */
  constructor(root) {
    this.radiusEl = /** @type {HTMLInputElement} */ (root.querySelector("#home-radius"));
    this.radiusOut = /** @type {HTMLElement} */ (root.querySelector("#home-radius-value"));
    this.address = new AddressSearch({
      formEl:   /** @type {HTMLFormElement} */ (root.querySelector("#home-address")),
      inputEl:  /** @type {HTMLInputElement} */ (root.querySelector("#home-address-input")),
      listEl:   /** @type {HTMLElement} */ (root.querySelector("#home-address-list")),
      statusEl: /** @type {HTMLElement} */ (root.querySelector("#home-address-status")),
    });
  }

  get isReady() {
    return Boolean(this.address.isReady && this.radiusEl && this.radiusOut);
  }

  /**
   * @param {{ onRadius: (km: number) => void, onAddressInput: (text: string) => void,
   *   onAddressChoose: (item: import("../../../model/address/addressMapper.js").AddressSuggestion) => void,
   *   onAddressCancel: () => void }} handlers
   * @param {AbortSignal} [signal]
   */
  bind({ onRadius, onAddressInput, onAddressChoose, onAddressCancel }, signal) {
    this.radiusEl.addEventListener("input", () => onRadius(Number(this.radiusEl.value)), { signal });
    this.address.bind({ onInput: onAddressInput, onChoose: onAddressChoose, onCancel: onAddressCancel }, signal);
  }

  /** @param {import("../../../model/mapSearch/MapSearch.js").Origin} point */
  setOrigin(point) {
    this.address.setValue(point.label
      || SOURCE_LABELS[point.source]
      || `Point sur la carte (${formatCoordinates(point)})`);
  }

  /** @param {number} km */
  setRadius(km) {
    const min = Number(this.radiusEl.min) || 0;
    const max = Number(this.radiusEl.max) || 100;
    this.radiusEl.value = String(km);
    this.radiusEl.setAttribute("aria-valuetext", `${km} km`);
    this.radiusEl.style.setProperty("--range-progress", `${((km - min) / (max - min)) * 100}%`);
    this.radiusOut.textContent = `${km} km`;
  }
}
