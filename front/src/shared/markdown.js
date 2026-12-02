// Markdown des pages legales : titres, paragraphes, listes, gras, italique, liens http(s).
// Le resultat est un arbre de texte, jamais du HTML : un <script> saisi reste du texte affiche tel quel.

/**
 * @typedef {{ type: "text", text: string }
 *   | { type: "strong" | "em", children: Inline[] }
 *   | { type: "link", href: string, children: Inline[] }} Inline
 */

/**
 * @typedef {{ type: "heading", level: 2 | 3 | 4, children: Inline[] }
 *   | { type: "paragraph", children: Inline[] }
 *   | { type: "list", ordered: boolean, items: Inline[][] }} Block
 */

const HEADING = /^(#{1,6})\s+(.*)$/;
const BULLET = /^[*-]\s+(.*)$/;
const NUMBERED = /^\d+[.)]\s+(.*)$/;
// Seuls les liens absolus http(s) restent cliquables : `javascript:`, `data:` ou un chemin deviennent du texte.
const SAFE_HREF = /^https?:\/\/[^\s]+$/i;

/**
 * Le h1 de la page est son titre : `#` donne un h2, `##` un h3, au-dela un h4.
 * @param {string} source
 * @returns {Block[]}
 */
export function parseMarkdown(source) {
  /** @type {Block[]} */
  const blocks = [];
  /** @type {string[]} */
  let paragraph = [];
  /** @type {{ type: "list", ordered: boolean, items: Inline[][] } | null} */
  let list = null;

  const closeParagraph = () => {
    if (paragraph.length) blocks.push({ type: "paragraph", children: parseInline(paragraph.join(" ")) });
    paragraph = [];
  };
  const closeList = () => {
    if (list) blocks.push(list);
    list = null;
  };

  for (const rawLine of String(source ?? "").replace(/\r\n?/g, "\n").split("\n")) {
    const line = rawLine.trim();
    const heading = line.match(HEADING);
    const item = line.match(BULLET) ?? line.match(NUMBERED);

    if (!line) {
      closeParagraph();
      closeList();
    } else if (heading) {
      closeParagraph();
      closeList();
      const level = /** @type {2 | 3 | 4} */ (Math.min(heading[1].length + 1, 4));
      blocks.push({ type: "heading", level, children: parseInline(heading[2]) });
    } else if (item) {
      closeParagraph();
      const ordered = NUMBERED.test(line);
      if (list && list.ordered !== ordered) closeList();
      list ??= { type: "list", ordered, items: [] };
      list.items.push(parseInline(item[1]));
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
 * `**gras**`, `*italique*`, `[texte](https://...)` ; une marque non fermee reste du texte.
 * @param {string} text
 * @returns {Inline[]}
 */
export function parseInline(text) {
  /** @type {Inline[]} */
  const out = [];
  let buffer = "";
  const flush = () => {
    if (buffer) out.push({ type: "text", text: buffer });
    buffer = "";
  };

  for (let i = 0; i < text.length;) {
    if (text.startsWith("**", i)) {
      const end = text.indexOf("**", i + 2);
      if (end > i + 2) {
        flush();
        out.push({ type: "strong", children: parseInline(text.slice(i + 2, end)) });
        i = end + 2;
        continue;
      }
    } else if (text[i] === "*") {
      const end = text.indexOf("*", i + 1);
      if (end > i + 1 && text[end + 1] !== "*") {
        flush();
        out.push({ type: "em", children: parseInline(text.slice(i + 1, end)) });
        i = end + 1;
        continue;
      }
    } else if (text[i] === "[") {
      // Le `]` de ce crochet, pas un `](` plus loin : `[a compléter], voir [site](...)` garde son premier crochet.
      const close = text.indexOf("]", i + 1);
      const end = close === -1 || text[close + 1] !== "(" ? -1 : closingParen(text, close + 2);
      if (close > i + 1 && end !== -1) {
        flush();
        const href = text.slice(close + 2, end).trim();
        const children = parseInline(text.slice(i + 1, close));
        if (SAFE_HREF.test(href)) out.push({ type: "link", href, children });
        else out.push(...children);
        i = end + 1;
        continue;
      }
    }
    buffer += text[i];
    i++;
  }
  flush();
  return out;
}

/**
 * Parenthese qui ferme la cible d'un lien, en sautant les paires internes (`(1)`) ; -1 si absente.
 * @param {string} text @param {number} start
 */
function closingParen(text, start) {
  let depth = 0;
  for (let i = start; i < text.length; i++) {
    if (text[i] === "(") depth++;
    else if (text[i] === ")" && depth-- === 0) return i;
  }
  return -1;
}
