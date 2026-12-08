import { MyRegistrationsController } from "../../controller/event/MyRegistrationsController.js";
import { MyRegistrationsView } from "../../view/event/MyRegistrationsView.js";

/** @param {import("../../app/router.js").PageContext} page */
export function mountMyRegistrations({ root, signal }) {
  return new MyRegistrationsController({ view: new MyRegistrationsView(root) }).start({ signal });
}
