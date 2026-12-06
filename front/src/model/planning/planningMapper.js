import { toEvents } from "../event/eventMapper.js";
import { TRAVEL_MODES } from "../route/routeMapper.js";

/** @typedef {import("./planningDto.js").PlanningDto} PlanningDto */
/** @typedef {import("./planningDto.js").PlanningSummaryDto} PlanningSummaryDto */
/** @typedef {import("./planningDto.js").PlanningLegDto} PlanningLegDto */
/** @typedef {import("./planningDto.js").TravelTimeDto} TravelTimeDto */
/** @typedef {import("./planning.js").Planning} Planning */
/** @typedef {import("./planning.js").PlanningSummary} PlanningSummary */
/** @typedef {import("./planning.js").PlanningLeg} PlanningLeg */
/** @typedef {import("./planning.js").TravelTime} TravelTime */
/** @typedef {import("./planning.js").LegStatus} LegStatus */
/** @typedef {import("../route/routeMapper.js").TravelMode} TravelMode */

const LEG_STATUSES = ["ok", "tight", "late", "overlap", "unknown"];

/** @param {unknown} mode @returns {TravelMode} */
const travelMode = (mode) => (TRAVEL_MODES.includes(/** @type {TravelMode} */ (mode)) ? /** @type {TravelMode} */ (mode) : "transit");

/** @param {unknown} value */
const seconds = (value) => (Number.isFinite(Number(value)) ? Number(value) : 0);

/** @param {TravelTimeDto|null|undefined} dto @returns {TravelTime|null} */
export function toTravelTime(dto) {
  if (!dto) return null;
  return {
    mode: travelMode(dto.mode),
    duration: Math.max(0, seconds(dto.durationSeconds)),
    distance: Math.max(0, seconds(dto.distanceMeters)),
    source: dto.source === "routing" ? "routing" : "estimate",
    path: Array.isArray(dto.path)
      ? dto.path.map((point) => ({ lat: Number(point?.[0]), lng: Number(point?.[1]) }))
        .filter(({ lat, lng }) => Number.isFinite(lat) && Number.isFinite(lng))
      : [],
  };
}

/** @param {PlanningLegDto} dto @returns {PlanningLeg} */
export function toPlanningLeg(dto) {
  return {
    fromEventId: dto.fromEventId,
    toEventId: dto.toEventId,
    gap: seconds(dto.gapSeconds),
    travel: toTravelTime(dto.travel),
    margin: dto.marginSeconds === null || dto.marginSeconds === undefined ? null : seconds(dto.marginSeconds),
    status: LEG_STATUSES.includes(dto.status) ? dto.status : "unknown",
    conflict: Boolean(dto.conflict),
  };
}

/** @param {unknown} dtos @returns {PlanningLeg[]} */
export function toPlanningLegs(dtos) {
  return Array.isArray(dtos) ? dtos.map(toPlanningLeg) : [];
}

/** @param {PlanningSummaryDto} dto @returns {PlanningSummary} */
export function toPlanningSummary(dto) {
  return { id: dto.id, name: dto.name, day: dto.day, travelMode: travelMode(dto.travelMode), eventCount: seconds(dto.eventCount) };
}

/** @param {PlanningDto} dto @returns {Planning} */
export function toPlanning(dto) {
  return {
    id: dto.id,
    name: dto.name,
    day: dto.day,
    travelMode: travelMode(dto.travelMode),
    events: toEvents(dto.events),
    legs: toPlanningLegs(dto.legs),
  };
}

/**
 * @param {{ name: string, day: string, travelMode?: TravelMode }} planning
 * @returns {import("./planningDto.js").PlanningCreateDto}
 */
export function toPlanningCreateDto({ name, day, travelMode: mode = "transit" }) {
  return { name: name.trim(), day, travelMode: mode };
}
