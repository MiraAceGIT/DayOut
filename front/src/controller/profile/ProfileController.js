import { isApiError, messageFor } from "../../core/errors.js";
import { loginUrl, routeUrl } from "../../core/routes.js";
import { fetchCategories } from "../../model/category/categoryService.js";
import {
  canRequestCreator, validateAvatar, validateCreatorRequest, validateEmailChange, validatePasswordChange, validateProfile,
} from "../../model/profile/profile.js";
import {
  changePassword, deleteAccount, fetchProfile, removeAvatar, requestCreatorStatus, requestEmailChange, updateProfile,
  uploadAvatar,
} from "../../model/profile/profileService.js";
import { fetchSchools } from "../../model/school/schoolService.js";
import { currentSession } from "../../model/session/SessionStore.js";
import { toFormFields } from "../../model/user/userRequestMapper.js";
import { retryAfterSeconds } from "../../model/user/userService.js";
import { PageLoader } from "../PageLoader.js";

/** @typedef {import("../../view/profile/profileMessages.js").ProfileForm} ProfileForm */
/** @typedef {import("../../model/profile/profileMapper.js").Profile} Profile */
/** @typedef {import("../../model/school/schoolMapper.js").School} School */
/** @typedef {import("../../model/reliability/reliability.js").MyReliability} MyReliability */

/** @typedef {Pick<import("../../view/profile/ProfileView.js").ProfileView,
 *   "isReady" | "bind" | "showLoading" | "endLoading" | "showError" | "showProfile" | "showSummary"
 *   | "showCreator" | "readInfo" | "readAvatar" | "showAvatarRemoved" | "readEmail" | "readPassword" | "readCreator"
 *   | "readDeletePassword"
 *   | "confirmDeletion" | "showFieldErrors" | "showBusy" | "showSaved" | "showEmailPending" | "showRefusal"
 *   | "showRateLimited"
 * > & Partial<Pick<import("../../view/profile/ProfileView.js").ProfileView, "showReliability">>} ProfileViewPort */

const PASSWORD_FIELDS = new Set(["currentPassword", "password"]);

export class ProfileController {
  /**
   * @param {{ view: ProfileViewPort,
   *   load?: typeof fetchProfile, loadCategories?: typeof fetchCategories, loadSchools?: typeof fetchSchools,
   *   update?: typeof updateProfile, uploadPhoto?: typeof uploadAvatar, removePhoto?: typeof removeAvatar,
   *   updatePassword?: typeof changePassword, changeEmail?: typeof requestEmailChange,
   *   askCreator?: typeof requestCreatorStatus, remove?: typeof deleteAccount,
   *   loadReliability?: ((options?: { signal?: AbortSignal }) => Promise<MyReliability>) | null,
   *   session?: { clear: () => void }, go?: (href: string) => void }} options
   */
  constructor({
    view, load = fetchProfile, loadCategories = fetchCategories, loadSchools = fetchSchools,
    update = updateProfile, uploadPhoto = uploadAvatar, removePhoto = removeAvatar,
    updatePassword = changePassword, changeEmail = requestEmailChange,
    askCreator = requestCreatorStatus, remove = deleteAccount, loadReliability = null,
    session = currentSession, go = (href) => location.assign(href),
  }) {
    this.loadReliability = loadReliability;
    this.view = view;
    this.api = { load, loadCategories, loadSchools, update, uploadPhoto, removePhoto, updatePassword, changeEmail, askCreator, remove };
    this.session = session;
    this.go = go;
    this.loader = new PageLoader(view);
    /** @type {AbortSignal|undefined} */
    this.signal = undefined;
    /** @type {Profile|null} */
    this.profile = null;
    /** @type {School[]} */
    this.schools = [];
    /** @type {{ slug: string, label: string }[]} */
    this.categories = [];
    this.busy = false;
    this.started = false;
  }

  /** @param {{ signal?: AbortSignal }} [options] */
  async start({ signal } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.signal = signal;
    this.loader = new PageLoader(this.view, { signal });
    this.view.bind({
      onSubmit: (form) => this.submit(form), onRemoveAvatar: () => this.removeAvatar(), onRetry: () => this.load(),
    }, signal);
    await this.load();
  }

  async load() {
    await this.loader.run((signal) => Promise.all([
      this.api.load({ signal }), this.api.loadCategories({ signal }), this.api.loadSchools({ signal }),
    ]), {
      onSuccess: ([profile, categories, schools]) => {
        this.profile = profile;
        this.categories = categories;
        this.schools = schools;
        this.view.showProfile(profile, categories);
      },
    });
    await this.loadLevel();
  }

  /** Niveau et score de fiabilite : facultatifs (un admin n'en a pas) ; s'ils ne chargent pas, le profil reste utilisable. */
  async loadLevel() {
    if (!this.loadReliability || !this.profile || this.profile.role === "admin" || this.signal?.aborted) return;
    try {
      const { level, score } = await this.loadReliability({ signal: this.signal });
      if (!this.signal?.aborted) this.view.showReliability?.(level, score);
    } catch (error) {
      if (!this.signal?.aborted) console.warn("Niveau de fiabilité indisponible :", error);
    }
  }

  /** @param {ProfileForm} form */
  submit(form) {
    if (this.profile === null) return Promise.resolve();
    const profile = this.profile;
    switch (form) {
      case "info": {
        const values = this.view.readInfo();
        return this.send(form, validateProfile(values), (signal) => this.api.update(values, { signal }), (updated) => {
          this.showUpdated(updated);
          this.view.showSaved(form);
        });
      }
      case "avatar": {
        const file = this.view.readAvatar();
        return this.send(form, validateAvatar(file),
          (signal) => this.api.uploadPhoto(/** @type {File} */ (file), { signal }), (updated) => {
            this.showUpdated(updated);
            this.view.showSaved(form);
          });
      }
      case "email": {
        const values = this.view.readEmail();
        return this.send(form, validateEmailChange(values, this.schools, profile.email),
          (signal) => this.api.changeEmail(values, { signal }), (change) => {
            this.showUpdated({ ...profile, pendingEmail: change.pendingEmail });
            this.view.showEmailPending(change.pendingEmail, change.demoConfirmationUrl);
          });
      }
      case "password": {
        const values = this.view.readPassword();
        return this.send(form, validatePasswordChange(values), (signal) => this.api.updatePassword(values, { signal }), () => {
          this.view.showSaved(form);
          this.session.clear();
          this.go(loginUrl());
        });
      }
      case "creator": {
        const values = this.view.readCreator();
        const errors = canRequestCreator(profile) ? validateCreatorRequest(values) : {};
        return this.send(form, errors, (signal) => this.api.askCreator(values, { signal }), (updated) => {
          this.showUpdated(updated);
          this.view.showCreator(updated.creatorStatus, updated.role === "participant");
          this.view.showSaved(form);
        });
      }
      case "delete":
        return this.deleteAccount();
      default:
        return Promise.resolve();
    }
  }

  removeAvatar() {
    return this.send("avatar", {}, (signal) => this.api.removePhoto({ signal }), (updated) => {
      this.showUpdated(updated);
      this.view.showAvatarRemoved();
    });
  }

  async deleteAccount() {
    const password = this.view.readDeletePassword();
    /** @type {Record<string, string>} */
    const errors = password === "" ? { password: "required" } : {};
    if (Object.keys(errors).length === 0 && !(await this.view.confirmDeletion())) return;
    await this.send("delete", errors, (signal) => this.api.remove(password, { signal }), () => {
      this.session.clear();
      this.go(routeUrl("/"));
    });
  }

  /** @param {Profile} profile */
  showUpdated(profile) {
    this.profile = profile;
    this.view.showSummary(profile);
  }

  /**
   * @template T
   * @param {ProfileForm} form
   * @param {Record<string, string>} errors
   * @param {(signal: AbortSignal|undefined) => Promise<T>} task
   * @param {(result: T) => void} onSuccess
   */
  async send(form, errors, task, onSuccess) {
    if (this.busy || this.signal?.aborted) return;
    this.view.showFieldErrors(form, errors);
    if (Object.keys(errors).length > 0) return;
    this.busy = true;
    this.view.showBusy(form, true);
    try {
      const result = await task(this.signal);
      if (this.signal?.aborted) return;
      this.view.showBusy(form, false);
      onSuccess(result);
    } catch (error) {
      if (this.signal?.aborted) return;
      this.view.showBusy(form, false);
      this.handleError(form, error);
    } finally {
      this.busy = false;
    }
  }

  /** @param {ProfileForm} form @param {unknown} error */
  handleError(form, error) {
    if (!isApiError(error)) {
      console.error(error);
      this.view.showRefusal(form, "", messageFor(error));
      return;
    }
    if (error.status === 429) {
      this.view.showRateLimited(form, retryAfterSeconds(error));
      return;
    }
    if (error.isValidation) {
      const fields = toFormFields(/** @type {Record<string, unknown> | null} */ (error.details));
      this.view.showFieldErrors(form, Object.fromEntries(fields.map((field) => [field, PASSWORD_FIELDS.has(field) ? "wrong" : "rejected"])));
      return;
    }
    this.view.showRefusal(form, error.code ?? "", messageFor(error));
  }
}
