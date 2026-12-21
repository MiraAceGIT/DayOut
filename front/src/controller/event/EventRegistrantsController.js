import { fetchEventRegistrants } from "../../model/eventRegistration/eventRegistrationService.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/eventRegistration/eventRegistration.js").EventRegistrants} EventRegistrants */

/**
 * Suivi des inscrits d'un de mes evenements (SCRUM-77), ouvert depuis « Mes evenements » : `?id=` de l'evenement.
 * Createur de l'evenement ou admin : l'API repond 403 / 404 aux autres, affiches comme toute erreur de chargement.
 */
export class EventRegistrantsController {
  /**
   * @param {{ view: Pick<import("../../view/event/EventRegistrantsView.js").EventRegistrantsView, "isReady" | "bind"
   *     | "showLoading" | "endLoading" | "showError" | "showRegistrants" | "exportCsv">,
   *   id: string | null, fetchRegistrants?: typeof fetchEventRegistrants }} options
   */
  constructor({ view, id, fetchRegistrants = fetchEventRegistrants }) {
    this.view = view;
    this.id = id;
    this.fetchRegistrants = fetchRegistrants;
    /** @type {EventRegistrants | null} */
    this.registrants = null;
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  async start({ signal } = {}) {
    if (!this.view.isReady) return;
    const id = this.id;
    if (!id) {
      this.view.showError("Événement introuvable.");
      return;
    }
    this.view.bind({ onExport: () => this.export() }, signal);
    await new PageLoader(this.view, { signal }).run((s) => this.fetchRegistrants(id, { signal: s }), {
      onSuccess: (registrants) => {
        this.registrants = registrants;
        this.view.showRegistrants(registrants);
      },
    });
  }

  /** Export CSV de la liste affichee. */
  export() {
    if (this.registrants && this.registrants.items.length > 0) this.view.exportCsv(this.registrants);
  }
}
