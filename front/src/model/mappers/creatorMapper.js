/** @typedef {import("../dto/creatorDto.js").CreatorDto} CreatorDto */

/** @param {CreatorDto} dto */
export function toCreator(dto) {
  return {
    id: dto.id,
    displayName: dto.displayName,
    description: dto.description,
    avatarUrl: dto.avatarUrl,
    schoolName: dto.schoolName,
  };
}

/** @param {ReturnType<typeof toCreator>} creator @returns {CreatorDto} */
export function toCreatorDto(creator) {
  return {
    id: creator.id,
    displayName: creator.displayName,
    description: creator.description,
    avatarUrl: creator.avatarUrl,
    schoolName: creator.schoolName,
  };
}
