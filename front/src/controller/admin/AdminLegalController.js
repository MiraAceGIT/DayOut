import { isApiError } from "../../core/errors.js";
import { routeUrl } from "../../core/routes.js";
import { EDITABLE_LEGAL_PAGES, editableLegalSlug, validateLegalUpdate } from "../../model/legal/legalRules.js";
import { fetchLegalPage, updateLegalPage } from "../../model/legal/legalService.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../view/admin/AdminLegalView.js").LegalValues} LegalValues */

const ADMIN_LEGAL_PATH = "/admin/legal";

/**
 * Back-office des pages legales (SCRUM-80 : CGU) : une seule page, `?page=` choisit le document (un onglet par page).
 * Reservee aux admins par la garde de route ; un 401 passe par le handler global (retour a /login).
 */
export class AdminLegalController {
  /**
   * @param {{ view: Pick<import("../../view/admin/AdminLegalView.js").AdminLegalView, "isReady" | "bind" | "showTabs" | "readValues"
   *   | "showPage" | "showPreview" | "showFieldErrors" | "showEdited" | "showSubmitting" | "endSubmitting" | "showSaved"
   *   | "showSubmitError" | "showLoading" | "endLoading" | "showError">,
   *   params?: URLSearchParams, api?: { fetch: typeof fetchLegalPage, update: typeof updateLegalPage } }} options
   */
  constructor({ view, params = new URLSearchParams(), api = { fetch: fetchLegalPage, update: updateLegalPage } }) {
    this.view = view;
    this.api = api;
    this.slug = editableLegalSlug(params.get("page"));
    this.loader = new PageLoader(view);
    this.sender = this.senderFor();
    this.submitted = false;
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  async start({ signal } = {}) {
    if (!this.view.isReady || signal?.aborted) return;
    this.loader = new PageLoader(this.view, { signal });
    this.sender = this.senderFor(signal);
    this.view.showTabs(EDITABLE_LEGAL_PAGES.map(({ slug, label }) => ({ label, href: adminLegalUrl(slug), current: slug === this.slug })));
    this.view.bind({ onInput: () => this.refresh(), onSubmit: () => this.submit(), onRetry: () => this.load() }, signal);
    await this.load();
  }

  async load() {
    const publicPath = /** @type {string} */ (EDITABLE_LEGAL_PAGES.find(({ slug }) => slug === this.slug)?.publicPath);
    await this.loader.run((signal) => this.api.fetch(this.slug, { signal }), {
      onSuccess: (page) => this.view.showPage(page, publicPath),
    });
  }

  /** A chaque saisie : apercu a jour ; les erreurs ne s'affichent en direct qu'apres un premier envoi. */
  refresh() {
    const values = this.view.readValues();
    this.view.showEdited();
    this.view.showPreview(values);
    if (this.submitted) this.view.showFieldErrors(validateLegalUpdate(values));
  }

  async submit() {
    if (this.sender.busy) return;
    const values = this.view.readValues();
    this.submitted = true;
    const errors = validateLegalUpdate(values);
    this.view.showFieldErrors(errors, { focus: true });
    if (Object.keys(errors).length > 0) return;

    await this.sender.run((signal) => this.api.update(this.slug, values, { signal }), {
      // Texte encore modifie pendant l'envoi : la version enregistree n'est pas celle affichee, on le dit.
      onSuccess: (page) => this.view.showSaved(page, { stale: !sameValues(values, this.view.readValues()) }),
      onError: (error) => {
        if (!isApiError(error) || !error.isValidation || !error.details) return false;
        this.view.showFieldErrors(/** @type {Record<string, string>} */ (error.details), { focus: true });
        return true;
      },
    });
  }

  /** Envoi : meme enchainement que le chargement, affiche sur le bouton sans masquer le formulaire. @param {AbortSignal} [signal] */
  senderFor(signal) {
    return new PageLoader({
      showLoading: () => this.view.showSubmitting(),
      endLoading: () => this.view.endSubmitting(),
      showError: (message) => this.view.showSubmitError(message),
    }, { signal });
  }
}

/** @param {LegalValues} a @param {LegalValues} b */
function sameValues(a, b) {
  return a.title === b.title && a.content === b.content;
}

/** @param {string} slug */
function adminLegalUrl(slug) {
  const url = new URL(routeUrl(ADMIN_LEGAL_PATH));
  url.searchParams.set("page", slug);
  return url.href;
}
