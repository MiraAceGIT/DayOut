/** Pages modifiables dans le back-office (SCRUM-80 CGU, SCRUM-48 mentions legales) : une seule page d'edition. */
export const EDITABLE_LEGAL_PAGES = [
  { slug: "cgu", label: "CGU", publicPath: "/cgu" },
  { slug: "mentions-legales", label: "Mentions légales", publicPath: "/legal-notice" },
];

/** Memes bornes que le back (LegalUpdateDto), comptees en caracteres. */
export const LEGAL_LIMITS = { title: 160, content: 100000 };

/** Blanc Unicode (espace insecable, espaces fines, BOM, zero-width) : refuse comme le back. */
const BLANK = /^[\s\p{Z}\u200B-\u200D\u2060\uFEFF]*$/u;

/** @param {string | null} slug @returns {string} slug modifiable, CGU par defaut */
export function editableLegalSlug(slug) {
  return EDITABLE_LEGAL_PAGES.some((page) => page.slug === slug) ? /** @type {string} */ (slug) : EDITABLE_LEGAL_PAGES[0].slug;
}

/**
 * @param {{ title: string, content: string }} values
 * @returns {Record<string, string>} message par champ, vide si tout est valide
 */
export function validateLegalUpdate(values) {
  /** @type {Record<string, string>} */
  const errors = {};
  for (const field of /** @type {const} */ (["title", "content"])) {
    const value = values[field];
    if (BLANK.test(value)) errors[field] = "Ce champ est obligatoire.";
    else if ([...value].length > LEGAL_LIMITS[field]) errors[field] = `${LEGAL_LIMITS[field].toLocaleString("fr-FR")} caractères maximum.`;
  }
  return errors;
}
