// Icones Lucide via createElementNS : h() cree des elements HTML, pas SVG.
const SVG_NS = "http://www.w3.org/2000/svg";

/** @type {Record<string, [string, Record<string, string | number>][]>} */
const ICONS = {
  search: [
    ["circle", { cx: 11, cy: 11, r: 8 }],
    ["path", { d: "m21 21-4.3-4.3" }],
  ],
  "map-pin": [
    ["path", { d: "M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0" }],
    ["circle", { cx: 12, cy: 10, r: 3 }],
  ],
  "locate-fixed": [
    ["line", { x1: 2, x2: 5, y1: 12, y2: 12 }],
    ["line", { x1: 19, x2: 22, y1: 12, y2: 12 }],
    ["line", { x1: 12, x2: 12, y1: 2, y2: 5 }],
    ["line", { x1: 12, x2: 12, y1: 19, y2: 22 }],
    ["circle", { cx: 12, cy: 12, r: 7 }],
    ["circle", { cx: 12, cy: 12, r: 3 }],
  ],
  menu: [
    ["line", { x1: 4, x2: 20, y1: 6, y2: 6 }],
    ["line", { x1: 4, x2: 20, y1: 12, y2: 12 }],
    ["line", { x1: 4, x2: 20, y1: 18, y2: 18 }],
  ],
  "train-front": [
    ["path", { d: "M8 3.1V7a4 4 0 0 0 8 0V3.1" }],
    ["path", { d: "m9 15-1-1" }],
    ["path", { d: "m15 15 1-1" }],
    ["path", { d: "M9 19c-2.8 0-5-2.2-5-5v-4a8 8 0 0 1 16 0v4c0 2.8-2.2 5-5 5Z" }],
    ["path", { d: "m8 19-2 3" }],
    ["path", { d: "m16 22-2-3" }],
  ],
  "tram-front": [
    ["rect", { width: 16, height: 16, x: 4, y: 3, rx: 2 }],
    ["path", { d: "M4 11h16" }],
    ["path", { d: "M12 3v8" }],
    ["path", { d: "m8 19-2 3" }],
    ["path", { d: "m18 22-2-3" }],
    ["path", { d: "M8 15h.01" }],
    ["path", { d: "M16 15h.01" }],
  ],
  bus: [
    ["path", { d: "M8 6v6" }],
    ["path", { d: "M15 6v6" }],
    ["path", { d: "M2 12h19.6" }],
    ["path", { d: "M18 18h3s.5-1.7.8-2.8c.1-.4.2-.8.2-1.2 0-.4-.1-.8-.2-1.2l-1.4-5C20.1 6.8 19.1 6 18 6H4a2 2 0 0 0-2 2v10h3" }],
    ["circle", { cx: 7, cy: 18, r: 2 }],
    ["path", { d: "M9 18h5" }],
    ["circle", { cx: 16, cy: 18, r: 2 }],
  ],
  car: [
    ["path", { d: "M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2" }],
    ["circle", { cx: 7, cy: 17, r: 2 }],
    ["path", { d: "M9 17h6" }],
    ["circle", { cx: 17, cy: 17, r: 2 }],
  ],
  bike: [
    ["circle", { cx: 18.5, cy: 17.5, r: 3.5 }],
    ["circle", { cx: 5.5, cy: 17.5, r: 3.5 }],
    ["circle", { cx: 15, cy: 5, r: 1 }],
    ["path", { d: "M12 17.5V14l-3-3 4-3 2 3h2" }],
  ],
  footprints: [
    ["path", { d: "M4 16v-2.38C4 11.5 2.97 10.5 3 8c.03-2.72 1.49-6 4.5-6C9.37 2 10 3.8 10 5.5c0 3.11-2 5.66-2 8.68V16a2 2 0 1 1-4 0Z" }],
    ["path", { d: "M20 20v-2.38c0-2.12 1.03-3.12 1-5.62-.03-2.72-1.49-6-4.5-6C14.63 6 14 7.8 14 9.5c0 3.11 2 5.66 2 8.68V20a2 2 0 1 0 4 0Z" }],
    ["path", { d: "M16 17h4" }],
    ["path", { d: "M4 13h4" }],
  ],
  "arrow-right-left": [
    ["path", { d: "m16 3 4 4-4 4" }],
    ["path", { d: "M20 7H4" }],
    ["path", { d: "m8 21-4-4 4-4" }],
    ["path", { d: "M4 17h16" }],
  ],
  clock: [
    ["circle", { cx: 12, cy: 12, r: 10 }],
    ["path", { d: "M12 6v6l4 2" }],
  ],
  eye: [
    ["path", { d: "M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0" }],
    ["circle", { cx: 12, cy: 12, r: 3 }],
  ],
  "eye-off": [
    ["path", { d: "M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49" }],
    ["path", { d: "M14.084 14.158a3 3 0 0 1-4.242-4.242" }],
    ["path", { d: "M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143" }],
    ["path", { d: "m2 2 20 20" }],
  ],
};

/** @param {string} tag @param {Record<string, string | number | boolean>} attrs */
function svgEl(tag, attrs) {
  const el = document.createElementNS(SVG_NS, tag);
  for (const [name, value] of Object.entries(attrs)) el.setAttribute(name, String(value));
  return el;
}

/** @param {string} name @param {{ size?: number, className?: string }} [options] */
export function icon(name, { size = 20, className = "icon" } = {}) {
  const svg = svgEl("svg", {
    viewBox: "0 0 24 24",
    width: size,
    height: size,
    fill: "none",
    stroke: "currentColor",
    "stroke-width": 2,
    "stroke-linecap": "round",
    "stroke-linejoin": "round",
    "aria-hidden": "true",
    focusable: "false",
    class: className,
  });
  for (const [tag, attrs] of ICONS[name] ?? []) svg.append(svgEl(tag, attrs));
  return svg;
}

export function pinIcon({ size = 32, className = "map-pin__svg" } = {}) {
  const svg = svgEl("svg", {
    viewBox: "0 0 24 24",
    width: size,
    height: size,
    "aria-hidden": "true",
    focusable: "false",
    class: className,
  });
  svg.append(
    svgEl("path", {
      d: /** @type {{ d: string }} */ (ICONS["map-pin"][0][1]).d,
      fill: "currentColor",
      stroke: "#ffffff",
      "stroke-width": 1.5,
      "stroke-linejoin": "round",
    }),
    svgEl("circle", { cx: 12, cy: 10, r: 3, fill: "#ffffff" }),
  );
  return svg;
}
