import { ProfileController } from "../../controller/profile/ProfileController.js";
import { fetchMyReliability } from "../../model/reliability/reliabilityService.js";
import { ProfileView } from "../../view/profile/ProfileView.js";
import { renderProfileSections } from "../../view/profile/profileSections.js";

/** @param {import("../../app/router.js").PageContext} page */
export function mountProfile({ root, signal, params, setParam }) {
  renderProfileSections(root, { initial: params.get("section"), onChange: (id) => setParam("section", id) }, signal);
  return new ProfileController({ view: new ProfileView(root), loadReliability: fetchMyReliability }).start({ signal });
}
