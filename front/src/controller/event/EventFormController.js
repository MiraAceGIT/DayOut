import { isApiError, messageFor } from "../../core/errors.js";
import { routeUrl } from "../../core/routes.js";
import { searchAddresses } from "../../model/address/addressService.js";
import { fetchCategories } from "../../model/category/categoryService.js";
import { bodyOfEvent, changedFields, toEventBody, toSlug, validateEventForm } from "../../model/event/eventForm.js";
import { fetchMyEvents, saveEvent, uploadEventCover } from "../../model/event/eventWriteService.js";
import { currentSession } from "../../model/session/SessionStore.js";
import { LatestTask } from "../../shared/LatestTask.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/event/event.js").Event} Event */
/** @typedef {import("../../model/event/eventForm.js").EventFormValues} EventFormValues */

const ADDRESS_DELAY_MS = 300;

/** Creation (sans `?id=`) ou modification d'un de mes evenements ; retour a « Mes evenements » une fois enregistre. */
export class EventFormController {
  /**
   * @param {{ view: Pick<import("../../view/event/EventFormView.js").EventFormView, "isReady" | "bind" | "showForm" | "fill" | "showLoading"
   *     | "endLoading" | "showError" | "showAddressSuggestions" | "setBusy" | "clearErrors" | "showFieldErrors">, id: string|null,
   *   api?: { fetchCategories: typeof fetchCategories, fetchMine: typeof fetchMyEvents, save: typeof saveEvent,
   *     uploadCover: typeof uploadEventCover, searchAddresses: typeof searchAddresses },
   *   schoolId?: string|null, go?: (href: string) => void }} options
   */
  constructor({ view, id, schoolId = currentSession.user?.school?.id ?? null, go = (href) => location.assign(href),
    api = { fetchCategories, fetchMine: fetchMyEvents, save: saveEvent, uploadCover: uploadEventCover, searchAddresses } }) {
    this.view = view;
    this.id = id;
    this.schoolId = schoolId;
    this.go = go;
    this.api = api;
    /** @type {Event | null} */
    this.original = null;
    this.addressTask = new LatestTask();
    /** @type {ReturnType<typeof setTimeout> | undefined} */
    this.addressTimer = undefined;
    this.saving = false;
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  async start({ signal } = {}) {
    if (!this.view.isReady) return;
    signal?.addEventListener("abort", () => { clearTimeout(this.addressTimer); this.addressTask.cancel(); });
    this.view.bind({ onSubmit: (values) => this.submit(values), onAddressInput: (text) => this.searchAddress(text) }, signal);
    await new PageLoader(this.view, { signal }).run(async (s) => {
      const [categories, mine] = await Promise.all([
        this.api.fetchCategories({ signal: s }),
        this.id === null ? [] : this.api.fetchMine({ signal: s }),
      ]);
      return { categories, event: mine.find((e) => e.id === this.id) ?? null };
    }, {
      onSuccess: ({ categories, event }) => {
        if (this.id !== null && !event) return this.view.showError("Événement introuvable parmi les tiens.");
        this.original = event;
        this.view.showForm(categories, this.schoolId !== null);
        if (event) this.view.fill(event);
      },
    });
  }

  /** Suggestions d'adresses (geocodeur IGN deja utilise par l'accueil), apres une courte pause de frappe. @param {string} text */
  searchAddress(text) {
    clearTimeout(this.addressTimer);
    this.addressTimer = setTimeout(async () => {
      const { signal, isCurrent } = this.addressTask.start();
      try {
        const suggestions = await this.api.searchAddresses(text, { signal });
        if (isCurrent()) this.view.showAddressSuggestions(suggestions);
      } catch {
        // suggestions facultatives : le repere reste deplacable a la main
      }
    }, ADDRESS_DELAY_MS);
  }

  /** @param {EventFormValues} values */
  async submit(values) {
    if (this.saving) return;
    this.view.clearErrors();
    const errors = validateEventForm(values);
    if (Object.keys(errors).length > 0) return this.view.showFieldErrors(errors);

    const full = toEventBody(values, this.schoolId);
    const body = this.original ? changedFields(full, bodyOfEvent(this.original, this.schoolId)) : { ...full, slug: toSlug(values.title) };
    this.saving = true;
    this.view.setBusy(true);
    try {
      let event = this.original;
      if (!event || Object.keys(body).length > 0) event = await this.api.save(this.original?.id ?? null, body);
      this.original = event; // si l'image echoue, un nouvel essai modifie au lieu de recreer
      if (values.cover) await this.api.uploadCover(event.id, values.cover);
      this.go(routeUrl("/my-events"));
    } catch (error) {
      this.view.setBusy(false);
      if (isApiError(error) && error.isValidation && error.details) this.view.showFieldErrors(/** @type {Record<string, string>} */ (error.details));
      else this.view.showError(messageFor(error));
    } finally {
      this.saving = false;
    }
  }
}
