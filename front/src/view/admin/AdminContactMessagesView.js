import { routeUrl } from "../../core/routes.js";
import { h } from "../../shared/dom.js";
import { formatDate } from "../../shared/format.js";
import { excerpt, handledLabel, MESSAGES_LOADING, messagesRange, subjectLabel } from "./adminContactMessages.js";

/** @typedef {import("../../model/contact/contactMapper.js").ContactMessage} ContactMessage */
/** @typedef {import("../../model/contact/contactMapper.js").ContactMessagePage} ContactMessagePage */

export class AdminContactMessagesView {
  /** @param {ParentNode} root */
  constructor(root) {
    this.table = /** @type {HTMLElement} */ (root.querySelector("#admin-contact-table"));
    this.rows = /** @type {HTMLElement} */ (root.querySelector("#admin-contact-rows"));
    this.pages = /** @type {HTMLElement} */ (root.querySelector("#admin-contact-pages"));
    this.status = /** @type {HTMLElement} */ (root.querySelector("#admin-status"));
    this.error = /** @type {HTMLElement} */ (root.querySelector("#admin-error"));
  }

  get isReady() {
    return Boolean(this.table && this.rows && this.pages && this.status && this.error);
  }

  showLoading() {
    this.table.setAttribute("aria-busy", "true");
    this.status.textContent = MESSAGES_LOADING;
    this.error.textContent = "";
  }

  endLoading() {
    this.table.setAttribute("aria-busy", "false");
  }

  /** @param {ContactMessagePage} page */
  showMessages(page) {
    this.rows.replaceChildren(...page.items.map((message) => this.row(message)));
    this.status.textContent = messagesRange(page.offset, page.items.length, page.total);
    const link = (/** @type {number} */ offset, /** @type {string} */ label) => {
      const url = new URL(routeUrl("/admin/contact-messages"));
      url.searchParams.set("offset", String(offset));
      return h("a", { class: "button button--secondary button--small", href: url.href }, label);
    };
    this.pages.replaceChildren(h("span", {},
      page.offset > 0 ? link(Math.max(0, page.offset - page.limit), "Précédent") : null,
      page.hasMore ? link(page.offset + page.limit, "Suivant") : null));
  }

  /** @param {ContactMessage} message */
  row(message) {
    const detail = new URL(routeUrl("/admin/contact-message"));
    detail.searchParams.set("id", message.id);
    return h("tr", {},
      h("td", {}, h("span", { class: `pill ${message.handled ? "pill--success" : "pill--warning"}` }, handledLabel(message))),
      h("td", {}, formatDate(message.createdAt)),
      h("td", {}, message.name),
      h("td", {}, message.email),
      h("td", {}, subjectLabel(message.subject)),
      h("td", {}, h("a", { class: "admin-table__link", href: detail.href }, excerpt(message.message))),
    );
  }

  /** @param {string} message */
  showError(message) {
    this.status.textContent = "";
    this.error.textContent = message;
  }
}
