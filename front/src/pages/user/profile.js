import { ProfileController } from "../../controller/profile/ProfileController.js";
import { ProfileView } from "../../view/profile/ProfileView.js";

/** @param {import("../../app/router.js").PageContext} page */
export function mountProfile({ root, signal }) {
  return new ProfileController({ view: new ProfileView(root) }).start({ signal });
}
