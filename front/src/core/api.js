import { API_BASE_URL } from "./config.js";

export const API_VERSION_PREFIX = "/v1";

const PROBLEM_MEMBERS = new Set(["type", "title", "status", "detail", "instance", "code", "requestId", "errors"]);
import { buildSignal } from "../shared/signal.js";

export { buildSignal };

export const DEFAULT_TIMEOUT_MS = 10000;

const UNSAFE_METHODS = new Set(["POST", "PUT", "PATCH", "DELETE"]);

/** @type {() => string | null | Promise<string | null>} */
let csrfTokenProvider = () => null;
/** @type {((error: ApiError) => void) | null} */
let unauthorizedHandler = null;

/** @param {() => string | null | Promise<string | null>} fn */
export function setCsrfTokenProvider(fn) {
  csrfTokenProvider = typeof fn === "function" ? fn : () => null;
}

/** @param {((error: ApiError) => void) | null} fn */
export function setUnauthorizedHandler(fn) {
  unauthorizedHandler = typeof fn === "function" ? fn : null;
}

export class ApiError extends Error {
  /**
   * @param {string} message
   * @param {{ type?: string, status?: number, code?: string|null, details?: object|null,
   *           requestId?: string|null, cause?: unknown }} [options]
   */
  constructor(message, {
    type = "http",
    status = 0,
    code = null,
    details = null,
    requestId = null,
    cause,
  } = {}) {
    super(message, cause === undefined ? undefined : { cause });
    this.name = "ApiError";
    this.type = type;
    this.status = status;
    this.code = code;
    this.details = details;
    this.requestId = requestId;
  }

  get isValidation() {
    return this.status === 422 && this.code === "VALIDATION_ERROR";
  }
}

/** @param {unknown} value @param {string} fallback @returns {string} */
function stringOr(value, fallback) {
  return typeof value === "string" && value !== "" ? value : fallback;
}

/**
 * Objet sans prototype : un champ "__proto__" reste une simple cle.
 * @param {any} problem
 * @returns {Record<string, unknown> | null}
 */
function problemDetails(problem) {
  if (!problem) return null;
  /** @type {Record<string, unknown>} */
  const details = Object.create(null);
  if (Array.isArray(problem.errors) && problem.errors.length > 0) {
    for (const item of problem.errors) {
      if (item && typeof item.field === "string") details[item.field] = String(item.message ?? "");
    }
  } else {
    for (const [key, value] of Object.entries(problem)) {
      if (!PROBLEM_MEMBERS.has(key)) details[key] = value;
    }
  }
  return Object.keys(details).length > 0 ? details : null;
}

/** @param {unknown} cause @param {AbortSignal|undefined} signal @param {string|null} [requestId] */
function transportError(cause, signal, requestId = null) {
  const reason = signal?.aborted ? signal.reason : cause;
  if (reason?.name === "TimeoutError") {
    return new ApiError("Delai d'attente depasse", { type: "timeout", requestId, cause });
  }
  if (reason?.name === "AbortError" || signal?.aborted) {
    return new ApiError("Requete annulee", { type: "abort", requestId, cause });
  }
  return new ApiError("Serveur injoignable", { type: "network", requestId, cause });
}

/**
 * @param {string} path
 * @param {{ method?: string, body?: unknown, headers?: Record<string, string>, signal?: AbortSignal,
 *           timeout?: number }} [options]
 */
async function apiFetch(path, {
  method = "GET",
  body,
  headers,
  signal,
  timeout = DEFAULT_TIMEOUT_MS,
} = {}) {
  const hasBody = body !== undefined && body !== null;
  // Un fichier part tel quel, avec son type (ex. image de couverture) ; le reste en JSON.
  const isFile = typeof Blob !== "undefined" && body instanceof Blob;
  /** @type {Record<string, string>} */
  const finalHeaders = {
    Accept: "application/json",
    ...(hasBody ? { "Content-Type": isFile ? body.type : "application/json" } : {}),
  };

  if (UNSAFE_METHODS.has(method)) {
    const token = await csrfTokenProvider();
    if (token) finalHeaders["X-CSRF-Token"] = String(token);
  }
  Object.assign(finalHeaders, headers || {});

  const finalSignal = buildSignal(signal, timeout);
  /** @type {RequestInit} */
  const options = {
    method,
    headers: finalHeaders,
    credentials: "include",
    ...(hasBody ? { body: isFile ? body : JSON.stringify(body) } : {}),
    ...(finalSignal ? { signal: finalSignal } : {}),
  };

  let res;
  try {
    res = await fetch(API_BASE_URL + API_VERSION_PREFIX + path, options);
  } catch (cause) {
    throw transportError(cause, finalSignal);
  }

  const requestId = res.headers.get("x-request-id");

  if (res.status === 204) {
    return null;
  }

  let text;
  try {
    text = await res.text();
  } catch (cause) {
    throw transportError(cause, finalSignal, requestId);
  }

  const contentType = res.headers.get("content-type") ?? "";
  const isJson = contentType.includes("application/json") || contentType.includes("application/problem+json");
  /** @type {any} */
  let payload = text;
  let parseError = null;
  if (isJson) {
    try {
      payload = JSON.parse(text);
    } catch (cause) {
      payload = null;
      parseError = cause;
    }
  }

  if (!res.ok) {
    const problem = payload && typeof payload === "object" ? payload : null;
    const error = new ApiError(stringOr(problem?.detail, stringOr(problem?.title, `HTTP ${res.status}`)), {
      type: "http",
      status: res.status,
      code: typeof problem?.code === "string" ? problem.code : null,
      details: problemDetails(problem),
      requestId: requestId ?? (typeof problem?.requestId === "string" ? problem.requestId : null),
      ...(parseError ? { cause: parseError } : {}),
    });
    if (res.status === 401 && unauthorizedHandler) {
      try {
        unauthorizedHandler(error);
      } catch (hookError) {
        console.error(hookError);
      }
    }
    throw error;
  }

  if (!isJson) {
    return payload;
  }

  if (parseError || payload === null || typeof payload !== "object") {
    throw new ApiError("Reponse JSON invalide", {
      type: "parse",
      status: res.status,
      requestId,
      ...(parseError ? { cause: parseError } : {}),
    });
  }

  return Object.prototype.hasOwnProperty.call(payload, "data") ? payload.data : payload;
}

/** @typedef {{ headers?: Record<string, string>, signal?: AbortSignal, timeout?: number }} RequestOptions */

export const api = {
  get:   (/** @type {string} */ path, /** @type {RequestOptions} */ options = {})       => apiFetch(path, { ...options, method: "GET" }),
  post:  (/** @type {string} */ path, /** @type {unknown} */ body, /** @type {RequestOptions} */ options = {}) => apiFetch(path, { ...options, method: "POST",   body }),
  put:   (/** @type {string} */ path, /** @type {unknown} */ body, /** @type {RequestOptions} */ options = {}) => apiFetch(path, { ...options, method: "PUT",    body }),
  patch: (/** @type {string} */ path, /** @type {unknown} */ body, /** @type {RequestOptions} */ options = {}) => apiFetch(path, { ...options, method: "PATCH",  body }),
  del:   (/** @type {string} */ path, /** @type {RequestOptions & { body?: unknown }} */ options = {}) => apiFetch(path, { ...options, method: "DELETE" }),
};
