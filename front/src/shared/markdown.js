// Markdown des pages legales : titres, paragraphes, listes, gras, italique, liens http(s), retours a la ligne.
// Le resultat est un arbre de texte, jamais du HTML : un <script> saisi reste du texte affiche tel quel.

/**
 * @typedef {{ type: "text", text: string }
 *   | { type: "break" }
 *   | { type: "strong" | "em", children: Inline[] }
 *   | { type: "link", href: string, children: Inline[] }} Inline
 */

/**
 * @typedef {{ type: "heading", level: 2 | 3 | 4, children: Inline[] }
 *   | { type: "paragraph", children: Inline[] }
 *   | { type: "list", ordered: false, items: Inline[][] }
 *   | { type: "list", ordered: true, start: number, items: Inline[][] }} Block
 */

const HEADING = /^(#{1,6})\s+(.*)$/;
const BULLET = /^[*-]\s+(.*)$/;
const NUMBERED = /^(\d{1,9})[.)]\s+(.*)$/;
// Seuls les liens absolus http(s) restent cliquables : `javascript:`, `data:` ou un chemin deviennent du texte.
const SAFE_HREF = /^https?:\/\/[^\s]+$/i;
// Bornes de recherche d'une fermeture : un texte plein de marques non fermees ne rescanne pas jusqu'a la fin pour
// chacune (l'apercu se recalcule a chaque frappe). Un lien (texte + adresse) tient en 2000 caracteres, un passage
// en gras ou en italique en 500 ; au-dela, la marque reste du texte.
const MAX_LINK = 2000;
const MAX_EMPHASIS = 500;

/**
 * Le h1 de la page est son titre : `#` donne un h2, `##` un h3, au-dela un h4.
 * Un retour a la ligne dans un paragraphe est garde (adresses) ; une ligne en retrait prolonge l'element de liste.
 * @param {string} source
 * @returns {Block[]}
 */
export function parseMarkdown(source) {
  /** @type {Block[]} */
  const blocks = [];
  /** @type {string[]} */
  let paragraph = [];
  /** @type {{ ordered: boolean, start: number, items: string[][] } | null} */
  let list = null;

  const closeParagraph = () => {
    if (paragraph.length) blocks.push({ type: "paragraph", children: parseInline(paragraph.join("\n")) });
    paragraph = [];
  };
  const closeList = () => {
    if (list) {
      const items = list.items.map((lines) => parseInline(lines.join("\n")));
      blocks.push(list.ordered ? { type: "list", ordered: true, start: list.start, items } : { type: "list", ordered: false, items });
    }
    list = null;
  };

  for (const rawLine of String(source ?? "").replace(/\r\n?/g, "\n").split("\n")) {
    const line = rawLine.trim();
    const heading = line.match(HEADING);
    const numbered = line.match(NUMBERED);
    const bullet = numbered ? null : line.match(BULLET);

    if (!line) {
      closeParagraph();
      closeList();
    } else if (heading) {
      closeParagraph();
      closeList();
      const level = /** @type {2 | 3 | 4} */ (Math.min(heading[1].length + 1, 4));
      blocks.push({ type: "heading", level, children: parseInline(heading[2]) });
    } else if (numbered || bullet) {
      closeParagraph();
      const ordered = Boolean(numbered);
      if (list && list.ordered !== ordered) closeList();
      list ??= { ordered, start: numbered ? Number(numbered[1]) : 1, items: [] };
      list.items.push([numbered ? numbered[2] : /** @type {RegExpMatchArray} */ (bullet)[1]]);
    } else if (list && /^\s/.test(rawLine)) {
      /** @type {string[]} */ (list.items.at(-1)).push(line);
    } else {
      closeList();
      paragraph.push(line);
    }
  }
  closeParagraph();
  closeList();
  return blocks;
}

/**
 * `**gras**`, `*italique*`, `[texte](https://...)`, retour a la ligne ; une marque non fermee reste du texte.
 * Une marque doit toucher le texte (`5 * 3 * 2` reste tel quel) ; un lien se lit avant le gras et l'italique.
 * @param {string} text
 * @returns {Inline[]}
 */
export function parseInline(text) {
  const scan = new InlineScanner(text);
  /** @type {Inline[]} */
  const out = [];
  let buffer = "";
  const flush = () => {
    if (buffer) out.push({ type: "text", text: buffer });
    buffer = "";
  };

  for (let i = 0; i < text.length;) {
    if (text[i] === "\n") {
      flush();
      out.push({ type: "break" });
      i++;
      continue;
    }
    const link = scan.linkAt(i);
    if (link) {
      flush();
      const children = parseInline(link.label);
      if (SAFE_HREF.test(link.href)) out.push({ type: "link", href: link.href, children });
      else out.push(...children);
      i = link.end + 1;
      continue;
    }
    const marker = text.startsWith("**", i) ? "**" : text[i] === "*" ? "*" : "";
    const end = marker ? scan.closingMarker(i, marker) : -1;
    if (end !== -1) {
      flush();
      out.push({ type: marker === "**" ? "strong" : "em", children: parseInline(text.slice(i + marker.length, end)) });
      i = end + marker.length;
      continue;
    }
    buffer += marker || text[i];
    i += marker.length || 1;
  }
  flush();
  return out;
}

/** Recherches de fermeture sur un texte, chaque lien et chaque gras n'etant cherche qu'une fois par position. */
class InlineScanner {
  /** @param {string} text */
  constructor(text) {
    this.text = text;
    /** @type {Map<number, { label: string, href: string, end: number } | null>} */
    this.links = new Map();
    /** @type {Map<number, number>} */
    this.bolds = new Map();
  }

  /**
   * `[texte](cible)` qui commence en `start` : crochets et parentheses internes equilibres. null si ce n'est pas un lien.
   * @param {number} start
   * @returns {{ label: string, href: string, end: number } | null}
   */
  linkAt(start) {
    const { text } = this;
    if (text[start] !== "[") return null;
    if (!this.links.has(start)) {
      const close = closing(text, start + 1, "[", "]", start + MAX_LINK);
      const end = close > start + 1 && text[close + 1] === "(" ? closing(text, close + 2, "(", ")", start + MAX_LINK) : -1;
      this.links.set(start, end === -1 ? null : { label: text.slice(start + 1, close), href: text.slice(close + 2, end).trim(), end });
    }
    return /** @type {{ label: string, href: string, end: number } | null} */ (this.links.get(start));
  }

  /**
   * Fin de `*italique*` ou `**gras**` ouvert en `start`, -1 sinon. L'ouverture est suivie d'un caractere visible et la
   * fermeture en suit un : `5 * 3` n'ouvre rien, `(*) note (*)` non plus. Les liens et le gras interne sont sautes.
   * @param {number} start @param {"*" | "**"} marker
   * @returns {number}
   */
  closingMarker(start, marker) {
    if (marker === "**" && this.bolds.has(start)) return /** @type {number} */ (this.bolds.get(start));
    const { text } = this;
    let found = -1;
    const first = text[start + marker.length];
    if (first !== undefined && !/\s/.test(first) && first !== ")" && first !== "*") {
      for (let j = start + marker.length, stop = Math.min(text.length, start + MAX_EMPHASIS); j < stop;) {
        const link = this.linkAt(j);
        if (link) {
          j = link.end + 1;
          continue;
        }
        if (marker === "*" && text.startsWith("**", j)) {
          const bold = this.closingMarker(j, "**");
          j = bold === -1 ? j + 2 : bold + 2;
          continue;
        }
        // `***` ferme le gras sur ses deux derniers astérisques : `**gras *italique***`.
        if (text.startsWith(marker, j) && !/\s/.test(text[j - 1]) && text[j - 1] !== "(" && text[j + marker.length] !== "*") {
          found = j;
          break;
        }
        j++;
      }
    }
    if (marker === "**") this.bolds.set(start, found);
    return found;
  }
}

/**
 * Position du caractere qui ferme le groupe ouvert juste avant `from`, en sautant les paires internes ; -1 si absent
 * avant `limit`.
 * @param {string} text @param {number} from @param {string} open @param {string} close @param {number} limit
 */
function closing(text, from, open, close, limit) {
  let depth = 0;
  for (let i = from, stop = Math.min(text.length, limit); i < stop; i++) {
    if (text[i] === open) depth++;
    else if (text[i] === close && depth-- === 0) return i;
  }
  return -1;
}
