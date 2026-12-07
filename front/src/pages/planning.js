import { PlanningController } from "../controller/planning/PlanningController.js";
import { PlanningView } from "../view/planning/PlanningView.js";

/** @param {import("../app/router.js").PageContext} page */
export function mountPlanning({ root, signal, params, setParam }) {
  return new PlanningController({ view: new PlanningView(root) })
    .start({ id: params.get("id"), signal, setParam });
}
