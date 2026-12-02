import { isApiError } from "../../core/errors.js";
import { validateLegalPage } from "../../model/domain/legalPage.js";
import { fetchLegalPage, rejectedLegalFields, updateLegalPage } from "../../model/services/legalService.js";
import { LegalEditView } from "../../view/legal/LegalEditView.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/domain/legalPage.js").LegalType} LegalType */

/** Back-office des pages legales : le type (cgu | mentions) est le seul parametre. */
export class LegalEditController {
  /** @param {{ view?: Pick<LegalEditView, "isReady" | "bind" | "showTabs" | "readValues" | "showLoading" | "endLoading"
   *   | "showError" | "showPage" | "showPreview" | "showFieldErrors" | "showSubmitting" | "endSubmitting" | "showSubmitError"
   *   | "showAccessDenied" | "showSaved" | "showEdited">,
   * loadPage?: typeof fetchLegalPage, savePage?: typeof updateLegalPage }} [options] */
  constructor({ view = new LegalEditView(), loadPage = fetchLegalPage, savePage = updateLegalPage } = {}) {
    this.view = view;
    this.loadPage = loadPage;
    this.savePage = savePage;
    this.loader = new PageLoader(view);
    this.sender = this.senderFor(view);
    /** @type {LegalType} */
    this.type = "cgu";
    this.submitted = false;
    this.started = false;
    /** Contenu affiche dans l'apercu : une frappe dans le titre ne le reconstruit pas. */
    this.previewed = "";
  }

  /** @param {{ signal?: AbortSignal, type: LegalType }} options */
  async start({ signal, type }) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.type = type;
    this.loader = new PageLoader(this.view, { signal });
    this.sender = this.senderFor(this.view, signal);
    this.view.showTabs(type);
    this.view.bind({ onInput: () => this.refresh(), onSubmit: () => this.submit(), onRetry: () => this.load() }, signal);
    await this.load();
  }

  async load() {
    await this.loader.run((signal) => this.loadPage(this.type, { signal }), {
      onSuccess: (page) => {
        this.view.showPage(page);
        this.previewed = page.bodyMd;
      },
    });
  }

  /**
   * A chaque saisie : la confirmation d'un enregistrement precedent disparait, l'apercu suit le contenu (pas le titre),
   * les erreurs ne s'affichent en direct qu'apres un premier envoi.
   */
  refresh() {
    const values = this.view.readValues();
    this.view.showEdited();
    if (values.bodyMd !== this.previewed) {
      this.view.showPreview(values.bodyMd);
      this.previewed = values.bodyMd;
    }
    if (this.submitted) this.view.showFieldErrors(validateLegalPage(values));
  }

  async submit() {
    if (this.sender.busy) return;
    const values = this.view.readValues();
    this.submitted = true;
    const errors = validateLegalPage(values);
    this.view.showFieldErrors(errors, { focus: true });
    if (Object.keys(errors).length > 0) return;

    await this.sender.run((signal) => this.savePage(this.type, values, { signal }), {
      onSuccess: (page) => this.view.showSaved(page),
      onError: (error) => {
        if (!isApiError(error)) return false;
        if (error.status === 401 || error.status === 403) {
          this.view.showAccessDenied(error.status === 401 ? "login" : "forbidden");
          return true;
        }
        if (error.isValidation) {
          const fields = rejectedLegalFields(error);
          if (fields.length === 0) return false;
          this.view.showFieldErrors(Object.fromEntries(fields.map((field) => [field, "rejected"])), { focus: true });
          return true;
        }
        return false;
      },
    });
  }

  /**
   * @param {Pick<LegalEditView, "showSubmitting" | "endSubmitting" | "showSubmitError">} view
   * @param {AbortSignal} [signal]
   */
  senderFor(view, signal) {
    return new PageLoader({
      showLoading: () => view.showSubmitting(),
      endLoading: () => view.endSubmitting(),
      showError: (message) => view.showSubmitError(message),
    }, { signal });
  }
}
