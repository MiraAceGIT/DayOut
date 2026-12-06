import { EventDetailController } from "../../controller/event/EventDetailController.js";
import { PlanningPickerController } from "../../controller/event/PlanningPickerController.js";
import { RoutePlannerController } from "../../controller/event/RoutePlannerController.js";
import { EventDetailView } from "../../view/event/EventDetailView.js";
import { PlanningPickerView } from "../../view/event/planningPicker/PlanningPickerView.js";
import { RoutePlannerView } from "../../view/event/RoutePlannerView.js";

/** @param {import("../../app/router.js").PageContext} page */
export function mountEvent({ root, signal, params }) {
  const ids = params.getAll("id");
  const view = new EventDetailView(root);
  const routePlanner = new RoutePlannerController({ view: new RoutePlannerView(root, view.miniMap) });
  const planningPicker = new PlanningPickerController({ view: new PlanningPickerView(root) });
  return new EventDetailController({ view, routePlanner, planningPicker })
    .start({ id: ids.length === 1 ? ids[0] : null, signal });
}
