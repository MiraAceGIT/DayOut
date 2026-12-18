import { EmailChangeConfirmController } from "../../controller/profile/EmailChangeConfirmController.js";
import { EmailChangeConfirmView } from "../../view/profile/EmailChangeConfirmView.js";

/** @param {import("../../app/router.js").PageContext} page */
export function mountConfirmEmailChange({ root, signal }) {
  const tokens = new URLSearchParams(location.hash.slice(1)).getAll("token");
  history.replaceState(history.state, "", location.pathname + location.search);
  return new EmailChangeConfirmController({ view: new EmailChangeConfirmView(root) })
    .start({ token: tokens.length === 1 ? tokens[0] : null, signal });
}
