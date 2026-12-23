import { API_BASE_URL } from "../../core/config.js";
import { h } from "../../shared/dom.js";
import { clearFieldErrors, showFieldErrors } from "../../shared/forms.js";
import { confirmDialog } from "../components/dialog/dialog.js";
import { passwordToggle } from "../components/passwordToggle/passwordToggle.js";
import { LEVEL_LABELS } from "../reliability/reliabilityPresenter.js";
import { rateLimitedText } from "../user/userMessages.js";
import {
  AVATAR_ALT, AVATAR_REMOVED, creatorRequestText, creatorStatusLabel, DELETE_CONFIRMATION, DEMO_LINK_LABEL, emailPendingText,
  emailWithPendingText, fieldMessages, NO_SCHOOL, NONE, PROFILE_LOADING, radiusText, refusalText, roleLabel, savedText, SENDING,
} from "./profileMessages.js";

/** @typedef {import("./profileMessages.js").ProfileForm} ProfileForm */
/** @typedef {import("../../model/reliability/reliability.js").ReliabilityLevel} ReliabilityLevel */
/** @typedef {import("../../model/profile/profileMapper.js").Profile} Profile */
/** @typedef {import("../../model/profile/profile.js").ProfileValues} ProfileValues */
/** @typedef {import("../../model/profile/profile.js").PasswordValues} PasswordValues */
/** @typedef {import("../../model/profile/profile.js").EmailChangeValues} EmailChangeValues */
/** @typedef {import("../../model/profile/profile.js").CreatorRequestValues} CreatorRequestValues */
/** @typedef {{ slug: string, label: string }} CategoryOption */

/** @type {ProfileForm[]} */
const FORMS = ["info", "avatar", "email", "password", "creator", "delete"];

export class ProfileView {
  /** @param {ParentNode} [root] */
  constructor(root = document) {
    const el = (/** @type {string} */ id) => /** @type {HTMLElement} */ (root.querySelector(`#${id}`));
    this.status = el("profile-status");
    this.error = el("profile-error");
    this.errorText = el("profile-error-text");
    this.retry = /** @type {HTMLButtonElement} */ (el("profile-retry"));
    this.content = el("profile-content");
    this.summary = {
      name: el("profile-name"),
      email: el("profile-email"),
      school: el("profile-school"),
      role: el("profile-role"),
      creatorStatus: el("profile-creator-status"),
      interests: el("profile-interests"),
      radius: el("profile-radius"),
    };
    this.avatar = /** @type {HTMLImageElement} */ (el("profile-avatar"));
    this.avatarRemove = /** @type {HTMLButtonElement} */ (el("profile-avatar-remove"));
    this.interestList = el("profile-interest-list");
    this.radius = /** @type {HTMLInputElement} */ (el("profile-radius-input"));
    this.radiusValue = el("profile-radius-value");
    this.creatorText = el("profile-creator-text");
    this.creatorFields = el("profile-creator-fields");
    /** @type {Record<ProfileForm, HTMLFormElement>} */
    this.forms = /** @type {Record<ProfileForm, HTMLFormElement>} */ (Object.fromEntries(FORMS.map((form) => [form, el(`profile-${form}-form`)])));
    /** @type {Record<ProfileForm, HTMLElement>} */
    this.messages = /** @type {Record<ProfileForm, HTMLElement>} */ (Object.fromEntries(FORMS.map((form) => [form, el(`profile-${form}-message`)])));
    /** @type {Map<string, string>} */
    this.categoryLabels = new Map();
    /** Niveau et score de fiabilite (D14) : facultatifs, le profil fonctionne sans. */
    this.reliabilityLabel = /** @type {HTMLElement|null} */ (root.querySelector("#profile-reliability-label"));
    this.reliability = /** @type {HTMLElement|null} */ (root.querySelector("#profile-reliability"));
    this.reliabilityValue = /** @type {HTMLElement|null} */ (root.querySelector("#profile-reliability-value"));
    this.reliabilityInfo = /** @type {HTMLButtonElement|null} */ (root.querySelector("#profile-reliability-info"));
    this.reliabilityHelp = /** @type {HTMLElement|null} */ (root.querySelector("#profile-reliability-help"));
    this.reliabilityInfo?.addEventListener("click", () => this.toggleReliabilityHelp());
    this.reliability?.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && this.reliabilityHelp && !this.reliabilityHelp.hidden) {
        this.toggleReliabilityHelp(false);
        this.reliabilityInfo?.focus();
      }
    });
  }

  get isReady() {
    return Boolean(this.status && this.error && this.errorText && this.retry && this.content && this.interestList
      && this.avatar && this.avatarRemove && this.radius && this.radiusValue && this.creatorText && this.creatorFields
      && Object.values(this.summary).every(Boolean) && FORMS.every((form) => this.forms[form] && this.messages[form]));
  }

  /**
   * @param {{ onSubmit: (form: ProfileForm) => void, onRemoveAvatar: () => void, onRetry: () => void }} handlers
   * @param {AbortSignal} [signal]
   */
  bind({ onSubmit, onRemoveAvatar, onRetry }, signal) {
    for (const input of this.content.querySelectorAll(".password-field > input")) {
      input.after(passwordToggle(/** @type {HTMLInputElement} */ (input)));
    }
    for (const form of FORMS) {
      this.forms[form].addEventListener("input", () => clearFieldErrors(this.forms[form]), { signal });
      this.forms[form].addEventListener("submit", (e) => {
        e.preventDefault();
        onSubmit(form);
      }, { signal });
    }
    this.radius.addEventListener("input", () => this.showRadius(Number(this.radius.value)), { signal });
    this.avatarRemove.addEventListener("click", onRemoveAvatar, { signal });
    this.retry.addEventListener("click", onRetry, { signal });
  }

  showLoading() {
    this.status.textContent = PROFILE_LOADING;
    this.error.hidden = true;
  }

  endLoading() {
    if (this.status.textContent === PROFILE_LOADING) this.status.textContent = "";
  }

  /** @param {string} message */
  showError(message) {
    this.status.textContent = "";
    this.errorText.textContent = message;
    this.error.hidden = false;
  }

  /** @param {Profile} profile @param {CategoryOption[]} categories */
  showProfile(profile, categories) {
    this.categoryLabels = new Map(categories.map((category) => [category.slug, category.label]));
    this.interestList.replaceChildren(...categories.map((category) =>
      h("label", { class: "interest-list__item" },
        h("input", { type: "checkbox", name: "interests", value: category.slug }),
        h("span", {}, category.label))));
    this.showSummary(profile);
    this.fillInfo(profile);
    this.showCreator(profile.creatorStatus, profile.role === "participant");
    this.content.hidden = false;
  }

  /** @param {Profile} profile */
  showSummary(profile) {
    const interests = profile.interests.map((slug) => this.categoryLabels.get(slug) ?? slug);
    this.showAvatar(profile.avatarUrl);
    this.summary.name.textContent = `${profile.firstName} ${profile.lastName}`;
    this.summary.email.textContent = profile.pendingEmail ? emailWithPendingText(profile.email, profile.pendingEmail) : profile.email;
    this.summary.school.textContent = profile.school?.name ?? NO_SCHOOL;
    this.summary.role.textContent = roleLabel(profile.role);
    this.summary.creatorStatus.textContent = creatorStatusLabel(profile.creatorStatus);
    this.summary.interests.textContent = interests.length ? interests.join(", ") : NONE;
    this.summary.radius.textContent = radiusText(profile.searchRadiusKm);
  }

  /** Niveau et score de fiabilite dans « Mon compte ». @param {ReliabilityLevel} level @param {number} score */
  showReliability(level, score) {
    if (!this.reliability || !this.reliabilityLabel || !this.reliabilityValue) return;
    this.reliabilityValue.textContent = `${LEVEL_LABELS[level]} · ${score}/100`;
    this.reliability.hidden = false;
    this.reliabilityLabel.hidden = false;
  }

  /** Ouvre ou ferme la courte explication du score (bouton « i »). @param {boolean} [open] */
  toggleReliabilityHelp(open) {
    if (!this.reliabilityHelp || !this.reliabilityInfo) return;
    const shown = open ?? this.reliabilityHelp.hidden;
    this.reliabilityHelp.hidden = !shown;
    this.reliabilityInfo.setAttribute("aria-expanded", String(shown));
  }

  /** @param {string|null} url */
  showAvatar(url) {
    const shown = typeof url === "string" && url.startsWith("/uploads/");
    if (shown) {
      this.avatar.src = new URL(url, API_BASE_URL).href;
      this.avatar.alt = AVATAR_ALT;
    } else {
      this.avatar.removeAttribute("src");
    }
    this.avatar.hidden = !shown;
    this.avatarRemove.hidden = !shown;
  }

  /** @param {Profile} profile */
  fillInfo(profile) {
    const form = this.forms.info;
    /** @type {HTMLInputElement} */ (form.elements.namedItem("firstName")).value = profile.firstName;
    /** @type {HTMLInputElement} */ (form.elements.namedItem("lastName")).value = profile.lastName;
    for (const box of this.interestList.querySelectorAll("input")) box.checked = profile.interests.includes(box.value);
    this.radius.value = String(profile.searchRadiusKm);
    this.showRadius(profile.searchRadiusKm);
  }

  /** @param {string} status @param {boolean} participant */
  showCreator(status, participant) {
    this.forms.creator.hidden = !participant && status !== "pending";
    this.creatorText.textContent = creatorRequestText(status);
    this.creatorFields.hidden = !participant || status === "pending";
  }

  /** @param {number} km */
  showRadius(km) {
    const min = Number(this.radius.min);
    const max = Number(this.radius.max);
    this.radius.style.setProperty("--range-progress", `${((km - min) / (max - min)) * 100}%`);
    this.radius.setAttribute("aria-valuetext", radiusText(km));
    this.radiusValue.textContent = radiusText(km);
  }

  /** @returns {ProfileValues} */
  readInfo() {
    const data = new FormData(this.forms.info);
    return {
      firstName: String(data.get("firstName") ?? ""),
      lastName: String(data.get("lastName") ?? ""),
      interests: data.getAll("interests").map(String),
      searchRadiusKm: Number(data.get("searchRadiusKm")),
    };
  }

  readAvatar() {
    return /** @type {HTMLInputElement} */ (this.forms.avatar.elements.namedItem("avatar")).files?.[0] ?? null;
  }

  /** @returns {EmailChangeValues} */
  readEmail() {
    const data = new FormData(this.forms.email);
    return { email: String(data.get("email") ?? ""), currentPassword: String(data.get("currentPassword") ?? "") };
  }

  /** @returns {PasswordValues} */
  readPassword() {
    const data = new FormData(this.forms.password);
    return {
      currentPassword: String(data.get("currentPassword") ?? ""),
      newPassword: String(data.get("newPassword") ?? ""),
      newPasswordConfirm: String(data.get("newPasswordConfirm") ?? ""),
    };
  }

  /** @returns {CreatorRequestValues} */
  readCreator() {
    const data = new FormData(this.forms.creator);
    return { organizationName: String(data.get("organizationName") ?? ""), individual: data.has("individual") };
  }

  readDeletePassword() {
    return String(new FormData(this.forms.delete).get("password") ?? "");
  }

  confirmDeletion() {
    return confirmDialog(DELETE_CONFIRMATION);
  }

  /** @param {ProfileForm} form @param {Record<string, string>} errors */
  showFieldErrors(form, errors) {
    this.setMessage(form, "");
    showFieldErrors(this.forms[form], fieldMessages(errors), { focus: Object.keys(errors).length > 0 });
  }

  /** @param {ProfileForm} form @param {boolean} busy */
  showBusy(form, busy) {
    this.forms[form].setAttribute("aria-busy", String(busy));
    for (const button of this.forms[form].querySelectorAll("button")) button.disabled = busy;
    if (busy) this.setMessage(form, SENDING);
    else if (this.messages[form].textContent === SENDING) this.setMessage(form, "");
  }

  /** @param {ProfileForm} form */
  showSaved(form) {
    if (form === "avatar") this.forms.avatar.reset();
    this.setMessage(form, savedText(form));
  }

  showAvatarRemoved() {
    this.forms.avatar.reset();
    this.setMessage("avatar", AVATAR_REMOVED);
  }

  /** @param {string} email @param {string|null} demoUrl */
  showEmailPending(email, demoUrl) {
    this.forms.email.reset();
    this.messages.email.classList.remove("is-error");
    this.messages.email.replaceChildren(emailPendingText(email),
      ...(demoUrl === null ? [] : [" ", h("a", { href: demoUrl }, DEMO_LINK_LABEL)]));
  }

  /** @param {ProfileForm} form @param {string} code @param {string} fallback */
  showRefusal(form, code, fallback) {
    this.setMessage(form, refusalText(code) ?? fallback, { error: true });
  }

  /** @param {ProfileForm} form @param {number|null} retryAfterSeconds */
  showRateLimited(form, retryAfterSeconds) {
    this.setMessage(form, rateLimitedText(retryAfterSeconds), { error: true });
  }

  /** @param {ProfileForm} form @param {string} message @param {{ error?: boolean }} [options] */
  setMessage(form, message, { error = false } = {}) {
    this.messages[form].textContent = message;
    this.messages[form].classList.toggle("is-error", error);
  }
}
