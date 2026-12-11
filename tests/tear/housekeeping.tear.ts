// Housekeeping: a dirty room can always get back to READY, a cleaner never inspects their own task, and READY is only reached by inspection.
// Drives the real Room Operations HTTP API (port 8102) with one private room per trial (rooms named Z<hex>, deleted at trial end).
import { expect, host, test, type Choice, choice } from "@anomaly/tear/mbt";
import { act, USERS } from "./lib.ts";

type Who = "c1" | "c2";
type Act =
  | { op: "status"; who: Who; to: "DIRTY" | "CLEANING" | "OUT_OF_SERVICE" | "READY"; version: number }
  | { op: "clean"; who: Who; task: string }
  | { op: "inspect"; who: Who; task: string };
type Reply = { status: number; code?: string };
interface Task { id: string; status: string; assignee: string | null; inspectedBy: string | null }
interface Snap { room: { id: string; number: string; readiness: string; version: number }; tasks: Task[] }
interface App { roomId: string; ids: string[] }   // ids: task uuids by creation order, so replies and snapshots hold t0, t1 ... and replay the same

const hk = host<App, Act, Reply, Snap>({
  open: async () => ({ roomId: (await act<{ roomId: string }>({ op: "roomSetup" })).roomId, ids: [] }),
  async act(app, a) {
    const user = USERS[a.who];
    const r =
      a.op === "status"
        ? await act<any>({ op: "http", svc: "roomops", method: "PATCH", path: `/internal/rooms/${app.roomId}/status`, user, body: { status: a.to, expectedVersion: a.version } })
        : await act<any>({ op: "http", svc: "roomops", method: "POST", path: `/internal/cleaning-tasks/${app.ids[Number(a.task.slice(1))]}/${a.op}`, user, body: {} });
    return { status: r.status, code: r.body?.error?.code };
  },
  async observe(app) {
    const s = await act<{ room: any; tasks: any[] }>({ op: "roomObserve", roomId: app.roomId });
    for (const t of s.tasks) if (!app.ids.includes(t.id)) app.ids.push(t.id);
    const name = (id: string | null) => (id === null ? null : id.endsWith("c1") ? "c1" : id.endsWith("c2") ? "c2" : id);
    return {
      room: { id: "room", number: "Z", readiness: s.room.readiness, version: s.room.version },
      tasks: s.tasks.map((t) => ({ id: "t" + app.ids.indexOf(t.id), status: t.status, assignee: name(t.assignee), inspectedBy: name(t.inspectedBy) })),
    };
  },
  close: (app) => act({ op: "roomTeardown", roomId: app.roomId }).then(() => undefined),
});

export default test<Act, {}, { hk: typeof hk }>({
  id: "housekeeping",
  maxSteps: 10,
  hosts: { hk },
  state: () => ({}),
  choices(w): Choice<Act>[] {
    const s = w.snapshots.hk as Snap;
    const out: Choice<Act>[] = [];
    for (const who of ["c1", "c2"] as Who[]) {
      for (const to of ["CLEANING", "DIRTY", "OUT_OF_SERVICE"] as const) out.push(choice<Act>({ op: "status", who, to, version: s.room.version }));
      const live = s.tasks.find((t) => t.status === "IN_PROGRESS");
      if (live) out.push(choice<Act>({ op: "clean", who, task: live.id }, 2));
      const cleaned = s.tasks.find((t) => t.status === "CLEANED");
      if (cleaned) out.push(choice<Act>({ op: "inspect", who, task: cleaned.id }, 2));
    }
    return out;
  },
  act(w, a) {
    w.hosts.hk.send(a);
  },
  check(w) {
    const s = w.snapshots.hk as Snap;
    const liveCount = s.tasks.filter((t) => ["OPEN", "IN_PROGRESS", "CLEANED"].includes(t.status)).length;
    const live = liveCount > 0;
    expect(liveCount <= 1, "at-most-one-open-cleaning-task-per-room").toEqual(true);
    expect(s.room.readiness === "DIRTY" || s.room.readiness === "CLEANING" ? live : true, "room-can-always-get-back-to-ready").toEqual(true);
    for (const t of s.tasks) {
      if (t.inspectedBy !== null) expect(t.inspectedBy === t.assignee, "cleaner-never-inspects-own-task").toEqual(false);
    }
    // The room starts DIRTY, so READY means some task was inspected.
    expect(s.room.readiness !== "READY" || s.tasks.some((t) => t.status === "DONE" && t.inspectedBy !== null), "ready-only-after-inspection").toEqual(true);
  },
});
