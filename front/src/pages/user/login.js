import { LoginController } from "../../controller/user/LoginController.js";
import { fetchMyReliability } from "../../model/reliability/reliabilityService.js";
import { rememberSuspension } from "../../model/reliability/suspensionNotice.js";
import { LoginView } from "../../view/user/LoginView.js";

/** @param {import("../../app/router.js").PageContext} page */
export function mountLogin({ root, signal, params }) {
  return new LoginController({
    view: new LoginView(root), next: params.get("next"),
    loadReliability: () => fetchMyReliability(),
    rememberSuspension: (until) => rememberSuspension(until),
  }).start({ signal });
}
