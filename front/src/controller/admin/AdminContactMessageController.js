import { isApiError } from "../../core/errors.js";
import { fetchContactMessage, markContactMessageHandled } from "../../model/contact/contactAdminService.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {Pick<import("../../view/admin/AdminContactMessageView.js").AdminContactMessageView,
 *   "isReady" | "bind" | "showLoading" | "endLoading" | "showMessage" | "showHandling" | "showHandled" | "showNotFound" | "showError"
 * >} AdminContactMessageViewPort */

/** Detail d'un message (`?id=`) et bouton « Marquer comme traite ». */
export class AdminContactMessageController {
  /**
   * @param {{ view: AdminContactMessageViewPort, id: string|null,
   *   load?: typeof fetchContactMessage, markHandled?: typeof markContactMessageHandled }} options
   */
  constructor({ view, id, load = fetchContactMessage, markHandled = markContactMessageHandled }) {
    this.view = view;
    this.id = id;
    this.load = load;
    this.markHandled = markHandled;
    this.loader = new PageLoader(view);
    this.handler = new PageLoader(this.handlingView());
    this.started = false;
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  async start({ signal } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.loader = new PageLoader(this.view, { signal });
    this.handler = new PageLoader(this.handlingView(), { signal });
    if (this.id === null) {
      this.view.showNotFound();
      return;
    }
    const id = this.id;
    this.view.bind({ onHandle: () => this.handle(id) }, signal);
    await this.loader.run((s) => this.load(id, { signal: s }), {
      onSuccess: (message) => this.view.showMessage(message),
      onError: (error) => this.notFound(error),
    });
  }

  /** @param {string} id */
  async handle(id) {
    await this.handler.run((s) => this.markHandled(id, { signal: s }), {
      onSuccess: (message) => this.view.showHandled(message),
      onError: (error) => this.notFound(error),
    });
  }

  /** @param {unknown} error @returns {boolean} true si traitee ici */
  notFound(error) {
    if (!isApiError(error) || error.status !== 404) return false;
    this.view.showNotFound();
    return true;
  }

  /** Pendant l'enregistrement : seul le bouton change, le message reste affiche. */
  handlingView() {
    const view = this.view;
    return { showLoading: () => view.showHandling(), endLoading: () => {}, showError: (/** @type {string} */ m) => view.showError(m) };
  }
}
