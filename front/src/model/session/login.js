import { EMAIL_MAX_LENGTH, EMAIL_PATTERN, PASSWORD_MAX_BYTES } from "../user/registration.js";

/**
 * @typedef {object} LoginValues
 * @property {string} email
 * @property {string} password
 */

/** @typedef {Partial<Record<keyof LoginValues, string>>} LoginErrors champ -> code d'erreur */

const LOGIN_REFUSALS = /** @type {const} */ (["INVALID_CREDENTIALS", "ACCOUNT_SUSPENDED", "EMAIL_NOT_VERIFIED"]);

/** @typedef {typeof LOGIN_REFUSALS[number]} LoginRefusal */

/** @param {string|null|undefined} code @returns {code is LoginRefusal} */
export function isLoginRefusal(code) {
  return /** @type {readonly (string|null|undefined)[]} */ (LOGIN_REFUSALS).includes(code);
}

/**
 * Champs vides et format de l'adresse seulement : la complexite du mot de passe vaut a l'inscription, un mauvais
 * mot de passe est refuse par le serveur.
 * @param {LoginValues} values
 * @returns {LoginErrors}
 */
export function validateLogin(values) {
  /** @type {LoginErrors} */
  const errors = {};
  const email = values.email.trim();
  if (email === "") errors.email = "required";
  else if (email.length > EMAIL_MAX_LENGTH || !EMAIL_PATTERN.test(email)) errors.email = "invalid";

  if (values.password === "") errors.password = "required";
  else if (new TextEncoder().encode(values.password).length > PASSWORD_MAX_BYTES) errors.password = "too_long";
  return errors;
}
