// Booking: reservation state machine and nightly stock, with two actions at once.
// Calls the real BookingWorkflow (src/booking/src/BookingWorkflow.php) from PHP CLI processes, one process per action, against the live
// booking database and a private inactive room type "Tear Lab (test)" of capacity 2 (3 fresh far-future nights per trial).
// What must hold: stock counters equal what the reservations say, no night above capacity, allocation rows follow the status,
// statuses only move along the documented graph, and nothing crashes (no deadlock, no "cannot release").
import { assert, choice, expect, host, test, type Choice } from "@anomaly/tear/mbt";
import { act } from "./lib.ts";

type Op = "cancel" | "expire" | "expireNotDue" | "pay" | "noShow" | "checkIn" | "checkOut" | "guarantee";
type Act = { op: "hold"; qty: number; off: number; len: number; label?: string } | { op: Op; r: string };
type Reply = { status?: number; code?: string; crash?: string; expired?: boolean };
interface Res { id: string; status: string; qty: number; off: number; len: number; guarantee: string }
interface Night { d: string; capacity: number; blocked: number; held: number; confirmed: number; ota: number }
interface Snap { reservations: Res[]; nights: Night[]; allocations: { id: string; d: string; state: string }[]; violations: string[] }
interface App { typeId: string; start: string; end: string; next: number; ids: Record<string, string>; last: Record<string, string>; violations: string[] }

// The documented graph (src/shared/src/ReservationState.php MAP, the spec).
const NEXT: Record<string, string[]> = {
  HELD: ["CONFIRMED", "EXPIRED", "CANCELLED"],
  CONFIRMED: ["CHECKED_IN", "CANCELLED", "NO_SHOW"],
  CHECKED_IN: ["CHECKED_OUT"],
  EXPIRED: ["CONFIRMED"],
  CANCELLED: [],
  NO_SHOW: [],
  CHECKED_OUT: [],
};
function reachable(from: string): Set<string> {
  const seen = new Set([from]);
  const todo = [from];
  while (todo.length) for (const n of NEXT[todo.pop()!] ?? []) if (!seen.has(n)) (seen.add(n), todo.push(n));
  return seen;
}
const dayOffset = (start: string, d: string) => Math.round((Date.parse(d) - Date.parse(start)) / 86400000);

async function apply(app: App, a: Act): Promise<Reply> {
  if (a.op === "hold") {
    const addDays = (d: string, n: number) => new Date(Date.parse(d) + n * 86400000).toISOString().slice(0, 10);
    const r = await act<any>({ op: "hold", qty: a.qty, checkIn: addDays(app.start, a.off), checkOut: addDays(app.start, a.off + a.len) });
    if (r.id) app.ids[a.label!] = r.id;
    return { status: r.status, code: r.error?.code, crash: r.crash };
  }
  const id = app.ids[a.r];
  if (!id) return { status: 0, code: "NO_SUCH_RESERVATION" };
  const body: Record<string, unknown> =
    a.op === "checkIn" ? { op: "stay", to: "CHECKED_IN", id } : a.op === "checkOut" ? { op: "stay", to: "CHECKED_OUT", id } : { op: a.op, id };
  const r = await act<any>(body);
  return { status: r.status, code: r.error?.code, crash: r.crash, expired: r.expired };
}

const book = host<App, Act, Reply, Snap>({
  async open() {
    const s = await act<{ typeId: string; checkIn: string; checkOut: string }>({ op: "bookingSetup" });
    return { typeId: s.typeId, start: s.checkIn, end: s.checkOut, next: 0, ids: {}, last: {}, violations: [] };
  },
  // Removes the trial's data and the private room type itself, so it never stays on public pages (the catalog lists inactive types too).
  close: () => act({ op: "bookingPurge" }).then(() => undefined),
  act: (app, a) => apply(app, a.op === "hold" ? { ...a, label: "r" + app.next++ } : a),
  // Two actions in two PHP processes started in the same tick: the database sees truly overlapping transactions.
  async round(app, actions) {
    // Labels for new holds follow the position in the round, not the order the processes finish, so a replay names them the same.
    const labelled = actions.map((a) => (a.op === "hold" ? { ...a, label: "r" + app.next++ } : a));
    return Promise.all(labelled.map((a) => apply(app, a)));
  },
  async observe(app) {
    const s = await act<any>({ op: "bookingObserve", checkIn: app.start, checkOut: app.end });
    const byId = Object.fromEntries(Object.entries(app.ids).map(([label, id]) => [id, label]));
    const reservations: Res[] = [];
    for (const r of s.reservations) {
      const label = byId[r.id];
      if (!label) continue;
      reservations.push({ id: label, status: r.status, qty: r.quantity, off: dayOffset(app.start, r.ci), len: dayOffset(r.ci, r.co), guarantee: r.guarantee });
      const before = app.last[label];
      if (before !== undefined && !reachable(before).has(r.status)) app.violations.push(`${label}: ${before} -> ${r.status}`);
      app.last[label] = r.status;
    }
    reservations.sort((x, y) => Number(x.id.slice(1)) - Number(y.id.slice(1)));
    return {
      reservations,
      nights: s.nights.map((n: any) => ({ ...n, d: "n" + dayOffset(app.start, n.d) })),
      allocations: s.allocations.filter((x: any) => byId[x.id]).map((x: any) => ({ id: byId[x.id], d: "n" + dayOffset(app.start, x.d), state: x.state })),
      violations: [...app.violations],
    };
  },
});

export default test<Act, {}, { book: typeof book }>({
  id: "booking-state-and-stock",
  maxSteps: 12,
  concurrency: 2,
  hosts: { book },
  state: () => ({}),
  choices(w): Choice<Act>[] {
    const s = w.snapshots.book as Snap;
    const out: Choice<Act>[] = [];
    // Three small stays on a room type that has 2 rooms a night, so a night can be full.
    for (const [qty, off, len] of [[1, 0, 2], [1, 1, 2], [2, 0, 3], [2, 1, 1]]) out.push(choice<Act>({ op: "hold", qty, off, len }, 2));
    for (const r of s.reservations) {
      for (const op of ["cancel", "expire", "pay", "noShow", "checkIn", "checkOut", "guarantee"] as Op[]) out.push(choice<Act>({ op, r: r.id }));
      out.push(choice<Act>({ op: "expireNotDue", r: r.id }));
    }
    return out;
  },
  act(w, a) {
    w.hosts.book.send(a);
  },
  reply(w, sent, reply) {
    const r = reply as Reply;
    assert(!r.crash, "no-internal-error", `${JSON.stringify(sent.action)} crashed: ${r.crash}`);
    if (sent.action.op === "expireNotDue") assert(!r.expired, "fresh-hold-never-expired-early", "expire() released a hold whose 10 minutes were not up");
  },
  check(w) {
    const s = w.snapshots.book as Snap;
    expect(s.violations, "statuses-follow-the-documented-graph").toEqual([]);
    for (const n of s.nights) {
      const day = Number(n.d.slice(1));
      const covering = s.reservations.filter((r) => r.off <= day && day < r.off + r.len);
      const sum = (pred: (r: Res) => boolean) => covering.filter(pred).reduce((t, r) => t + r.qty, 0);
      expect(n.held, `night ${n.d}: held equals the HELD reservations`).toEqual(sum((r) => r.status === "HELD"));
      expect(n.confirmed, `night ${n.d}: confirmed equals the CONFIRMED / CHECKED_IN / CHECKED_OUT reservations`).toEqual(sum((r) => ["CONFIRMED", "CHECKED_IN", "CHECKED_OUT"].includes(r.status)));
      expect(n.held + n.confirmed + n.blocked + n.ota <= n.capacity, `night ${n.d}: never above capacity`).toEqual(true);
    }
    for (const r of s.reservations) {
      const want = r.status === "HELD" ? "HELD" : ["CONFIRMED", "CHECKED_IN", "CHECKED_OUT"].includes(r.status) ? "CONFIRMED" : "RELEASED";
      const mine = s.allocations.filter((a) => a.id === r.id);
      expect(mine.every((a) => a.state === want), `${r.id} (${r.status}): allocation rows are ${want}`).toEqual(true);
      expect(mine.length, `${r.id}: one allocation row per night`).toEqual(r.len);
    }
  },
});
