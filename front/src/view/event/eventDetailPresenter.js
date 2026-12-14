import { formatEventWhen, formatPrice, formatRemainingPlaces, pluralize } from "../../shared/format.js";
import { schoolOnlyLabel } from "./registrationPresenter.js";

/** @typedef {import("../../model/event/event.js").Event} Event */

/** @param {string} name */
export function initials(name) {
  return name.trim().split(/\s+/).slice(0, 2).map((part) => part.charAt(0)).join("").toUpperCase();
}

/** Ligne « Accès » : l'ecole quand l'evenement lui est reserve. @param {Event} event */
function accessLabel(event) {
  return event.schoolRestricted ? schoolOnlyLabel(event.schoolRestricted.shortName) : "Ouvert à toutes les écoles";
}

/** @param {Event} event */
export function presentEventDetail(event) {
  const address = [event.addressLine, [event.postalCode, event.city].filter(Boolean).join(" ")].filter(Boolean).join(", ");
  const place = event.venueName || event.city || "Lieu à préciser";
  const unlimited = event.capacity === null;
  const creatorName = event.creator?.displayName ?? "";

  return {
    documentTitle: `${event.title} — DayOut`,
    title: event.title,
    place,
    address: address || "Adresse à préciser",
    city: event.city || "",
    when: {
      datetime: event.startAt,
      label: formatEventWhen(event.startAt, event.endAt, { withEnd: true, withYear: true }),
    },
    creator: {
      name: creatorName,
      initials: initials(creatorName),
      school: event.creator?.schoolName || "Organisateur",
      description: event.creator?.description || "",
    },
    description: event.description,
    places: formatRemainingPlaces(event.remainingPlaces),
    availability: event.availability || "unlimited",
    practicalSummary: [
      unlimited ? "Capacité illimitée" : pluralize(/** @type {number} */ (event.capacity), "place"),
      accessLabel(event),
    ].join(" · "),
    price: formatPrice(event.priceCents, { isPaid: event.isPaid, currency: event.currency }),
    registrations: `${pluralize(event.registeredCount, "inscrit")}${unlimited ? " · Capacité illimitée" : ` sur ${pluralize(/** @type {number} */ (event.capacity), "place")}`}`,
    capacity: event.capacity === null ? null : {
      max: event.capacity,
      value: event.registeredCount,
      label: `${event.registeredCount} / ${event.capacity}`,
    },
    showFreeEntry: !event.isPaid,
    showFreeReliability: !event.isPaid,
    ticketUrl: event.isPaid ? event.externalTicketUrl : null,
    tags: [...event.categories.map((category) => category.label), event.isPaid ? "Payant" : "Gratuit"],
    coverImageUrl: event.coverImageUrl,
  };
}
