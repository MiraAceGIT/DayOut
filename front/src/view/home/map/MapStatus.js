import { ownValue } from "../../../shared/lookup.js";

const LOCATE_ERRORS = {
  denied: "Tu as refusé l'accès à ta position. Fais glisser le point sur la carte pour en choisir un.",
  unsupported: "Ton navigateur ne permet pas de te localiser. Fais glisser le point sur la carte pour en choisir un.",
  timeout: "Ta position met trop de temps à arriver. Réessaie ou fais glisser le point sur la carte.",
  unavailable: "Ta position est introuvable pour le moment. Fais glisser le point sur la carte pour en choisir un.",
};

export class MapStatus {
  /** @param {HTMLElement|null} statusEl */
  constructor(statusEl) {
    this.statusEl = statusEl;
  }

  /** @param {string} message */
  show(message) {
    if (this.statusEl) this.statusEl.textContent = message;
  }

  clear() {
    this.show("");
  }

  unavailable() {
    this.show("La carte n'a pas pu être chargée. La liste des événements reste disponible.");
  }

  locating() {
    this.show("Recherche de ta position…");
  }

  located() {
    this.show("Point placé sur ta position.");
  }

  /** @param {string} areaName @param {string} from */
  outOfArea(areaName, from) {
    this.show(from === "device"
      ? `Tu sembles être hors ${areaName} : DayOut ne couvre que cette région. Fais glisser le point sur la carte pour en choisir un.`
      : `DayOut ne couvre que l'${areaName} : choisis un point dans la région.`);
  }

  /** @param {string|undefined} code */
  locateFailed(code) {
    this.show(ownValue(LOCATE_ERRORS, code) ?? LOCATE_ERRORS.unavailable);
  }
}
