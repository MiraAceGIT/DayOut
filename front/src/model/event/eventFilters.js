/** @typedef {import("./event.js").Event} Event */
/** @typedef {(event: Event) => boolean} EventTest */
/** @typedef {{ free?: boolean, available?: boolean, categories?: Set<string>, weekend?: boolean, now?: Date }} Criteria */

export function weekendRange(now = new Date()) {
  const start = new Date(now.getFullYear(), now.getMonth(), now.getDate());
  const day = start.getDay();
  const offset = day === 0 ? -1 : 6 - day;
  start.setDate(start.getDate() + offset);
  const end = new Date(start);
  end.setDate(end.getDate() + 2);
  return { start, end };
}

export const isFree = (/** @type {Event} */ event) => event.isPaid === false;

export const hasPlacesLeft = (/** @type {Event} */ event) => event.availability !== "full";

/** @param {Set<string>} slugs @returns {EventTest} */
export const inCategories = (slugs) => (event) => event.categories.some((c) => slugs.has(c.slug));

/** @param {{ start: Date, end: Date }} range @returns {EventTest} */
export const startsWithin = ({ start, end }) => (event) => {
  const date = new Date(event.startAt);
  return date >= start && date < end;
};

/** @type {((criteria: Criteria) => EventTest | null)[]} */
export const USER_FILTERS = [
  ({ free }) => (free ? isFree : null),
  ({ available }) => (available ? hasPlacesLeft : null),
  ({ categories }) => (categories && categories.size > 0 ? inCategories(categories) : null),
  ({ weekend, now = new Date() }) => (weekend ? startsWithin(weekendRange(now)) : null),
];

/** @param {Criteria} criteria @param {typeof USER_FILTERS} [filters] @returns {EventTest} */
export function matchesCriteria(criteria, filters = USER_FILTERS) {
  const predicates = filters.map((toPredicate) => toPredicate(criteria)).filter((test) => test !== null);
  return (event) => predicates.every((test) => test(event));
}
