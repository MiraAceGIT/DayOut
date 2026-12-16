const API = "http://localhost:8000/v1/";

const inDays = (days, hour) => {
  const date = new Date();
  date.setUTCDate(date.getUTCDate() + days);
  date.setUTCHours(hour, 0, 0, 0);
  return date.toISOString();
};

export const EVENT = {
  id: "0193a1b2-0000-7000-8000-000000000001",
  title: "Soirée de rentrée",
  slug: "soiree-rentree",
  description: "DJ set",
  coverImageUrl: null,
  startAt: inDays(2, 19),
  endAt: inDays(2, 23),
  venueName: "Le Rooftop",
  addressLine: "1 place de l'Hôtel de Ville",
  city: "Paris",
  postalCode: "75004",
  latitude: 48.8566,
  longitude: 2.3522,
  capacity: 250,
  registeredCount: 12,
  isPaid: false,
  price: null,
  externalTicketUrl: null,
  schoolRestricted: null,
  status: "published",
  categories: [{ slug: "soiree", label: "Soirée" }],
  creator: { id: "0193a1b2-7c3d-7e4f-8a5b-6c7d8e9f0a1b", displayName: "BDE ISEP", description: null, avatarUrl: null, schoolName: "ISEP" },
};

/** Date AAAA-MM-JJ dans $days jours (UTC : assez proche de Paris pour un test). */
const dayIn = (days) => inDays(days, 12).slice(0, 10);

/** Deux jours en exterieur : pluie probable le second. */
export const WEATHER = {
  status: "forecast",
  isOutdoor: true,
  availableFrom: null,
  days: [
    { date: dayIn(2), available: true, availableFrom: null, weatherCode: 1, temperatureMin: 6, temperatureMax: 12,
      precipitationProbability: 10, windSpeedMax: 15, rainLikely: false,
      hours: [19, 20, 21, 22].map((hour) => ({ time: inDays(2, hour), weatherCode: 1, temperature: 9, precipitationProbability: 10 })) },
    { date: dayIn(3), available: true, availableFrom: null, weatherCode: 63, temperatureMin: 5, temperatureMax: 8,
      precipitationProbability: 90, windSpeedMax: 30, rainLikely: true,
      hours: [{ time: inDays(3, 9), weatherCode: 63, temperature: 6, precipitationProbability: 90 }] },
  ],
  source: { name: "Open-Meteo", url: "https://open-meteo.com/" },
};

export const SESSION = {
  user: { id: "01a19467-efd0-7cb8-b5c0-682a6cd52880", firstName: "Lina", role: "participant", creatorStatus: "none", school: null },
  csrfToken: "c".repeat(64),
  expiresAt: inDays(1, 12),
};

export const PLANNING = {
  id: "0193a1b2-0000-7000-8000-0000000000f1",
  name: "Samedi soir",
  day: EVENT.startAt.slice(0, 10),
  travelMode: "transit",
  events: [EVENT],
  legs: [],
};

const json = (status, data) => ({ status, contentType: "application/json", body: JSON.stringify({ data }) });
const problem = (status, code) => ({
  status, contentType: "application/problem+json", body: JSON.stringify({ type: "about:blank", title: "Error", status, code }),
});
const page = (items) => ({ items, limit: items.length || 20, offset: 0, hasMore: false, total: items.length });

/**
 * API simulee dans le navigateur ; tout autre appel externe (tuiles, IGN) est coupe.
 * @param {import("@playwright/test").Page} pw
 * @param {{ signedIn?: boolean, password?: string }} [options]
 */
export async function fakeApi(pw, { signedIn = false, password = "Password!2026" } = {}) {
  let session = signedIn ? SESSION : null;
  await pw.route((url) => url.hostname !== "127.0.0.1" && !url.href.startsWith(API), (route) => route.abort());
  await pw.route(`${API}**`, async (route) => {
    const request = route.request();
    const { pathname } = new URL(request.url());
    const endpoint = `${request.method()} ${pathname.slice("/v1".length)}`;
    switch (endpoint) {
      case "GET /sessions/current": return route.fulfill(json(200, session));
      case "POST /sessions": {
        if (request.postDataJSON().password !== password) return route.fulfill(problem(401, "INVALID_CREDENTIALS"));
        session = SESSION;
        return route.fulfill(json(201, session));
      }
      case "GET /events": return route.fulfill(json(200, page([EVENT])));
      case `GET /events/${EVENT.id}`: return route.fulfill(json(200, EVENT));
      case `GET /events/${EVENT.id}/weather`: return route.fulfill(json(200, WEATHER));
      case "GET /categories": return route.fulfill(json(200, [{ slug: "soiree", label: "Soirée" }]));
      case "GET /plannings":
        if (!session) return route.fulfill(problem(401, "AUTHENTICATION_REQUIRED"));
        return route.fulfill(json(200, page([{ id: PLANNING.id, name: PLANNING.name, day: PLANNING.day, travelMode: "transit", eventCount: 1 }])));
      case `GET /plannings/${PLANNING.id}`: return route.fulfill(json(200, PLANNING));
      case `GET /plannings/${PLANNING.id}/legs`: return route.fulfill(json(200, []));
      default: return route.fulfill(problem(404, "NOT_FOUND"));
    }
  });
}
