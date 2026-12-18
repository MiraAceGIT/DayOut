import { api } from "../../core/api.js";
import {
  toCreatorRequestCreateDto, toEmailChange, toEmailChangeCreateDto, toPasswordChangeDto, toProfile, toProfileUpdateDto,
} from "./profileMapper.js";

/** @typedef {import("./profileMapper.js").Profile} Profile */
/** @typedef {import("./profile.js").ProfileValues} ProfileValues */
/** @typedef {import("./profile.js").PasswordValues} PasswordValues */
/** @typedef {import("./profile.js").EmailChangeValues} EmailChangeValues */
/** @typedef {import("./profile.js").CreatorRequestValues} CreatorRequestValues */
/** @typedef {{ signal?: AbortSignal }} CallOptions */

const UPLOAD_TIMEOUT_MS = 30000;

/** @param {CallOptions} [options] @returns {Promise<Profile>} */
export async function fetchProfile({ signal } = {}) {
  return toProfile(await api.get("/users/me", { signal }));
}

/** @param {ProfileValues} values @param {CallOptions} [options] @returns {Promise<Profile>} */
export async function updateProfile(values, { signal } = {}) {
  return toProfile(await api.patch("/users/me", toProfileUpdateDto(values), { signal }));
}

/** @param {File} file @param {CallOptions} [options] @returns {Promise<Profile>} */
export async function uploadAvatar(file, { signal } = {}) {
  return toProfile(await api.put("/users/me/avatar", file, { signal, timeout: UPLOAD_TIMEOUT_MS }));
}

/** @param {CallOptions} [options] @returns {Promise<Profile>} */
export async function removeAvatar({ signal } = {}) {
  return toProfile(await api.del("/users/me/avatar", { signal }));
}

/** @param {PasswordValues} values @param {CallOptions} [options] */
export async function changePassword(values, { signal } = {}) {
  await api.put("/users/me/password", toPasswordChangeDto(values), { signal });
}

/** @param {EmailChangeValues} values @param {CallOptions} [options] */
export async function requestEmailChange(values, { signal } = {}) {
  return toEmailChange(await api.post("/users/me/email-changes", toEmailChangeCreateDto(values), { signal }));
}

/** @param {CreatorRequestValues} values @param {CallOptions} [options] @returns {Promise<Profile>} */
export async function requestCreatorStatus(values, { signal } = {}) {
  return toProfile(await api.post("/users/me/creator-request", toCreatorRequestCreateDto(values), { signal }));
}

/** @param {string} password @param {CallOptions} [options] */
export async function deleteAccount(password, { signal } = {}) {
  await api.post("/users/me/deletion", { password }, { signal });
}

/** @param {string} token @param {CallOptions} [options] */
export async function confirmEmailChange(token, { signal } = {}) {
  await api.post("/email-change-confirmations", { token }, { signal });
}
