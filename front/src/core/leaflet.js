const LEAFLET_JS = {
  url: "https://unpkg.com/leaflet@1.9.4/dist/leaflet.js",
  integrity: "sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=",
};
const LEAFLET_CSS = {
  url: "https://unpkg.com/leaflet@1.9.4/dist/leaflet.css",
  integrity: "sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=",
};

/** @type {Promise<any> | null} */
let loading = null;

function addStylesheet() {
  if (document.querySelector(`link[href="${LEAFLET_CSS.url}"]`)) return;
  const link = document.createElement("link");
  link.rel = "stylesheet";
  link.href = LEAFLET_CSS.url;
  link.integrity = LEAFLET_CSS.integrity;
  link.crossOrigin = "";
  document.head.append(link);
}

/** @returns {Promise<any>} */
export function loadLeaflet() {
  if (window.L) return Promise.resolve(window.L);
  loading ??= new Promise((resolve) => {
    addStylesheet();
    const script = document.createElement("script");
    script.src = LEAFLET_JS.url;
    script.integrity = LEAFLET_JS.integrity;
    script.crossOrigin = "";
    script.onload = () => resolve(window.L ?? null);
    script.onerror = () => {
      script.remove();
      loading = null;
      resolve(null);
    };
    document.head.append(script);
  });
  return loading;
}
