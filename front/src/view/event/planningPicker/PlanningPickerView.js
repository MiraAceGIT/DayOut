import { h } from "../../../shared/dom.js";
import { detailUrl, loginUrl } from "../../../core/routes.js";
import { pluralize } from "../../../shared/format.js";
import { addedMessage, defaultPlanningName, formatShortDay, PICKER_ERROR_MESSAGES } from "../../planning/planningPresenter.js";

/** @typedef {import("../../planning/planningPresenter.js").PickerErrorKind} PickerErrorKind */
/** @typedef {{ id: string, name: string, eventCount: number, full: boolean }} PlanningChoice */
/** @typedef {{ planningId: string } | { name: string, day: string }} PlanningPick */

const NEW_PLANNING = "new";

export class PlanningPickerView {
  /** @param {HTMLElement} root */
  constructor(root) {
    const el = (/** @type {string} */ id) => /** @type {HTMLElement} */ (root.querySelector(`#${id}`));
    this.section = el("event-planning");
    this.login = /** @type {HTMLAnchorElement} */ (el("event-planning-login"));
    this.open = /** @type {HTMLButtonElement} */ (el("event-planning-open"));
    this.form = /** @type {HTMLFormElement} */ (el("event-planning-form"));
    this.choices = el("event-planning-choices");
    this.newFields = el("event-planning-new");
    this.name = /** @type {HTMLInputElement} */ (el("event-planning-name"));
    this.dayField = el("event-planning-day-field");
    this.day = /** @type {HTMLSelectElement} */ (el("event-planning-day"));
    this.submit = /** @type {HTMLButtonElement} */ (el("event-planning-submit"));
    this.status = el("event-planning-status");
    this.link = /** @type {HTMLAnchorElement} */ (el("event-planning-link"));
    this.suggestedName = "";
  }

  get isReady() {
    return Boolean(this.login && this.open && this.form && this.choices && this.name && this.day && this.submit && this.status && this.link);
  }

  /** @param {{ onOpen: () => void, onSubmit: (pick: PlanningPick) => void }} handlers @param {AbortSignal} [signal] */
  bind({ onOpen, onSubmit }, signal) {
    if (!this.isReady) return;
    this.open.addEventListener("click", () => {
      if (this.open.getAttribute("aria-expanded") === "true") return this.collapse();
      onOpen();
    }, { signal });
    this.choices.addEventListener("change", () => this.toggleNewFields(), { signal });
    // Le nom proposé suit le jour choisi, tant que l'utilisateur ne l'a pas changé.
    this.day.addEventListener("change", () => {
      if (this.name.value === this.suggestedName) this.suggestName();
    }, { signal });
    this.form.addEventListener("submit", (e) => {
      e.preventDefault();
      const planningId = this.selectedChoice();
      onSubmit(planningId === NEW_PLANNING ? { name: this.name.value, day: this.day.value } : { planningId });
    }, { signal });
  }

  /** Compte admin : pas de planning, le bloc disparait. */
  hide() {
    if (this.section) this.section.hidden = true;
  }

  showSignIn() {
    if (!this.isReady) return;
    if (this.section) this.section.hidden = false;
    this.reset();
    this.login.href = loginUrl();
    this.login.hidden = false;
    this.open.hidden = true;
  }

  showClosed() {
    if (!this.isReady) return;
    if (this.section) this.section.hidden = false;
    this.reset();
    this.login.hidden = true;
    this.open.hidden = false;
  }

  showLoading() {
    this.open.disabled = true;
    this.status.textContent = "Chargement de tes plannings…";
  }

  /** @param {{ choices: PlanningChoice[], days: string[] }} options */
  showChoices({ choices, days }) {
    this.open.disabled = false;
    this.open.setAttribute("aria-expanded", "true");
    this.form.hidden = false;
    this.status.textContent = "";
    const firstFree = choices.find((choice) => !choice.full);
    this.choices.replaceChildren(
      ...choices.map((choice) => this.renderChoice(choice.id, choice.name,
        `${pluralize(choice.eventCount, "événement")}${choice.full ? " · complet" : ""}`, choice.id === firstFree?.id, choice.full)),
      this.renderChoice(NEW_PLANNING, "Nouveau planning", choices.length === 0 ? "Aucun planning ce jour-là pour l’instant" : "",
        !firstFree, false),
    );
    this.day.replaceChildren(...days.map((day) => h("option", { value: day }, formatShortDay(day))));
    this.dayField.hidden = days.length < 2;
    this.suggestName();
    this.toggleNewFields();
    /** @type {HTMLInputElement|null} */ (this.choices.querySelector("input:checked:not(:disabled)"))?.focus();
  }

  showSaving() {
    this.submit.disabled = true;
    this.status.textContent = "Ajout en cours…";
  }

  /** @param {{ id: string, name: string, conflicts: number }} added */
  showAdded(added) {
    this.collapse();
    this.status.textContent = addedMessage(added);
    this.link.href = detailUrl(added.id, "/planning");
    this.link.hidden = false;
  }

  /** @param {PickerErrorKind} kind */
  showError(kind) {
    this.open.disabled = false;
    this.submit.disabled = false;
    this.status.textContent = PICKER_ERROR_MESSAGES[kind];
    if (kind === "nameRequired") this.name.focus();
  }

  collapse() {
    this.open.setAttribute("aria-expanded", "false");
    this.form.hidden = true;
    this.submit.disabled = false;
    this.open.disabled = false;
  }

  reset() {
    this.collapse();
    this.status.textContent = "";
    this.link.hidden = true;
  }

  /**
   * @param {string} value @param {string} label @param {string} detail @param {boolean} checked @param {boolean} disabled
   */
  renderChoice(value, label, detail, checked, disabled) {
    return h("label", { class: ["planning-choice", disabled && "planning-choice--disabled"] },
      h("input", { type: "radio", name: "planning", value, checked, disabled }),
      h("span", { class: "planning-choice__text" },
        h("span", { class: "planning-choice__name" }, label),
        detail ? h("span", { class: "planning-choice__detail" }, detail) : null));
  }

  suggestName() {
    this.suggestedName = this.day.value ? defaultPlanningName(this.day.value) : "";
    this.name.value = this.suggestedName;
  }

  selectedChoice() {
    return /** @type {HTMLInputElement|null} */ (this.choices.querySelector("input[name=planning]:checked"))?.value ?? NEW_PLANNING;
  }

  toggleNewFields() {
    this.newFields.hidden = this.selectedChoice() !== NEW_PLANNING;
  }
}
