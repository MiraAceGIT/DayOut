import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { problem } from "./fixtures.js";

globalThis.window = /** @type {Window & typeof globalThis} */ ({});
const { fetchAdminUsers, updateAdminUser } = await import("../src/model/admin/adminService.js");
const { AdminUsersController } = await import("../src/controller/admin/AdminUsersController.js");
const { adminErrorMessage, adminRefusal, usersRange } = await import("../src/view/admin/adminMessages.js");
const { ApiError } = await import("../src/core/api.js");
delete globalThis.window;

/** @type {import("../src/model/admin/adminService.js").AdminUser} */
const user = { id: "u1", firstName: "Léa", lastName: "Martin", email: "lea@isep.fr", schoolName: "ISEP",
  role: "participant", suspended: false, createdAt: "2026-01-03T00:00:00+00:00", reliabilityScore: 45, reliabilityLevel: "irregular" };
const page = { items: [user], limit: 20, offset: 0, hasMore: false, total: 1 };

function viewStub(answer = true) {
  return {
    isReady: true, shown: 0, error: "", questions: [],
    showFilters() {}, showSchools() {}, showLoading() { this.error = ""; }, endLoading() {},
    showUsers(_page, _params, handlers, selfId) { this.shown += 1; this.handlers = handlers; this.selfId = selfId; },
    async confirmRoleChange(u, role) { this.questions.push(`role:${role}`); return answer; },
    async confirmSuspend(u) { this.questions.push(`suspend:${u.suspended}`); return answer; },
    async confirmDelete(_u) { this.questions.push("delete"); return answer; },
    showActionError(error) { this.error = adminErrorMessage(error); },
    showError(message) { this.error = message; },
  };
}

function controller(view, overrides = {}) {
  const calls = [];
  const api = {
    fetchUsers: async () => page,
    fetchSchools: async () => [],
    updateUser: async (id, changes) => { calls.push(["update", id, changes]); return user; },
    deleteUser: async (id) => { calls.push(["delete", id]); },
    ...overrides,
  };
  return { calls, ctrl: new AdminUsersController({ view, params: new URLSearchParams("q=lea&role="), api, selfId: "me" }) };
}

describe("back-office : API utilisateurs", () => {
  it("envoie les filtres non vides et la taille de page", async (t) => {
    t.mock.method(globalThis, "fetch", async (url) => {
      const query = new URL(url).searchParams;
      assert.equal(new URL(url).pathname, "/v1/admin/users");
      assert.deepEqual([...query], [["limit", "20"], ["q", "lea"], ["offset", "20"]]);
      return Response.json({ data: page });
    });
    assert.deepEqual(await fetchAdminUsers(new URLSearchParams("q=+lea+&role=&schoolId=&offset=20&evil=1")), page);
  });

  it("refuse une reponse sans liste et propage les refus de l'API", async (t) => {
    const mock = t.mock.method(globalThis, "fetch", async () => Response.json({ data: {} }));
    await assert.rejects(fetchAdminUsers(new URLSearchParams()), TypeError);
    mock.mock.restore();
    t.mock.method(globalThis, "fetch", async () => problem(403, { code: "OWN_ACCOUNT", detail: "x" }));
    await assert.rejects(updateAdminUser("u1", { role: "admin" }), { status: 403, code: "OWN_ACCOUNT" });
  });
});

describe("back-office : actions sur un utilisateur", () => {
  it("demande confirmation, agit puis relit la liste", async () => {
    const view = viewStub();
    const { ctrl, calls } = controller(view);
    await ctrl.start();
    await view.handlers.onSuspend(user);
    await view.handlers.onRole(user, "creator");
    await view.handlers.onDelete(user);
    assert.deepEqual(calls, [["update", "u1", { suspended: true }], ["update", "u1", { role: "creator" }], ["delete", "u1"]]);
    assert.equal(view.questions.length, 3);
    assert.deepEqual(view.questions, ["suspend:false", "role:creator", "delete"]);
    assert.equal(view.shown, 4);
    assert.equal(view.selfId, "me", "la vue masque les actions sur le compte connecte");
  });

  it("n'agit pas sans confirmation, mais relit pour remettre le role affiche", async () => {
    const view = viewStub(false);
    const { ctrl, calls } = controller(view);
    await ctrl.start();
    await view.handlers.onRole(user, "admin");
    assert.deepEqual(calls, []);
    assert.equal(view.shown, 2);
  });

  it("affiche le refus de l'API en clair", async () => {
    const view = viewStub();
    const deleteUser = async () => { throw new ApiError("conflict", { status: 409, code: "CONFLICT" }); };
    const { ctrl } = controller(view, { deleteUser });
    await ctrl.start();
    await view.handlers.onDelete(user);
    assert.equal(view.error, adminRefusal("CONFLICT"));
  });
});

describe("back-office : messages", () => {
  it("decrit la page et ignore les codes inconnus", () => {
    assert.equal(usersRange(20, 5, 25), "21–25 sur 25 utilisateurs");
    assert.equal(usersRange(0, 0, 0), "Aucun utilisateur ne correspond.");
    assert.equal(adminRefusal("SOMETHING_ELSE"), null);
    assert.equal(adminRefusal(undefined), null);
  });
});
