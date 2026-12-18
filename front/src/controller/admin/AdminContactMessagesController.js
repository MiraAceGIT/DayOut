import { fetchContactMessages } from "../../model/contact/contactAdminService.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {Pick<import("../../view/admin/AdminContactMessagesView.js").AdminContactMessagesView,
 *   "isReady" | "showLoading" | "endLoading" | "showMessages" | "showError"
 * >} AdminContactMessagesViewPort */

/** Liste paginee par l'adresse (`?offset=`) : non traites d'abord. */
export class AdminContactMessagesController {
  /** @param {{ view: AdminContactMessagesViewPort, params: URLSearchParams, load?: typeof fetchContactMessages }} options */
  constructor({ view, params, load = fetchContactMessages }) {
    this.view = view;
    this.params = params;
    this.load = load;
    this.started = false;
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  async start({ signal } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    await new PageLoader(this.view, { signal }).run((s) => this.load(this.params, { signal: s }), {
      onSuccess: (page) => this.view.showMessages(page),
    });
  }
}
