// Icones Lucide via createElementNS : h() cree des elements HTML, pas SVG.
const SVG_NS = "http://www.w3.org/2000/svg";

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

function svgEl(tag, attrs) {
  const el = document.createElementNS(SVG_NS, tag);
  for (const [name, value] of Object.entries(attrs)) el.setAttribute(name, String(value));
  return el;
}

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
