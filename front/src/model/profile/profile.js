import {
  emailIssue, NAME_MAX_LENGTH, normalizeEmail, ORGANIZATION_MAX_LENGTH, passwordIssue, RADIUS_MAX_KM, RADIUS_MIN_KM,
  textIssue,
} from "../user/registration.js";

/** @typedef {import("../school/schoolMapper.js").School} School */

/**
 * @typedef {object} ProfileValues
 * @property {string} firstName
 * @property {string} lastName
 * @property {string[]} interests
 * @property {number} searchRadiusKm
 */

/**
 * @typedef {object} PasswordValues
 * @property {string} currentPassword
 * @property {string} newPassword
 * @property {string} newPasswordConfirm
 */

/**
 * @typedef {object} EmailChangeValues
 * @property {string} email
 * @property {string} currentPassword
 */

/**
 * @typedef {object} CreatorRequestValues
 * @property {string} organizationName
 * @property {boolean} individual
 */

/** @typedef {Record<string, string>} FieldErrors */

export const AVATAR_MAX_BYTES = 2 * 1024 * 1024;
export const AVATAR_TYPES = ["image/jpeg", "image/png", "image/webp"];

/** @param {FieldErrors} errors @param {string} field @param {string|null} code */
function set(errors, field, code) {
  if (code) errors[field] = code;
}

/** @param {ProfileValues} values @returns {FieldErrors} */
export function validateProfile(values) {
  /** @type {FieldErrors} */
  const errors = {};
  set(errors, "firstName", textIssue(values.firstName, NAME_MAX_LENGTH));
  set(errors, "lastName", textIssue(values.lastName, NAME_MAX_LENGTH));
  if (values.interests.length === 0) set(errors, "interests", "required");
  const radius = values.searchRadiusKm;
  if (!Number.isInteger(radius) || radius < RADIUS_MIN_KM || radius > RADIUS_MAX_KM) set(errors, "searchRadiusKm", "out_of_range");
  return errors;
}

/** @param {File|null} file @returns {FieldErrors} */
export function validateAvatar(file) {
  /** @type {FieldErrors} */
  const errors = {};
  if (file === null) set(errors, "avatar", "required");
  else if (!AVATAR_TYPES.includes(file.type)) set(errors, "avatar", "invalid_type");
  else if (file.size > AVATAR_MAX_BYTES) set(errors, "avatar", "too_large");
  return errors;
}

/** @param {PasswordValues} values @returns {FieldErrors} */
export function validatePasswordChange(values) {
  /** @type {FieldErrors} */
  const errors = {};
  if (values.currentPassword === "") set(errors, "currentPassword", "required");
  const issue = passwordIssue(values.newPassword);
  if (issue) set(errors, "newPassword", issue);
  else if (values.newPassword === values.currentPassword) set(errors, "newPassword", "same");
  if (values.newPasswordConfirm === "") set(errors, "newPasswordConfirm", "required");
  else if (values.newPasswordConfirm !== values.newPassword) set(errors, "newPasswordConfirm", "mismatch");
  return errors;
}

/**
 * @param {EmailChangeValues} values
 * @param {School[]} schools
 * @param {string} currentEmail
 * @returns {FieldErrors}
 */
export function validateEmailChange(values, schools, currentEmail) {
  /** @type {FieldErrors} */
  const errors = {};
  const normalized = normalizeEmail(values.email);
  set(errors, "email", normalized !== "" && normalized === normalizeEmail(currentEmail) ? "same" : emailIssue(normalized, schools));
  if (values.currentPassword === "") set(errors, "currentPassword", "required");
  return errors;
}

/** @param {CreatorRequestValues} values @returns {FieldErrors} */
export function validateCreatorRequest(values) {
  /** @type {FieldErrors} */
  const errors = {};
  if (!values.individual) set(errors, "organizationName", textIssue(values.organizationName, ORGANIZATION_MAX_LENGTH));
  return errors;
}

/** @param {{ role: string, creatorStatus: string }} profile */
export function canRequestCreator(profile) {
  return profile.role === "participant" && (profile.creatorStatus === "none" || profile.creatorStatus === "rejected");
}
