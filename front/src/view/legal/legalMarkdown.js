import { h } from "../../shared/dom.js";
import { parseMarkdown } from "../../shared/markdown.js";

/** @typedef {import("../../shared/markdown.js").Inline} Inline */

/** @param {Inline[]} inlines @returns {Array<Node|string>} */
function inline(inlines) {
  return inlines.map((node) => {
    if (node.type === "text") return node.text;
    if (node.type === "break") return h("br");
    if (node.type === "link") return h("a", { href: node.href, target: "_blank", rel: "noopener noreferrer" }, inline(node.children));
    return h(node.type, {}, inline(node.children));
  });
}

/**
 * Texte -> elements DOM construits par h() : aucun HTML de la saisie n'est interprete.
 * @param {string} markdown
 * @returns {HTMLElement[]}
 */
export function renderMarkdown(markdown) {
  return parseMarkdown(markdown).map((block) => {
    if (block.type === "heading") return h(`h${block.level}`, {}, inline(block.children));
    if (block.type === "paragraph") return h("p", {}, inline(block.children));
    const items = block.items.map((item) => h("li", {}, inline(item)));
    // `3. Responsabilite` garde son numero : une liste numerotee commence ou l'auteur l'a commencee.
    return block.ordered ? h("ol", { start: block.start === 1 ? null : block.start }, items) : h("ul", {}, items);
  });
}
