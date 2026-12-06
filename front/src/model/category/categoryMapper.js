/** @typedef {import("./categoryDto.js").CategoryDto} CategoryDto */

/** @param {Partial<CategoryDto> | null | undefined} dto @returns {import("../event/event.js").Category} */
export function toCategory(dto) {
  const slug = String(dto?.slug ?? "");
  return {
    slug,
    label: String(dto?.label ?? slug),
  };
}

/** @param {import("../event/event.js").Category} category @returns {CategoryDto} */
export function toCategoryDto(category) {
  return { slug: category.slug, label: category.label };
}
