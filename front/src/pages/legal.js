import { LegalEditController } from "../controller/legal/LegalEditController.js";
import { toLegalType } from "../model/domain/legalPage.js";
import { LegalEditView } from "../view/legal/LegalEditView.js";

/** `/admin-legal?type=mentions` ; un type absent ou inconnu ouvre les CGU. @param {import("../app/router.js").PageContext} page */
export function mountLegalAdmin({ root, signal, params, setParam }) {
  const type = toLegalType(params.get("type")) ?? "cgu";
  if (params.get("type") !== type) setParam("type", type);
  return new LegalEditController({ view: new LegalEditView(root) }).start({ signal, type });
}
