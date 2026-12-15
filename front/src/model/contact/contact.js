import { EMAIL_MAX_LENGTH, EMAIL_PATTERN, textIssue } from "../user/registration.js";

/** @typedef {import("./contactDto.js").ContactSubject} ContactSubject */

/**
 * @typedef {object} ContactValues
 * @property {string} name
 * @property {string} email
 * @property {string} subject
 * @property {string} message
 * @property {string} website - piege a robots, vide pour un humain
 */

/** @typedef {Record<string, string>} FieldErrors */

/** Memes bornes que ContactMessageCreateDto (back). */
export const CONTACT_NAME_MAX_LENGTH = 100;
export const CONTACT_MESSAGE_MIN_LENGTH = 10;
export const CONTACT_MESSAGE_MAX_LENGTH = 5000;

/** @type {readonly ContactSubject[]} */
export const CONTACT_SUBJECTS = ["question", "technical", "report", "partnership", "other"];

/** @param {string} value @returns {value is ContactSubject} */
export function isContactSubject(value) {
  return /** @type {readonly string[]} */ (CONTACT_SUBJECTS).includes(value);
}

/** @param {ContactValues} values @returns {FieldErrors} champ -> code */
export function validateContact(values) {
  /** @type {FieldErrors} */
  const errors = {};
  const nameIssue = textIssue(values.name, CONTACT_NAME_MAX_LENGTH);
  if (nameIssue) errors.name = nameIssue;

  const email = values.email.trim();
  if (email === "") errors.email = "required";
  else if (email.length > EMAIL_MAX_LENGTH) errors.email = "too_long";
  else if (!EMAIL_PATTERN.test(email)) errors.email = "invalid";

  if (!isContactSubject(values.subject)) errors.subject = "required";

  const length = [...values.message.trim()].length;
  if (length === 0) errors.message = "required";
  else if (length < CONTACT_MESSAGE_MIN_LENGTH) errors.message = "too_short";
  else if (length > CONTACT_MESSAGE_MAX_LENGTH) errors.message = "too_long";
  return errors;
}
