import { normalizeEmail } from "../../domain/registration.js";

/** @typedef {import("../../dto/userDto.js").UserCreateDto} UserCreateDto */
/** @typedef {import("../../dto/userDto.js").EmailVerificationCreateDto} EmailVerificationCreateDto */
/** @typedef {import("../../domain/registration.js").RegistrationValues} RegistrationValues */

/**
 * @param {RegistrationValues} values
 * @returns {UserCreateDto}
 */
export function toUserCreateDto(values) {
  const creator = values.profile === "creator";
  const individual = creator && values.individual;
  return {
    profile: creator ? "creator" : "participant",
    firstName: values.firstName.trim(),
    lastName: values.lastName.trim(),
    email: normalizeEmail(values.email),
    schoolId: Number(values.schoolId),
    password: values.password,
    termsAccepted: values.termsAccepted,
    interests: [...new Set(values.interests)],
    searchRadiusKm: values.searchRadiusKm,
    organizationName: creator && !individual ? values.organizationName.trim() : null,
    individual,
    website: values.website,
  };
}

/** @param {string} token @returns {EmailVerificationCreateDto} */
export function toEmailVerificationCreateDto(token) {
  return { token };
}

/**
 * @param {Record<string, unknown> | null | undefined} details
 * @returns {string[]}
 */
export function toFormFields(details) {
  return [...new Set(Object.keys(details ?? {}).map((field) => field.split(".")[0]))];
}
