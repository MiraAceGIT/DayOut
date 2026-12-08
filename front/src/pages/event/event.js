import { EventDetailController } from "../../controller/event/EventDetailController.js";
import { EventRegistrationController } from "../../controller/event/EventRegistrationController.js";
import { PlanningPickerController } from "../../controller/event/PlanningPickerController.js";
import { RoutePlannerController } from "../../controller/event/RoutePlannerController.js";
import { EventDetailView } from "../../view/event/EventDetailView.js";
import { EventRegistrationView } from "../../view/event/EventRegistrationView.js";
import { PlanningPickerView } from "../../view/event/planningPicker/PlanningPickerView.js";
import { RoutePlannerView } from "../../view/event/RoutePlannerView.js";

/** @param {import("../../app/router.js").PageContext} page */
export function mountEvent({ root, signal, params }) {
  const ids = params.getAll("id");
  const view = new EventDetailView(root);
  const routePlanner = new RoutePlannerController({ view: new RoutePlannerView(root, view.miniMap) });
  const planningPicker = new PlanningPickerController({ view: new PlanningPickerView(root) });
  const registration = new EventRegistrationController({ view: new EventRegistrationView(root) });
  return new EventDetailController({ view, routePlanner, planningPicker, registration })
    .start({ id: ids.length === 1 ? ids[0] : null, signal });
}
