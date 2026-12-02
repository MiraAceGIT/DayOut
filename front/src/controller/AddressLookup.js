import { MIN_ADDRESS_LENGTH, searchAddresses } from "../model/services/addressService.js";
import { LatestTask } from "../shared/LatestTask.js";

// Une requete 300 ms apres la derniere frappe, et seule la plus recente compte (les autres sont annulees).
const ADDRESS_DELAY_MS = 300;

/** @typedef {import("../model/mappers/addressMapper.js").AddressSuggestion} AddressSuggestion */

export class AddressLookup {
  /**
   * @param {{ onResults: (items: AddressSuggestion[], text: string) => void, onError: () => void,
   *   search?: typeof searchAddresses, delayMs?: number }} options
   */
  constructor({ onResults, onError, search = searchAddresses, delayMs = ADDRESS_DELAY_MS }) {
    this.onResults = onResults;
    this.onError = onError;
    this.search = search;
    this.delayMs = delayMs;
    this.tasks = new LatestTask();
    /** @type {ReturnType<typeof setTimeout>|null} */
    this.timer = null;
  }

  /** @param {string} text @param {{ lat: number, lng: number }} [near] */
  input(text, near) {
    this.cancel();
    const clean = text.trim();
    if (clean.length < MIN_ADDRESS_LENGTH) {
      this.onResults([], clean);
      return;
    }
    this.timer = setTimeout(() => {
      this.timer = null;
      void this.run(clean, near);
    }, Math.max(0, this.delayMs));
  }

  async run(text, near) {
    const task = this.tasks.start();
    try {
      const items = await this.search(text, { near, signal: task.signal });
      if (task.isCurrent()) this.onResults(items, text);
    } catch {
      // Une requete annulee (frappe suivante, sortie de page) n'est pas une erreur a afficher.
      if (task.isCurrent()) this.onError();
    }
  }

  cancel() {
    if (this.timer !== null) {
      clearTimeout(this.timer);
      this.timer = null;
    }
    this.tasks.cancel();
  }
}
