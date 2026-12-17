/** @typedef {import("../school/schoolMapper.js").School} School */

/**
 * @typedef {object} RegistrationValues
 * @property {"participant" | "creator"} profile
 * @property {string} firstName
 * @property {string} lastName
 * @property {string} email
 * @property {string} schoolId
 * @property {string} password
 * @property {string} passwordConfirm
 * @property {boolean} termsAccepted
 * @property {string[]} interests
 * @property {number} searchRadiusKm
 * @property {string} organizationName
 * @property {boolean} individual
 * @property {string} website
 */

/** @typedef {Partial<Record<keyof RegistrationValues, string>>} RegistrationErrors */

export const NAME_MAX_LENGTH = 80;
export const EMAIL_MAX_LENGTH = 190;
export const ORGANIZATION_MAX_LENGTH = 120;
export const PASSWORD_MIN_LENGTH = 12;
// bcrypt ignore ce qui depasse 72 octets : le back refuse, le front aussi.
export const PASSWORD_MAX_BYTES = 72;
export const RADIUS_MIN_KM = 1;
export const RADIUS_MAX_KM = 20;
export const DEFAULT_RADIUS_KM = 3;
export const PASSWORD_STRENGTH_MAX = 4;

export const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/** @param {string} email @returns {string} */
export function emailDomain(email) {
  const normalized = normalizeEmail(email);
  const at = normalized.lastIndexOf("@");
  return at < 0 ? "" : normalized.slice(at + 1);
}

/** @param {string} email */
export function normalizeEmail(email) {
  return email.trim().toLowerCase();
}

/** @param {School[]} schools @param {string} email @returns {School|null} */
export function schoolForEmail(schools, email) {
  const domain = emailDomain(email);
  return domain === "" ? null : schools.find((school) => school.emailDomain === domain) ?? null;
}

/** @param {string} password @returns {string|null} */
export function passwordIssue(password) {
  if (password === "") return "required";
  if ([...password].length < PASSWORD_MIN_LENGTH) return "too_short";
  if (new TextEncoder().encode(password).length > PASSWORD_MAX_BYTES) return "too_long";
  if (!/\p{Lu}/u.test(password)) return "missing_uppercase";
  if (!/\d/.test(password)) return "missing_digit";
  return null;
}

/**
 * @param {string} password
 */
export function passwordStrength(password) {
  if (password === "") return 0;
  if (passwordIssue(password) !== null) return 1;
  let score = 1;
  if ([...password].length >= 16) score++;
  if (/\p{Ll}/u.test(password)) score++;
  if (/[^\p{L}\d]/u.test(password)) score++;
  return Math.min(score, PASSWORD_STRENGTH_MAX);
}

/** @param {string} value @param {number} max @returns {string|null} */
export function textIssue(value, max) {
  if (value.trim() === "") return "required";
  return [...value.trim()].length > max ? "too_long" : null;
}

/** @param {string} email @param {School[]} schools @returns {string|null} */
export function emailIssue(email, schools) {
  const trimmed = email.trim();
  if (trimmed === "") return "required";
  if (trimmed.length > EMAIL_MAX_LENGTH) return "too_long";
  if (!EMAIL_PATTERN.test(trimmed)) return "invalid";
  return schoolForEmail(schools, trimmed) === null ? "domain_not_allowed" : null;
}

/**
 * @param {RegistrationValues} values
 * @param {School[]} schools
 * @returns {RegistrationErrors}
 */
export function validateRegistration(values, schools) {
  /** @type {RegistrationErrors} */
  const errors = {};
  const set = (/** @type {keyof RegistrationValues} */ field, /** @type {string|null} */ code) => {
    if (code) errors[field] = code;
  };

  set("lastName", textIssue(values.lastName, NAME_MAX_LENGTH));
  set("firstName", textIssue(values.firstName, NAME_MAX_LENGTH));

  const school = schools.find((s) => String(s.id) === values.schoolId) ?? null;
  const emailCode = emailIssue(values.email, schools);
  if (emailCode) set("email", emailCode);
  else if (school !== null && school.emailDomain !== emailDomain(values.email)) set("email", "school_mismatch");

  if (school === null) set("schoolId", "required");

  if (values.profile === "creator" && !values.individual) {
    set("organizationName", textIssue(values.organizationName, ORGANIZATION_MAX_LENGTH));
  }

  set("password", passwordIssue(values.password));
  if (values.passwordConfirm === "") set("passwordConfirm", "required");
  else if (values.passwordConfirm !== values.password) set("passwordConfirm", "mismatch");

  if (values.interests.length === 0) set("interests", "required");
  const radius = values.searchRadiusKm;
  if (!Number.isInteger(radius) || radius < RADIUS_MIN_KM || radius > RADIUS_MAX_KM) set("searchRadiusKm", "out_of_range");
  if (!values.termsAccepted) set("termsAccepted", "required");
  return errors;
}
