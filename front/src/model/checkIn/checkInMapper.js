/** @typedef {import("./checkInDto.js").CheckInDto} CheckInDto */
/** @typedef {import("./checkInDto.js").CheckInCreateDto} CheckInCreateDto */
/** @typedef {import("./checkIn.js").CheckIn} CheckIn */

/** @param {CheckInDto} dto @returns {CheckIn} */
export function toCheckIn(dto) {
  return {
    registrationId: dto.registrationId,
    checkedInAt: dto.checkedInAt,
    participant: {
      firstName: dto.participant.firstName,
      lastName: dto.participant.lastName,
      school: dto.participant.school ?? null,
    },
  };
}

/** @param {string} code deja normalise @returns {CheckInCreateDto} */
export function toCheckInCreateDto(code) {
  return { token: code };
}
