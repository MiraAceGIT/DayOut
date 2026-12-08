import { isApiError, messageFor } from "../core/errors.js";
import { fetchLegalPage } from "../model/legal/legalService.js";
import { LegalView } from "../view/legal/LegalView.js";
import { PageLoader } from "./PageLoader.js";

export class LegalController {
  /**
   * @param {{ view?: LegalView, loadPage?: typeof fetchLegalPage }} [deps]
   */
  constructor({ view = new LegalView(), loadPage = fetchLegalPage } = {}) {
    this.view = view;
    this.loadPage = loadPage;
    this.started = false;
    this.slug = "";
    this.loader = new PageLoader(view);
  }

  /**
   * @param {{ slug: string, signal?: AbortSignal }} params
   */
  async start({ slug, signal }) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.slug = slug;
    this.loader = new PageLoader(this.view, { signal });
    this.view.bind({ onRetry: () => this.load() }, signal);
    await this.load();
  }

  async load() {
    await this.loader.run(
      (signal) => this.loadPage(this.slug, { signal }),
      {
        onSuccess: (page) => this.view.showPage(page),
        onError: (err) => {
          if (isApiError(err) && err.status === 404) {
            this.view.showError("Document juridique introuvable.");
            return true;
          }
          this.view.showError(messageFor(err));
          return true;
        },
      },
    );
  }
}
