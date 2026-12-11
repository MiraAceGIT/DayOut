// Miroir de back/src/Model/EventRegistration/Attendance/CheckInToken : 32 caracteres hexadecimaux.

const CODE_PATTERN = /^[0-9a-f]{32}$/;

/** Saisie manuelle : espaces, tirets et majuscules sont toleres. @param {string} input */
export function normalizeCheckInCode(input) {
  return String(input).replace(/[\s-]+/g, "").toLowerCase();
}

/** @param {string} code */
export function isCheckInCode(code) {
  return CODE_PATTERN.test(code);
}
