// Cles = codes de rejet de core/geolocation.js.
const LOCATE_ERRORS = {
  denied: "Tu as refusé l'accès à ta position. Fais glisser le point sur la carte pour en choisir un.",
  unsupported: "Ton navigateur ne permet pas de te localiser. Fais glisser le point sur la carte pour en choisir un.",
  timeout: "Ta position met trop de temps à arriver. Réessaie ou fais glisser le point sur la carte.",
  unavailable: "Ta position est introuvable pour le moment. Fais glisser le point sur la carte pour en choisir un.",
};

export class MapStatus {
  constructor(statusEl) {
    this.statusEl = statusEl;
  }

  show(message) {
    if (this.statusEl) this.statusEl.textContent = message;
  }

  clear() {
    this.show("");
  }

  unavailable() {
    this.show("La carte n'a pas pu être chargée. La liste des événements reste disponible.");
  }

  pickUnavailable() {
    this.show("La carte est indisponible : le point ne peut pas être changé pour le moment.");
  }

  pickHint() {
    this.show("Fais glisser le point pour le déplacer, ou appuie sur Entrée pour le placer au centre de la carte.");
  }

  locating() {
    this.show("Recherche de ta position…");
  }

  located() {
    this.show("Point placé sur ta position.");
  }

  outOfArea(areaName, from) {
    this.show(from === "device"
      ? `Tu sembles être hors ${areaName} : DayOut ne couvre que cette région. Fais glisser le point sur la carte pour en choisir un.`
      : `DayOut ne couvre que l'${areaName} : choisis un point dans la région.`);
  }

  locateFailed(code) {
    this.show(LOCATE_ERRORS[code] ?? LOCATE_ERRORS.unavailable);
  }
}
