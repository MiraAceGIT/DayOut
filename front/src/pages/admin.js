import { AdminDashboardController } from "../controller/admin/AdminDashboardController.js";
import { AdminFaqController } from "../controller/admin/AdminFaqController.js";
import { AdminFaqView } from "../view/admin/AdminFaqView.js";
import { AdminLegalController } from "../controller/admin/AdminLegalController.js";
import { AdminLegalView } from "../view/admin/AdminLegalView.js";
import { AdminUsersController } from "../controller/admin/AdminUsersController.js";
import { AdminDashboardView } from "../view/admin/AdminDashboardView.js";
import { AdminUsersView } from "../view/admin/AdminUsersView.js";
import { renderAdminNav } from "../view/admin/adminNav.js";
import { AdminContactMessageController } from "../controller/admin/AdminContactMessageController.js";
import { AdminContactMessagesController } from "../controller/admin/AdminContactMessagesController.js";
import { AdminContactMessageView } from "../view/admin/AdminContactMessageView.js";
import { AdminContactMessagesView } from "../view/admin/AdminContactMessagesView.js";

/** @param {import("../app/router.js").PageContext} page */
export function mountAdminDashboard({ root, signal }) {
  renderAdminNav(root, "/admin");
  return new AdminDashboardController({ view: new AdminDashboardView(root) }).start({ signal });
}

/** @param {import("../app/router.js").PageContext} page */
export function mountAdminFaq({ root, signal }) {
  renderAdminNav(root, "/admin/faq");
  return new AdminFaqController({ view: new AdminFaqView(root) }).start({ signal });
}

/** @param {import("../app/router.js").PageContext} page */
export function mountAdminLegal({ root, signal, params }) {
  renderAdminNav(root, "/admin/legal");
  return new AdminLegalController({ view: new AdminLegalView(root), params }).start({ signal });
}

/** @param {import("../app/router.js").PageContext} page */
export function mountAdminUsers({ root, signal, params }) {
  renderAdminNav(root, "/admin/users");
  return new AdminUsersController({ view: new AdminUsersView(root), params }).start({ signal });
}

/** @param {import("../app/router.js").PageContext} page */
export function mountAdminContactMessages({ root, signal, params }) {
  renderAdminNav(root, "/admin/contact-messages");
  return new AdminContactMessagesController({ view: new AdminContactMessagesView(root), params }).start({ signal });
}

/** @param {import("../app/router.js").PageContext} page */
export function mountAdminContactMessage({ root, signal, params }) {
  renderAdminNav(root, "/admin/contact-messages");
  const ids = params.getAll("id");
  return new AdminContactMessageController({ view: new AdminContactMessageView(root), id: ids.length === 1 ? ids[0] : null })
    .start({ signal });
}
