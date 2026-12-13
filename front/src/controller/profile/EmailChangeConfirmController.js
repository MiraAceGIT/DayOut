import { isApiError } from "../../core/errors.js";
import { confirmEmailChange } from "../../model/profile/profileService.js";
import { retryAfterSeconds } from "../../model/user/userService.js";
import { ownValue } from "../../shared/lookup.js";
import { PageLoader } from "../PageLoader.js";

const OUTCOME_BY_CODE = /** @type {const} */ ({
  EMAIL_CHANGE_TOKEN_INVALID: "invalid",
  VALIDATION_ERROR: "invalid",
  EMAIL_DOMAIN_NOT_ALLOWED: "invalid",
  EMAIL_CHANGE_TOKEN_EXPIRED: "expired",
  EMAIL_TAKEN: "taken",
  CONFLICT: "taken",
});

/** @typedef {Pick<import("../../view/profile/EmailChangeConfirmView.js").EmailChangeConfirmView,
 *   "isReady" | "bind" | "showLoading" | "endLoading" | "showError" | "showRateLimited" | "showOutcome"
 * >} EmailChangeConfirmViewPort */

export class EmailChangeConfirmController {
  /** @param {{ view: EmailChangeConfirmViewPort, confirm?: typeof confirmEmailChange }} options */
  constructor({ view, confirm = confirmEmailChange }) {
    this.view = view;
    this.confirm = confirm;
    this.loader = new PageLoader(view);
    /** @type {string|null} */
    this.token = null;
    this.started = false;
  }

  /** @param {{ token?: string|null, signal?: AbortSignal }} [options] */
  async start({ token = null, signal } = {}) {
    if (!this.view.isReady || this.started || signal?.aborted) return;
    this.started = true;
    this.loader = new PageLoader(this.view, { signal });
    this.token = token || null;
    this.view.bind({ onRetry: () => this.load() }, signal);
    if (this.token === null) {
      this.view.showOutcome("invalid");
      return;
    }
    await this.load();
  }

  async load() {
    const token = this.token;
    if (token === null) return;
    await this.loader.run((signal) => this.confirm(token, { signal }), {
      onSuccess: () => this.view.showOutcome("confirmed"),
      onError: (error) => {
        if (isApiError(error) && error.status === 429) {
          this.view.showRateLimited(retryAfterSeconds(error));
          return true;
        }
        const outcome = isApiError(error) ? ownValue(OUTCOME_BY_CODE, error.code) : undefined;
        if (!outcome) return false;
        this.view.showOutcome(outcome);
        return true;
      },
    });
  }
}
