import { frontUrl } from "./config.js";

// @sentry/browser 11.27.0 (bundle officiel), servi par le site comme Leaflet : script-src reste 'self'.
const SENTRY_JS = {
  url: frontUrl("assets/vendor/sentry/bundle.min.js").href,
  integrity: "sha256-Dbqmhyh9kBZjaf3i43b1vW3nSEBq5TqBqBW60umXxcY=",
};

/** Forme d'un hote d'ingestion Sentry ; connect-src (index.html) n'ouvre que celui de l'organisation du projet. */
const INGEST_HOST = /^o\d+\.ingest(\.[a-z]{2})?\.sentry\.io$/;

/**
 * @typedef {object} ErrorReportingOptions
 * @property {string} dsn
 * @property {string} environment
 */

/**
 * Options Sentry lues dans config.local.js ; null (rien de charge ni d'envoye) sans DSN valide.
 * @param {{ sentryDsn?: string, environment?: string } | undefined} config
 * @returns {ErrorReportingOptions | null}
 */
export function errorReportingOptions(config) {
  const dsn = typeof config?.sentryDsn === "string" ? config.sentryDsn.trim() : "";
  if (dsn === "") return null;
  let url;
  try {
    url = new URL(dsn);
  } catch {
    return null;
  }
  if (url.protocol !== "https:" || !INGEST_HOST.test(url.hostname)) return null;
  const environment = typeof config?.environment === "string" && config.environment.trim() !== ""
    ? config.environment.trim()
    : "dev";
  return { dsn, environment };
}

/**
 * Charge Sentry si un DSN est configure ; les erreurs JS non rattrapees lui sont ensuite envoyees.
 * Sans donnees personnelles : ni IP, ni cookies, ni corps de requete.
 * @param {{ sentryDsn?: string, environment?: string } | undefined} [config]
 */
export function startErrorReporting(config = window.DAYOUT_CONFIG) {
  const options = errorReportingOptions(config);
  if (!options || document.querySelector(`script[src="${SENTRY_JS.url}"]`)) return;
  const script = document.createElement("script");
  script.src = SENTRY_JS.url;
  script.integrity = SENTRY_JS.integrity;
  script.onload = () => window.Sentry?.init({ ...options, sendDefaultPii: false });
  script.onerror = () => script.remove();
  document.head.append(script);
}
