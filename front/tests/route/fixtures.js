/** @returns {import("../../src/model/route/routeDto.js").RouteDto} */
export const transitDto = () => ({
  mode: "transit",
  durationSeconds: 1722,
  distanceMeters: null,
  departureAt: "2026-12-05T13:15:19+01:00",
  arrivalAt: "2026-12-05T13:44:01+01:00",
  transfers: 1,
  sections: [
    { type: "walk", durationSeconds: 476, distanceMeters: 310, mode: null, line: null, color: null, textColor: null, direction: null,
      from: "Place du Carrousel", to: "Palais Royal - Musée du Louvre", stopCount: 0, path: [[48.8606, 2.3364], [48.8622, 2.3367]] },
    { type: "transit", durationSeconds: 749, distanceMeters: null, mode: "metro", line: "1", color: "#FFBE00", textColor: "#000000",
      direction: "Château de Vincennes", from: "Palais Royal - Musée du Louvre", to: "Nation", stopCount: 8, path: [[48.8622, 2.3367], [48.8483, 2.3959]] },
    { type: /** @type {any} */ ("teleport"), durationSeconds: 1, distanceMeters: null, mode: null, line: null, color: null, textColor: null,
      direction: null, from: null, to: null, stopCount: 0, path: [] },
    { type: "wait", durationSeconds: 166, distanceMeters: null, mode: null, line: null, color: "red", textColor: null, direction: null,
      from: null, to: null, stopCount: 0, path: [] },
  ],
});

/** @returns {import("../../src/model/route/routeDto.js").RouteDto} */
export const cyclingDto = () => ({
  mode: "cycling", durationSeconds: 1500, distanceMeters: 5230, departureAt: "2026-12-05T12:00:00+00:00", arrivalAt: "2026-12-05T12:25:00+00:00",
  transfers: 0, sections: [{ type: "cycle", durationSeconds: 1500, distanceMeters: 5230, mode: null, line: null, color: null, textColor: null,
    direction: null, from: null, to: null, stopCount: 0, path: [[48.8606, 2.3364], [48.8483, 2.3959]] }],
});
