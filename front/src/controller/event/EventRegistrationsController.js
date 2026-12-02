import { isApiError } from "../../core/errors.js";
import { registrationsCsvName, registrationsCsvRows } from "../../model/domain/event/eventRegistrations.js";
import { fetchEventRegistrations } from "../../model/services/eventRegistrationsService.js";
import { CSV_BOM, toCsv } from "../../shared/csv.js";
import { EventRegistrationsView } from "../../view/event/registrations/EventRegistrationsView.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/mappers/event/eventRegistrationsMapper.js").EventRegistrations} EventRegistrations */

/** Suivi des inscrits d'un event par son createur (ou un admin) : liste, compteur, presence et export CSV. */
export class EventRegistrationsController {
  /** @param {{ view?: Pick<EventRegistrationsView, "isReady" | "bind" | "showLoading" | "endLoading" | "showError"
   *   | "showRegistrations" | "showForbidden" | "showNotFound" | "download">,
   * loadRegistrations?: typeof fetchEventRegistrations }} [options] */
  constructor({ view = new EventRegistrationsView(), loadRegistrations = fetchEventRegistrations } = {}) {
    this.view = view;
    this.loadRegistrations = loadRegistrations;
    this.loader = new PageLoader(view);
    /** @type {string|null} */
    this.id = null;
    /** @type {EventRegistrations|null} */
    this.page = null;
    this.started = false;
  }

  /** @param {{ id?: string|null, signal?: AbortSignal }} [options] */
  async start({ id = null, signal } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.loader = new PageLoader(this.view, { signal });
    this.id = id || null;
    this.view.bind({ onRetry: () => this.load(), onExport: () => this.exportCsv() }, signal);
    if (this.id === null) {
      this.view.showNotFound();
      return;
    }
    await this.load();
  }

  async load() {
    const id = this.id;
    if (id === null) return;
    await this.loader.run((signal) => this.loadRegistrations(id, { signal }), {
      onSuccess: (page) => {
        this.page = page;
        this.view.showRegistrations(page);
      },
      onError: (error) => {
        if (!isApiError(error)) return false;
        // Le handler global (app/boot.js) redirige deja vers la connexion : pas d'ecran d'erreur entre-temps.
        if (error.status === 401) return true;
        if (error.status === 403) this.view.showForbidden();
        else if (error.status === 404) this.view.showNotFound();
        else return false;
        return true;
      },
    });
  }

  /** Export du tableau affiche (bonus du ticket), sans nouvel appel au serveur. */
  exportCsv() {
    if (!this.page) return;
    this.view.download(registrationsCsvName(this.page), CSV_BOM + toCsv(registrationsCsvRows(this.page)));
  }
}
