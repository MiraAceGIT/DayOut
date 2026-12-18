import { routeUrl } from "../../core/routes.js";
import { LiveStatus } from "../components/liveStatus/LiveStatus.js";
import { renderSearchBox } from "../components/searchBox/searchBox.js";
import { DateRange } from "../components/dateRange/dateRange.js";
import { bindTabs } from "../components/tabs/tabs.js";
import { FilterChips } from "./filters/FilterChips.js";
import { PanelResizer } from "./panelResizer/PanelResizer.js";
import { PointCard } from "./pointCard/PointCard.js";
import { ResultsList } from "./resultsList/ResultsList.js";
import { SuggestionsList } from "./suggestions/SuggestionsList.js";
import { emptyMessage, resultsMessage } from "./homeMessages.js";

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
    this.resetEl = /** @type {HTMLButtonElement} */ (root.querySelector("#home-reset"));
    this.sortEl = /** @type {HTMLSelectElement} */ (root.querySelector("#home-sort"));
    this.dates = new DateRange(root, "home");
    this.empty = {
      box: /** @type {HTMLElement} */ (root.querySelector("#home-empty")),
      text: /** @type {HTMLElement} */ (root.querySelector("#home-empty-text")),
      reset: /** @type {HTMLButtonElement} */ (root.querySelector("#home-empty-reset")),
      widen: /** @type {HTMLButtonElement} */ (root.querySelector("#home-empty-widen")),
    };
    /** @type {number | null} */
    this.widerRadiusKm = null;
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
      && this.statusEl && this.errorEl && this.listEl && this.suggestions.isReady && this.resetEl && this.sortEl && this.dates.isReady
      && Object.values(this.empty).every(Boolean));
  }

  /**
   * @param {{ onRadius: (km: number) => void, onFilter: (name: string, on: boolean) => void,
   *   onPeriod: (period: string | null) => void, onDates: (start: string | null, end: string | null) => void, onSort: (sort: string) => void, onResetFilters: () => void,
   *   onCategory: (slug: string, on: boolean) => void, onSelect: (id: string) => void,
   *   onAddressInput: (text: string) => void, onAddressChoose: (item: AddressSuggestion) => void,
   *   onAddressCancel: () => void }} handlers
   * @param {AbortSignal} [signal]
   */
  bind({
    onRadius, onFilter, onPeriod, onDates, onSort, onResetFilters, onCategory, onSelect, onAddressInput, onAddressChoose, onAddressCancel,
  }, signal) {
    this.onSelect = onSelect;
    bindTabs(this.tabs, { root: this.root, signal });
    if (this.registerLink) this.registerLink.href = routeUrl("/register");
    this.point.bind({ onRadius, onAddressInput, onAddressChoose, onAddressCancel }, signal);
    this.filters.bind({ onFilter, onPeriod, onCategory }, signal);
    this.sortEl.addEventListener("change", () => onSort(this.sortEl.value), { signal });
    this.dates.bind(onDates, signal);
    this.resetEl.addEventListener("click", onResetFilters, { signal });
    this.empty.reset.addEventListener("click", onResetFilters, { signal });
    this.empty.widen.addEventListener("click", () => {
      if (this.widerRadiusKm !== null) onRadius(this.widerRadiusKm);
    }, { signal });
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

  /**
   * @param {import("../../model/event/eventFilterParams.js").FilterState} filters
   * @param {import("../../model/mapSearch/MapSearch.js").FilterCounts} counts
   * @param {number} active nombre de filtres actifs
   */
  showFilters(filters, counts, active) {
    this.filters.sync(filters, counts);
    this.sortEl.value = filters.sort;
    this.dates.set(filters);
    this.resetEl.hidden = active === 0;
    this.resetEl.textContent = `Effacer les filtres (${active})`;
  }

  /** @param {{ shown: boolean, activeFilters: number, widerRadiusKm: number | null }} state */
  showEmpty({ shown, activeFilters, widerRadiusKm }) {
    this.widerRadiusKm = widerRadiusKm;
    this.empty.box.hidden = !shown;
    if (!shown) return;
    this.empty.text.textContent = emptyMessage({ activeFilters, widerRadiusKm });
    this.empty.reset.hidden = activeFilters === 0;
    this.empty.widen.hidden = widerRadiusKm === null;
    this.empty.widen.textContent = `Élargir à ${widerRadiusKm} km`;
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
    this.empty.box.hidden = true;
    this.status.set("");
    if (this.countEl) this.countEl.textContent = "0";
    this.errorEl.textContent = message;
    this.suggestions.showError(message);
  }
}
