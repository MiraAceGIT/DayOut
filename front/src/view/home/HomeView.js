import { routeUrl } from "../../core/routes.js";
import { LiveStatus } from "../components/liveStatus/LiveStatus.js";
import { renderSearchBox } from "../components/searchBox/searchBox.js";
import { bindTabs } from "../components/tabs/tabs.js";
import { FilterChips } from "./filters/FilterChips.js";
import { PanelResizer } from "./panelResizer/PanelResizer.js";
import { PointCard } from "./pointCard/PointCard.js";
import { ResultsList } from "./resultsList/ResultsList.js";
import { SuggestionsList } from "./suggestions/SuggestionsList.js";
import { resultsMessage } from "./homeMessages.js";

/** @typedef {import("../../model/address/addressMapper.js").AddressSuggestion} AddressSuggestion */

const STATUS_DELAY_MS = 400;

export class HomeView {
  /** @param {ParentNode} [root] */
  constructor(root = document) {
    this.root = root;
    root.querySelector("#home-search-slot")?.replaceChildren(renderSearchBox({ id: "home-search" }));
    /** @type {HTMLElement[]} */
    this.tabs      = [...root.querySelectorAll('#home-tabs [role="tab"]')].map((el) => /** @type {HTMLElement} */ (el));
    this.countEl   = root.querySelector("#home-nearby-count");
    this.errorEl   = /** @type {HTMLElement} */ (root.querySelector("#home-error"));
    this.statusEl  = /** @type {HTMLElement} */ (root.querySelector("#home-status"));
    this.listEl    = /** @type {HTMLElement} */ (root.querySelector("#home-list"));
    this.registerLink = /** @type {HTMLAnchorElement|null} */ (root.querySelector("#home-register-link"));
    this.point = new PointCard(root);
    this.panel = new PanelResizer(root);
    this.filters = new FilterChips({
      filtersEl:    /** @type {HTMLElement} */ (root.querySelector("#home-filters")),
      categoriesEl: /** @type {HTMLElement} */ (root.querySelector("#home-categories")),
    });
    this.results = new ResultsList(this.listEl);
    this.suggestions = new SuggestionsList({
      listEl: /** @type {HTMLElement} */ (root.querySelector("#home-suggestions")),
      statusEl: /** @type {HTMLElement} */ (root.querySelector("#home-suggestions-status")),
      errorEl: /** @type {HTMLElement} */ (root.querySelector("#home-suggestions-error")),
    });
    this.status = new LiveStatus(this.statusEl);
    /** @type {(id: string) => void} */
    this.onSelect = () => {};
  }

  get isReady() {
    return Boolean(this.tabs.length && this.point.isReady && this.filters.isReady
      && this.statusEl && this.errorEl && this.listEl && this.suggestions.isReady);
  }

  /**
   * @param {{ onRadius: (km: number) => void, onFilter: (name: string, on: boolean) => void,
   *   onCategory: (slug: string, on: boolean) => void, onSelect: (id: string) => void,
   *   onAddressInput: (text: string) => void, onAddressChoose: (item: AddressSuggestion) => void,
   *   onAddressCancel: () => void }} handlers
   * @param {AbortSignal} [signal]
   */
  bind({ onRadius, onFilter, onCategory, onSelect, onAddressInput, onAddressChoose, onAddressCancel }, signal) {
    this.onSelect = onSelect;
    bindTabs(this.tabs, { root: this.root, signal });
    if (this.registerLink) this.registerLink.href = routeUrl("/register");
    this.point.bind({ onRadius, onAddressInput, onAddressChoose, onAddressCancel }, signal);
    this.filters.bind({ onFilter, onCategory }, signal);
    this.panel.bind(signal);
    signal?.addEventListener("abort", () => this.status.cancel(), { once: true });
  }

  /** @param {import("../../model/mapSearch/MapSearch.js").Origin} point */
  setOrigin(point) {
    this.point.setOrigin(point);
  }

  /** @param {number} km */
  setRadius(km) {
    this.point.setRadius(km);
  }

  /** @param {AddressSuggestion[]} items @param {string} text */
  showAddressSuggestions(items, text) {
    this.point.address.showSuggestions(items, text);
  }

  showAddressError() {
    this.point.address.showError();
  }

  /** @param {import("../../model/event/event.js").Category[]} categories @param {Set<string>} active */
  renderCategoryFilters(categories, active) {
    this.filters.renderCategories(categories, active);
  }

  showLoading() {
    this.errorEl.textContent = "";
    this.results.setBusy(true);
    this.status.set("Chargement des événements…");
    this.suggestions.showLoading();
  }

  endLoading() {
    this.results.setBusy(false);
    this.suggestions.setBusy(false);
  }

  /** @param {import("./homeMessages.js").SearchSummary} result @param {string|null} [selectedId] */
  showResults(result, selectedId = null) {
    this.results.render(result.items, { selectedId, keyword: result.keyword, onSelect: (id) => this.onSelect(id) });
    if (this.countEl) this.countEl.textContent = String(result.inCircle);
    this.status.set(resultsMessage(result), { delay: STATUS_DELAY_MS });
  }

  /** @param {string|null} id @param {{ scroll?: boolean }} options */
  markSelected(id, options) {
    this.results.markSelected(id, options);
  }

  /** @param {import("../../model/event/event.js").Event[]} events */
  showSuggestions(events) {
    this.suggestions.render(events);
  }

  /** @param {string} message */
  showError(message) {
    this.results.clear();
    this.status.set("");
    if (this.countEl) this.countEl.textContent = "0";
    this.errorEl.textContent = message;
    this.suggestions.showError(message);
  }
}
