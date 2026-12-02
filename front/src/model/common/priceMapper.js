// Conversion par la chaine, jamais par un flottant (0.1 + 0.2 !== 0.3).

/** @typedef {import("../event/eventDto.js").PriceDto} PriceDto */

const AMOUNT = /^(\d{1,9})(?:\.(\d{1,2}))?$/;

/** @param {unknown} amount @returns {number} */
export function centsFromAmount(amount) {
  const match = typeof amount === "string" ? AMOUNT.exec(amount.trim()) : null;
  if (!match) return 0;
  return Number(match[1]) * 100 + Number((match[2] ?? "").padEnd(2, "0"));
}

/** @param {number} cents @returns {string} */
export function amountFromCents(cents) {
  const safe = Number.isInteger(cents) && cents > 0 ? cents : 0;
  return `${Math.trunc(safe / 100)}.${String(safe % 100).padStart(2, "0")}`;
}

/** @param {PriceDto | null | undefined} price @returns {{ priceCents: number, currency: string }} */
export function toPrice(price) {
  return { priceCents: centsFromAmount(price?.amount), currency: String(price?.currency ?? "EUR") };
}

/** @param {number} priceCents @param {string} currency @returns {PriceDto} */
export function toPriceDto(priceCents, currency) {
  return { amount: amountFromCents(priceCents), currency };
}
