import { toEvent } from "../src/model/mappers/event/eventMapper.js";

/** @returns {import("../src/model/dto/creatorDto.js").CreatorDto} */
export const creatorDto = (overrides = {}) => ({
  id: "0193a1b2-7c3d-7e4f-8a5b-6c7d8e9f0a1b", displayName: "Garage ISEP", description: null, avatarUrl: null, schoolName: "ISEP", ...overrides,
});

/** @returns {import("../src/model/dto/eventDto.js").EventDto} */
export function eventDto(overrides = {}) {
  return {
    id: 1,
    title: "Soirée de rentrée",
    slug: "soiree-rentree",
    description: "DJ set",
    coverImageUrl: null,
    startAt: "2026-11-07T20:00:00+00:00",
    endAt: "2026-11-08T02:00:00+00:00",
    venueName: "Le Rooftop",
    addressLine: "28 rue Notre-Dame-des-Victoires",
    city: "Paris",
    postalCode: "75002",
    latitude: 48.8689,
    longitude: 2.341,
    capacity: 250,
    registeredCount: 12,
    isPaid: true,
    price: { amount: "15.00", currency: "EUR" },
    externalTicketUrl: null,
    schoolRestricted: false,
    status: "published",
    categories: [{ slug: "soiree", label: "Soirée" }],
    creator: creatorDto(),
    ...overrides,
  };
}

export const event = (overrides = {}) => toEvent(eventDto(overrides));

// Espaces insecables du format fr-FR -> espace simple : assertions independantes d'ICU.
export const spaces = (text) => text.replace(/\s/g, " ");

const HTTP_TITLES = { 401: "Unauthorized", 404: "Not Found", 422: "Unprocessable Content", 429: "Too Many Requests", 500: "Internal Server Error", 503: "Service Unavailable" };

/**
 * Reponse d'erreur de l'API v1 : Problem Details (RFC 9457), comme le back (ADR 0002).
 * @param {number} status
 * @param {{ code?: string, detail?: string, errors?: Array<{ field: string, message: string }>, headers?: Record<string, string>, [extension: string]: unknown }} [problem]
 */
export function problem(status, { headers = {}, ...members } = {}) {
  return new Response(JSON.stringify({ type: "about:blank", title: HTTP_TITLES[status] ?? "Error", status, ...members }), {
    status,
    headers: { "Content-Type": "application/problem+json", ...headers },
  });
}
