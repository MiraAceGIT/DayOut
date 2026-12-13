import { api } from "../../core/api.js";
import {
  toCreatorRequestCreateDto, toEmailChange, toEmailChangeCreateDto, toPasswordChangeDto, toProfile, toProfileUpdateDto,
} from "./profileMapper.js";

/** @typedef {import("./profileMapper.js").Profile} Profile */
/** @typedef {import("./profile.js").ProfileValues} ProfileValues */
/** @typedef {import("./profile.js").PasswordValues} PasswordValues */
/** @typedef {import("./profile.js").CreatorRequestValues} CreatorRequestValues */
/** @typedef {{ signal?: AbortSignal }} CallOptions */

/** @param {CallOptions} [options] @returns {Promise<Profile>} */
export async function fetchProfile({ signal } = {}) {
  return toProfile(await api.get("/users/me", { signal }));
}

/** @param {ProfileValues} values @param {CallOptions} [options] @returns {Promise<Profile>} */
export async function updateProfile(values, { signal } = {}) {
  return toProfile(await api.patch("/users/me", toProfileUpdateDto(values), { signal }));
}

/** @param {PasswordValues} values @param {CallOptions} [options] */
export async function changePassword(values, { signal } = {}) {
  await api.put("/users/me/password", toPasswordChangeDto(values), { signal });
}

/** @param {string} email @param {CallOptions} [options] */
export async function requestEmailChange(email, { signal } = {}) {
  return toEmailChange(await api.post("/users/me/email-changes", toEmailChangeCreateDto(email), { signal }));
}

/** @param {CreatorRequestValues} values @param {CallOptions} [options] @returns {Promise<Profile>} */
export async function requestCreatorStatus(values, { signal } = {}) {
  return toProfile(await api.post("/users/me/creator-request", toCreatorRequestCreateDto(values), { signal }));
}

/** @param {string} password @param {CallOptions} [options] */
export async function deleteAccount(password, { signal } = {}) {
  await api.del("/users/me", { body: { password }, signal });
}

/** @param {string} token @param {CallOptions} [options] */
export async function confirmEmailChange(token, { signal } = {}) {
  await api.post("/email-change-confirmations", { token }, { signal });
}
