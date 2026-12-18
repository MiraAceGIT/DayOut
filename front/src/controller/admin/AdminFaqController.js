import { isApiError, messageFor } from "../../core/errors.js";
import { deleteFaq, fetchAllFaq, saveFaq } from "../../model/faq/faqAdminService.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../model/faq/faqMapper.js").FaqEntry} FaqEntry */
/** @typedef {import("../../model/faq/faqAdminService.js").FaqInput} FaqInput */

/** Back-office FAQ : liste (masquees comprises), ajout / modification, masquage, ordre, suppression confirmee. */
export class AdminFaqController {
  /**
   * @param {{ view: Pick<import("../../view/admin/AdminFaqView.js").AdminFaqView, "isReady" | "bind" | "editForm" | "showEntries"
   *   | "showFieldErrors" | "confirmDelete" | "showLoading" | "endLoading" | "showError">,
   *   api?: { fetchAll: typeof fetchAllFaq, save: typeof saveFaq, remove: typeof deleteFaq } }} options
   */
  constructor({ view, api = { fetchAll: fetchAllFaq, save: saveFaq, remove: deleteFaq } }) {
    this.view = view;
    this.api = api;
    this.loader = new PageLoader(view);
    /** @type {FaqEntry[]} */
    this.entries = [];
    /** @type {FaqEntry | null} */
    this.editing = null;
    this.saving = false;
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  async start({ signal } = {}) {
    if (!this.view.isReady) return;
    this.signal = signal;
    this.loader = new PageLoader(this.view, { signal });
    this.view.bind({ onSubmit: (input) => this.submit(input), onCancel: () => this.edit(null) }, signal);
    await this.load();
  }

  async load() {
    await this.loader.run((signal) => this.api.fetchAll({ signal }), {
      onSuccess: (entries) => {
        this.entries = entries;
        this.view.showEntries(entries, {
          onEdit: (e) => this.edit(e),
          onToggle: (e) => this.act(() => this.api.save(e.id, { active: !e.active })),
          onDelete: (e) => this.actWithConfirm(e, () => this.api.remove(e.id)),
        });
        if (!this.editing) this.edit(null);
      },
    });
  }

  /** @param {FaqEntry | null} entry */
  edit(entry) {
    this.editing = entry;
    this.view.editForm(entry, Math.max(0, ...this.entries.map((e) => e.sortOrder)) + 1);
  }

  /** Un double clic n'envoie qu'une fois (`saving`). @param {FaqInput} input */
  async submit(input) {
    if (this.saving) return;
    this.saving = true;
    try {
      await this.api.save(this.editing?.id ?? null, input);
      this.editing = null;
      await this.load();
    } catch (error) {
      if (isApiError(error) && error.isValidation && error.details) this.view.showFieldErrors(/** @type {Record<string, string>} */ (error.details));
      else this.view.showError(messageFor(error));
    } finally {
      this.saving = false;
    }
  }

  /** Action sans confirmation, puis relecture. @param {() => Promise<unknown>} action */
  async act(action) {
    let failure = null;
    try {
      await action();
    } catch (error) {
      failure = error;
    }
    if (this.signal?.aborted) return;
    await this.load();
    if (failure) this.view.showError(messageFor(failure));
  }

  /** Confirmation puis action, puis relecture. @param {FaqEntry} entry @param {() => Promise<unknown>} action */
  async actWithConfirm(entry, action) {
    if (!(await this.view.confirmDelete(entry))) return;
    await this.act(action);
  }
}
