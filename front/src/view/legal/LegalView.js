import { h } from "../../shared/dom.js";
import { formatLastUpdated } from "./legalMessages.js";

/** @typedef {import("../../model/legal/legalMapper.js").LegalPage} LegalPage */

/**
 * @param {string} markdown
 * @returns {HTMLElement[]}
 */
function renderMarkdownBlocks(markdown) {
  const lines = String(markdown || "").split(/\r?\n/);
  /** @type {HTMLElement[]} */
  const blocks = [];
  /** @type {string[]} */
  let listItems = [];

  const flushList = () => {
    if (listItems.length > 0) {
      blocks.push(
        h("ul", { class: "legal-page__list" },
          listItems.map((itemText) => h("li", {}, itemText)),
        ),
      );
      listItems = [];
    }
  };

  for (const rawLine of lines) {
    const line = rawLine.trim();
    if (!line) {
      flushList();
      continue;
    }
    if (line.startsWith("## ")) {
      flushList();
      blocks.push(h("h2", { class: "legal-page__subheading" }, line.slice(3).trim()));
    } else if (line.startsWith("# ")) {
      flushList();
      blocks.push(h("h1", { class: "legal-page__heading" }, line.slice(2).trim()));
    } else if (line.startsWith("- ")) {
      listItems.push(line.slice(2).trim());
    } else {
      flushList();
      blocks.push(h("p", { class: "legal-page__paragraph" }, line));
    }
  }
  flushList();

  return blocks;
}

export class LegalView {
  /**
   * @param {ParentNode} [root]
   */
  constructor(root = document) {
    this.statusEl = /** @type {HTMLElement} */ (root.querySelector("#legal-status"));
    this.errorEl = /** @type {HTMLElement} */ (root.querySelector("#legal-error"));
    this.retryBtn = /** @type {HTMLButtonElement} */ (root.querySelector("#legal-retry"));
    this.articleEl = /** @type {HTMLElement} */ (root.querySelector("#legal-article"));
    this.titleEl = /** @type {HTMLElement} */ (root.querySelector("#legal-title"));
    this.updatedAtEl = /** @type {HTMLElement} */ (root.querySelector("#legal-updated-at"));
    this.bodyEl = /** @type {HTMLElement} */ (root.querySelector("#legal-body"));
  }

  get isReady() {
    return Boolean(
      this.statusEl &&
      this.errorEl &&
      this.retryBtn &&
      this.articleEl &&
      this.titleEl &&
      this.updatedAtEl &&
      this.bodyEl,
    );
  }

  /**
   * @param {{ onRetry: () => void }} handlers
   * @param {AbortSignal} [signal]
   */
  bind({ onRetry }, signal) {
    this.retryBtn.addEventListener("click", onRetry, { signal });
  }

  showLoading() {
    this.articleEl.setAttribute("aria-busy", "true");
    this.articleEl.hidden = true;
    this.errorEl.textContent = "";
    this.retryBtn.hidden = true;
    this.statusEl.textContent = "Chargement en cours…";
  }

  endLoading() {
    this.articleEl.setAttribute("aria-busy", "false");
  }

  /**
   * @param {LegalPage} page
   */
  showPage(page) {
    this.statusEl.textContent = "";
    this.errorEl.textContent = "";
    this.retryBtn.hidden = true;
    this.titleEl.textContent = page.title;
    this.updatedAtEl.textContent = formatLastUpdated(page.updatedAt);
    this.bodyEl.replaceChildren(...renderMarkdownBlocks(page.content));
    this.articleEl.hidden = false;
  }

  /**
   * @param {string} message
   */
  showError(message) {
    this.statusEl.textContent = "";
    this.articleEl.hidden = true;
    this.errorEl.textContent = message;
    this.retryBtn.hidden = false;
  }
}
