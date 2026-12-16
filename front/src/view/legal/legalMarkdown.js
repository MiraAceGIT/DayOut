import { h } from "../../shared/dom.js";

// Rendu Markdown minimal des pages legales (# titre, ## sous-titre, - liste, **gras**), sans innerHTML :
// partage par la page publique et l'apercu du back-office, qui affichent donc exactement la meme chose.

/**
 * Découpe une ligne pour transformer `**gras**` en `<strong>` sans innerHTML.
 * @param {string} text
 * @returns {(string | HTMLElement)[]}
 */
function renderInline(text) {
  const parts = text.split(/(\*\*[^*]+\*\*)/g);
  return parts
    .filter((part) => part.length > 0)
    .map((part) => {
      if (part.startsWith("**") && part.endsWith("**") && part.length > 4) {
        return h("strong", {}, part.slice(2, -2));
      }
      return part;
    });
}

/**
 * @param {string} markdown
 * @returns {HTMLElement[]}
 */
export function renderMarkdownBlocks(markdown) {
  const lines = String(markdown || "").split(/\r?\n/);
  /** @type {HTMLElement[]} */
  const blocks = [];
  /** @type {string[]} */
  let listItems = [];

  const flushList = () => {
    if (listItems.length > 0) {
      blocks.push(
        h("ul", { class: "legal-page__list" },
          listItems.map((itemText) => h("li", {}, ...renderInline(itemText))),
        ),
      );
      listItems = [];
    }
  };

  for (const rawLine of lines) {
    const line = rawLine.trim();
    if (!line) {
      flushList();
      continue;
    }
    if (line.startsWith("## ")) {
      flushList();
      blocks.push(h("h2", { class: "legal-page__subheading" }, ...renderInline(line.slice(3).trim())));
    } else if (line.startsWith("# ")) {
      flushList();
      blocks.push(h("h1", { class: "legal-page__heading" }, ...renderInline(line.slice(2).trim())));
    } else if (line.startsWith("- ")) {
      listItems.push(line.slice(2).trim());
    } else {
      flushList();
      blocks.push(h("p", { class: "legal-page__paragraph" }, ...renderInline(line)));
    }
  }
  flushList();

  return blocks;
}
