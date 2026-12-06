// Jamais de HTML brut, de handler en string ni d'URL non http(s) (javascript:, data:).

const FORBIDDEN_PROPS = new Set(["innerhtml", "outerhtml", "srcdoc"]);
const URL_ATTRS = new Set(["href", "src", "action", "formaction", "poster", "cite", "xlink:href"]);
const SAFE_PROTOCOLS = new Set(["http:", "https:"]);

// new URL() normalise comme le navigateur : `java\tscript:` est bien bloque.
/** @param {unknown} value */
export function isSafeUrl(value) {
  try {
    return SAFE_PROTOCOLS.has(new URL(String(value), document.baseURI).protocol);
  } catch {
    return false;
  }
}

/** @param {HTMLElement} el @param {string} name @param {unknown} value */
function setProp(el, name, value) {
  if (value === null || value === undefined || value === false) return;
  const lower = name.toLowerCase();

  if (FORBIDDEN_PROPS.has(lower)) {
    console.warn(`h(): prop "${name}" refusee (jamais de HTML brut).`);
    return;
  }
  if (name === "class" || name === "className") {
    el.className = Array.isArray(value) ? value.filter(Boolean).join(" ") : String(value);
    return;
  }
  if (name === "dataset" && typeof value === "object") {
    for (const [k, v] of Object.entries(value)) {
      if (v !== null && v !== undefined) el.dataset[k] = String(v);
    }
    return;
  }
  if (lower.startsWith("on")) {
    if (typeof value === "function") {
      el.addEventListener(lower.slice(2), /** @type {EventListener} */ (value));
    } else {
      console.warn(`h(): handler "${name}" ignore (fonction attendue).`);
    }
    return;
  }
  if (URL_ATTRS.has(lower) && !isSafeUrl(value)) {
    console.warn(`h(): URL refusee pour "${name}".`);
    return;
  }
  el.setAttribute(name, value === true ? "" : String(value));
}

/** @param {Element} el @param {unknown[]} children */
function appendChildren(el, children) {
  for (const child of children) {
    if (child === null || child === undefined || child === false || child === true) continue;
    if (Array.isArray(child)) {
      appendChildren(el, child);
    } else if (child instanceof Node) {
      el.append(child);
    } else {
      el.append(String(child));
    }
  }
}

/** @param {string} tag @param {Record<string, unknown>|null} [props] @param {...unknown} children @returns {HTMLElement} */
export function h(tag, props = {}, ...children) {
  const el = document.createElement(tag);
  for (const [name, value] of Object.entries(props ?? {})) setProp(el, name, value);
  appendChildren(el, children);
  return el;
}
