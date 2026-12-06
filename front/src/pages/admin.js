import { AdminDashboardController } from "../controller/admin/AdminDashboardController.js";
import { AdminUsersController } from "../controller/admin/AdminUsersController.js";
import { AdminDashboardView } from "../view/admin/AdminDashboardView.js";
import { AdminUsersView } from "../view/admin/AdminUsersView.js";
import { renderAdminNav } from "../view/admin/adminNav.js";

/** @param {import("../app/router.js").PageContext} page */
export function mountAdminDashboard({ root, signal }) {
  renderAdminNav(root, "/admin");
  return new AdminDashboardController({ view: new AdminDashboardView(root) }).start({ signal });
}

/** @param {import("../app/router.js").PageContext} page */
export function mountAdminUsers({ root, signal, params }) {
  renderAdminNav(root, "/admin/users");
  return new AdminUsersController({ view: new AdminUsersView(root), params }).start({ signal });
}
