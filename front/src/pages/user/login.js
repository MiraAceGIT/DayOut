import { LoginController } from "../../controller/user/LoginController.js";
import { LoginView } from "../../view/user/LoginView.js";

/** @param {import("../../app/router.js").PageContext} page */
export function mountLogin({ root, signal, params }) {
  return new LoginController({ view: new LoginView(root), next: params.get("next") }).start({ signal });
}
