import { availabilityOf, remainingPlaces } from "./event.js";
import { toCategory, toCategoryDto } from "../category/categoryMapper.js";
import { toCreator, toCreatorDto } from "../creator/creatorMapper.js";
import { toPrice, toPriceDto } from "../common/priceMapper.js";

/** @typedef {import("./eventDto.js").EventDto} EventDto */
/** @typedef {import("./event.js").Event} Event */

// null et non 0 : 0 est une vraie coordonnee.
/** @param {unknown} value @returns {number|null} */
function toCoordinate(value) {
  if (value === null || value === undefined || value === "") return null;
  const n = Number(value);
  return Number.isFinite(n) ? n : null;
}

/** @param {EventDto} dto @returns {Event} */
export function toEvent(dto) {
  const latitude = toCoordinate(dto.latitude);
  const longitude = toCoordinate(dto.longitude);
  const registeredCount = dto.registeredCount ?? 0;
  const remaining = remainingPlaces(dto.capacity, registeredCount);
  const { priceCents, currency } = toPrice(dto.price);

  return {
    id: dto.id,
    title: dto.title ?? "",
    slug: dto.slug,
    description: dto.description,
    coverImageUrl: dto.coverImageUrl ?? null,
    startAt: dto.startAt,
    endAt: dto.endAt,
    venueName: dto.venueName,
    addressLine: dto.addressLine ?? null,
    city: dto.city,
    postalCode: dto.postalCode ?? null,
    priceCents,
    isPaid: dto.isPaid,
    currency,
    registeredCount,
    capacity: dto.capacity,
    remainingPlaces: remaining,
    availability: availabilityOf(remaining),
    position: latitude !== null && longitude !== null ? { lat: latitude, lng: longitude } : null,
    externalTicketUrl: dto.externalTicketUrl ?? null,
    schoolRestricted: dto.schoolRestricted
      ? { id: String(dto.schoolRestricted.id), shortName: dto.schoolRestricted.shortName }
      : null,
    isOutdoor: Boolean(dto.isOutdoor),
    status: dto.status ?? "published",
    categories: Array.isArray(dto.categories) ? dto.categories.map(toCategory) : [],
    creator: dto.creator ? toCreator(dto.creator) : null,
    ticketClicksCount: dto.ticketClicksCount ?? 0,
    participationsEstimees: dto.participationsEstimees ?? 0,
  };
}

/** @param {unknown} dtos @returns {Event[]} */
export function toEvents(dtos) {
  return Array.isArray(dtos) ? dtos.map(toEvent) : [];
}

/** @param {Event} event */
export function toEventDto(event) {
  return /** @type {EventDto} */ ({
    id: event.id,
    title: event.title,
    slug: event.slug,
    description: event.description,
    coverImageUrl: event.coverImageUrl,
    startAt: event.startAt,
    endAt: event.endAt,
    venueName: event.venueName,
    addressLine: event.addressLine,
    city: event.city,
    postalCode: event.postalCode,
    latitude: event.position?.lat ?? null,
    longitude: event.position?.lng ?? null,
    capacity: event.capacity,
    registeredCount: event.registeredCount,
    isPaid: event.isPaid,
    price: toPriceDto(event.priceCents, event.currency),
    externalTicketUrl: event.externalTicketUrl,
    schoolRestricted: event.schoolRestricted,
    isOutdoor: event.isOutdoor,
    status: event.status,
    categories: event.categories.map(toCategoryDto),
    creator: event.creator ? toCreatorDto(event.creator) : null,
  });
}
