/** Faux seulement si l'utilisateur a refusé : sans Permissions API (Safari ancien), le navigateur décidera. */
export async function geolocationNotDenied() {
  if (!("geolocation" in navigator)) return false;
  try {
    return (await navigator.permissions?.query({ name: "geolocation" }))?.state !== "denied";
  } catch {
    return true;
  }
}

export function currentPosition({ timeout = 10000 } = {}) {
  return new Promise((resolve, reject) => {
    if (!("geolocation" in navigator)) {
      reject({ code: "unsupported" });
      return;
    }
    navigator.geolocation.getCurrentPosition(
      (pos) => resolve({ lat: pos.coords.latitude, lng: pos.coords.longitude }),
      (err) => reject({ code: { 1: "denied", 2: "unavailable", 3: "timeout" }[err.code] ?? "unavailable" }),
      { enableHighAccuracy: false, timeout, maximumAge: 60000 },
    );
  });
}
