import { searchFaq } from "../model/faq/faqSearch.js";
import { fetchFaq } from "../model/faq/faqService.js";
import { PageLoader } from "./PageLoader.js";

/** @typedef {import("../model/faq/faqMapper.js").FaqEntry} FaqEntry */

/** @typedef {Pick<import("../view/faq/FaqView.js").FaqView,
 *   "isReady" | "bind" | "showLoading" | "endLoading" | "showEntries" | "showError"
 * >} FaqViewPort */

export class FaqController {
  /** @param {{ view: FaqViewPort,
   * loadFaq?: typeof fetchFaq }} options */
  constructor({ view, loadFaq = fetchFaq }) {
    this.view = view;
    this.loadFaq = loadFaq;
    this.loader = new PageLoader(view);
    /** @type {AbortSignal | undefined} */
    this.signal = undefined;
    /** @type {FaqEntry[]} */
    this.entries = [];
    this.query = "";
    this.started = false;
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  async start({ signal } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.signal = signal;
    this.loader = new PageLoader(this.view, { signal });
    this.view.bind({ onRetry: () => this.load(), onQuery: (query) => this.filter(query) }, signal);
    await this.load();
  }

  async load() {
    await this.loader.run((signal) => this.loadFaq({ signal }), {
      onSuccess: (entries) => {
        this.entries = entries;
        this.render();
      },
    });
  }

  /** @param {string} query */
  filter(query) {
    this.query = query;
    if (!this.loader.busy) this.render();
  }

  render() {
    this.view.showEntries(searchFaq(this.entries, this.query), { query: this.query, total: this.entries.length }, this.signal);
  }
}
