/** @typedef {import("../../dto/eventRegistrationsDto.js").EventRegistrationsDto} EventRegistrationsDto */

/**
 * @typedef {object} Registrant
 * @property {string} lastName
 * @property {string} firstName
 * @property {string|null} school
 * @property {string} registeredAt ISO 8601
 * @property {"present"|"absent"|null} presence null avant la fin de l'event et pour un event payant
 */

/**
 * @typedef {object} EventRegistrations
 * @property {number} eventId
 * @property {string} title
 * @property {"draft"|"published"|"cancelled"|"archived"} status
 * @property {string} startAt
 * @property {string} endAt
 * @property {boolean} ended
 * @property {boolean} isPaid
 * @property {number} registeredCount
 * @property {number|null} capacity null = places illimitees
 * @property {number|null} ticketClicks null pour un event gratuit
 * @property {number|null} estimatedParticipants
 * @property {Registrant[]} registrations
 */

/** @param {EventRegistrationsDto} dto @returns {EventRegistrations} */
export function toEventRegistrations(dto) {
  return {
    eventId: dto.event_id,
    title: dto.title,
    status: dto.status,
    startAt: dto.start_at,
    endAt: dto.end_at,
    ended: dto.ended,
    isPaid: dto.is_paid,
    registeredCount: dto.registered_count,
    capacity: dto.capacity ?? null,
    ticketClicks: dto.ticket_clicks ?? null,
    estimatedParticipants: dto.estimated_participants ?? null,
    registrations: (dto.registrations ?? []).map((r) => ({
      lastName: r.last_name,
      firstName: r.first_name,
      school: r.school ?? null,
      registeredAt: r.registered_at,
      presence: r.presence ?? null,
    })),
  };
}
