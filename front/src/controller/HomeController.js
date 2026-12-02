import { MAX_PAGE_LIMIT } from "../core/apiLimits.js";
import { isApiError, messageFor } from "../core/errors.js";
import { currentPosition } from "../core/geolocation.js";
import { COVERAGE_AREA } from "../model/domain/coverageArea/coverageArea.js";
import { cleanKeyword } from "../model/domain/keyword.js";
import { normalizePageLimit } from "../model/mappers/pageQueryMapper.js";
import { reverseGeocode as reverseGeocodeIgn, searchAddresses as searchAddressesInArea } from "../model/services/addressService.js";
import { fetchUpcomingEvents } from "../model/services/eventService.js";
import { MapSearch } from "../model/state/MapSearch.js";
import { SearchBox } from "../view/components/searchBox/searchBox.js";
import { HomeView } from "../view/home/HomeView.js";
import { MapView } from "../view/home/map/MapView.js";
import { LatestTask } from "../shared/LatestTask.js";
import { AddressLookup } from "./AddressLookup.js";
import { OriginPicker } from "./OriginPicker.js";

const RADIUS_RELOAD_DELAY_MS = 220;

// Point choisi pendant la session (memoire seulement, rien dans le stockage du navigateur) :
// revenir sur la carte le reprend au lieu de relancer la geolocalisation et le geocodage.
export const homeSession = { origin: /** @type {null | { lat: number, lng: number, label?: string, source?: string }} */ (null) };

export class HomeController {
  constructor({
    view = new HomeView(),
    map = new MapView(),
    searchBox = new SearchBox(),
    state = new MapSearch(),
    loadEvents = fetchUpcomingEvents,
    getPosition = currentPosition,
    searchAddresses = searchAddressesInArea,
    reverseGeocode = reverseGeocodeIgn,
    limit = MAX_PAGE_LIMIT,
    session = homeSession,
    radiusReloadDelayMs = RADIUS_RELOAD_DELAY_MS,
  } = {}) {
    this.view = view;
    this.map = map;
    this.searchBox = searchBox;
    this.state = state;
    this.loadEvents = loadEvents;
    this.limit = normalizePageLimit(limit);
    this.radiusReloadDelayMs = radiusReloadDelayMs;
    this.searches = new LatestTask();
    this.reverseGeocode = reverseGeocode;
    this.session = session;
    // La position de l'appareil n'est envoyee a l'IGN qu'apres un clic sur "Me localiser" (pas en automatique).
    this.locateRequested = false;
    this.namings = new LatestTask();
    this.origin = new OriginPicker({ map, getPosition, onOrigin: (point) => this.applyOrigin(point) });
    this.addresses = new AddressLookup({
      search: searchAddresses,
      onResults: (items, text) => this.view.showAddressSuggestions(items, text),
      onError: () => this.view.showAddressError(),
    });
    this.keyword = "";
    this.started = false;
    /** @type {ReturnType<typeof setTimeout>|null} */
    this.reloadTimer = null;
    /** @type {(name: string, value: string) => void} */
    this.setParam = () => {};
  }

  /** @param {{ query?: string, signal?: AbortSignal, setParam?: (name: string, value: string) => void }} [options] */
  async start({ query = "", signal, setParam = () => {} } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.setParam = setParam;
    this.keyword = cleanKeyword(query);
    const remembered = this.session.origin;
    if (remembered) this.state.setOrigin(remembered);
    const { origin, radiusKm } = this.state.criteria;

    this.view.bind({
      onRadius: (km) => this.setRadius(km),
      onFilter: (name, on) => this.setFlag(name, on),
      onCategory: (slug, on) => this.toggleCategory(slug, on),
      onSelect: (id) => this.select(id, { from: "list" }),
      onAddressInput: (text) => this.addresses.input(text, this.state.criteria.origin),
      onAddressChoose: (item) => this.origin.pick({ lat: item.lat, lng: item.lng, label: item.label, source: "address" }),
      onAddressCancel: () => this.addresses.cancel(),
    }, signal);
    this.searchBox.bindSubmit((q) => this.search(q), { signal });
    // La carte (Leaflet charge a la demande) arrive en parallele de la liste : une fois prete, elle reprend l'etat courant.
    const mapReady = this.map.init({
      origin,
      radiusKm,
      area: COVERAGE_AREA,
      signal,
      handlers: {
        onPick: (point) => this.origin.pick(point),
        onSelect: (id) => this.select(id, { from: "map" }),
        onLocate: () => {
          this.locateRequested = true;
          this.origin.locate();
        },
      },
    });
    void Promise.resolve(mapReady).then(() => {
      if (!signal?.aborted) this.syncMap();
    });
    signal?.addEventListener("abort", () => {
      this.origin.cancel();
      this.addresses.cancel();
      this.namings.cancel();
      this.searches.cancel();
      this.cancelPendingReload();
      this.map.destroy();
    });
    this.searchBox.setQuery(this.keyword);
    this.view.setOrigin(origin);
    this.view.setRadius(radiusKm);

    await this.load();
    // CdC D1 : tenter la geoloc au demarrage. Le browser gere le consentement ; on evite d'appeler locate()
    // si l'utilisateur a deja refuse, pour ne pas reafficher le message d'erreur a chaque navigation.
    // Une seule fois par session : ensuite on reprend le point deja choisi.
    if (!remembered) void this.maybeAutoLocate();
  }

  async maybeAutoLocate() {
    if (!navigator.geolocation) return;
    const perms = navigator.permissions;
    if (perms?.query) {
      try {
        const status = await perms.query({ name: "geolocation" });
        if (status.state === "denied") return;
      } catch {
        // Safari ancien : pas de Permissions API pour geolocation -> on tente quand meme, le browser decide.
      }
    }
    this.origin.locate();
  }

  async load() {
    this.cancelPendingReload();
    const search = this.searches.start();
    const keyword = this.keyword;
    const { origin, radiusKm } = this.state.criteria;

    this.view.showLoading();
    try {
      const events = await this.loadEvents({
        limit: this.limit, query: keyword, origin, radiusKm, signal: search.signal,
      });
      if (!search.isCurrent()) return;
      this.state.load(events, { limit: this.limit, keyword });
      const { categories } = this.state;
      this.view.renderCategoryFilters(categories, this.state.criteria.categories);
      this.map.renderLegend(categories);
      this.render();
    } catch (err) {
      if (!search.isCurrent()) return;
      if (!isApiError(err)) console.error(err);
      this.state.fail();
      this.view.showError(messageFor(err));
    } finally {
      if (search.isCurrent()) this.view.endLoading();
    }
  }

  syncMap() {
    if (!this.map.isAvailable) return;
    this.map.setOrigin(this.state.criteria.origin, this.state.criteria.radiusKm);
    if (this.state.isReady) this.map.showEvents(this.state.results().items, this.state.selectedId);
  }

  render() {
    if (!this.state.isReady) return;
    const result = this.state.results();
    this.view.showResults(result, this.state.selectedId);
    this.view.showSuggestions(this.state.suggestions());
    this.map.showEvents(result.items, this.state.selectedId);
  }

  search(query) {
    const keyword = cleanKeyword(query);
    if (keyword === this.keyword && this.state.isReady) return Promise.resolve();
    this.keyword = keyword;
    this.setParam("q", keyword);
    return this.load();
  }

  setRadius(km) {
    this.state.setRadius(km);
    this.view.setRadius(km);
    this.map.setRadius(km);
    this.render();
    // Mouvement du curseur : le cercle suit immediatement ; la requete est debouncee pour ne pas inonder l'API.
    this.scheduleReload();
  }

  scheduleReload() {
    this.cancelPendingReload();
    const delay = Math.max(0, this.radiusReloadDelayMs);
    if (delay === 0) {
      void this.load();
      return;
    }
    this.reloadTimer = setTimeout(() => {
      this.reloadTimer = null;
      void this.load();
    }, delay);
  }

  cancelPendingReload() {
    if (this.reloadTimer !== null) {
      clearTimeout(this.reloadTimer);
      this.reloadTimer = null;
    }
  }

  setFlag(name, on) {
    this.state.setFlag(name, on);
    this.render();
  }

  toggleCategory(slug, on) {
    this.state.toggleCategory(slug, on);
    this.render();
  }

  select(id, { from }) {
    this.state.select(id);
    this.view.markSelected(id, { scroll: from === "map" });
    this.map.select(id, { openPopup: true });
  }

  applyOrigin(point) {
    const origin = this.state.setOrigin(point);
    this.session.origin = origin;
    this.view.setOrigin(origin);
    this.map.setOrigin(origin, this.state.criteria.radiusKm);
    this.render();
    void this.load();
    // Position de l'appareil obtenue sans clic : on garde "Ta position", rien ne part a l'IGN.
    if (origin.label || (origin.source === "device" && !this.locateRequested)) this.namings.cancel();
    else void this.nameOrigin(origin);
  }

  // Point sans libelle (Me localiser, glisse sur la carte) : on affiche l'adresse la plus proche des qu'elle arrive.
  // En attendant, ou si l'IGN ne repond pas, le champ garde "Ta position" / les coordonnees.
  async nameOrigin(origin) {
    const task = this.namings.start();
    try {
      const label = await this.reverseGeocode(origin, { signal: task.signal });
      if (!label || !task.isCurrent() || this.state.criteria.origin !== origin) return;
      const named = this.state.setOrigin({ ...origin, label });
      this.session.origin = named;
      this.view.setOrigin(named);
    } catch {
      // Requete annulee ou service indisponible : le libelle provisoire reste.
    }
  }
}
