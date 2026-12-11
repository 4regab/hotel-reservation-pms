// Refunds: two people deciding the same refund at once, and nobody approving their own request.
// Calls the real FolioService / FinanceService (src/billing/src/) from PHP CLI processes, one process per action, against the live
// billing database. Each trial makes one captured on-site payment of PHP 1,000.00 (so no payment-provider call) and deletes it at the end.
import { choice, expect, host, test, type Choice } from "@anomaly/tear/mbt";
import { act, USERS } from "./lib.ts";

type Who = "k1" | "m1" | "m2";
type Act = { op: "request"; who: Who; amount: number } | { op: "approve"; who: Who } | { op: "reject"; who: Who };
type Reply = { status?: number; code?: string; crash?: string };
interface Refund { amount: number; approval: string; status: string; requestedBy: string; approvedBy: string | null }
interface Snap { paymentMinor: number; refunds: Refund[]; completedEvents: number }
interface App { paymentId: string; reservationId: string }

const WHO: Record<string, string> = Object.fromEntries(Object.entries(USERS).map(([k, u]) => [u.accountId, k]));
const who = (id: string | null) => (id === null ? null : (WHO[id] ?? id));

async function firstRefundId(app: App): Promise<string | undefined> {
  return (await act<any>({ op: "refundObserve", paymentId: app.paymentId, reservationId: app.reservationId })).refunds[0]?.id;
}

async function apply(app: App, a: Act, refundId?: string, startAt?: number): Promise<Reply> {
  const base = { user: USERS[a.who], paymentId: app.paymentId, reservationId: app.reservationId, startAt };
  if (a.op !== "request" && !refundId) return { status: 0, code: "NO_REFUND_YET" };
  const r = await act<any>(a.op === "request" ? { ...base, op: "refundRequest", amount: a.amount } : { ...base, op: a.op === "approve" ? "refundApprove" : "refundReject", refundId });
  return { status: r.status, code: r.error?.code, crash: r.crash };
}

const refunds = host<App, Act, Reply, Snap>({
  open: async () => act<App>({ op: "refundSetup" }),
  async act(app, a) {
    return apply(app, a, a.op === "request" ? undefined : await firstRefundId(app));
  },
  // Two PHP processes released at the same millisecond (startAt): the database sees truly overlapping transactions.
  async round(app, actions) {
    const refundId = await firstRefundId(app);
    const startAt = Date.now() + 1200;   // wall clock only schedules the processes; it is not part of any action
    return Promise.all(actions.map((a) => apply(app, a, refundId, startAt)));
  },
  async observe(app) {
    const s = await act<any>({ op: "refundObserve", paymentId: app.paymentId, reservationId: app.reservationId });
    return {
      paymentMinor: Number(s.payment.amount),   // SQL BIGINT comes back as text; sums need numbers
      refunds: s.refunds.map((r: any) => ({ amount: Number(r.amount), approval: r.approval, status: r.status, requestedBy: who(r.requestedBy)!, approvedBy: who(r.approvedBy) })),
      completedEvents: s.completedEvents,
    };
  },
  close: (app) => act({ op: "refundTeardown", paymentId: app.paymentId, reservationId: app.reservationId }).then(() => undefined),
});

export default test<Act, {}, { refunds: typeof refunds }>({
  id: "refund-decisions",
  maxSteps: 8,
  concurrency: 2,
  hosts: { refunds },
  state: () => ({}),
  choices(w): Choice<Act>[] {
    const s = w.snapshots.refunds as Snap;
    const out: Choice<Act>[] = [];
    if (s.refunds.length === 0) {
      for (const who of ["k1", "m1"] as Who[]) out.push(choice<Act>({ op: "request", who, amount: 100000 }, 3), choice<Act>({ op: "request", who, amount: 40000 }));
      return out;
    }
    for (const who of ["m1", "m2"] as Who[]) out.push(choice<Act>({ op: "approve", who }, 3), choice<Act>({ op: "reject", who }, 2));
    out.push(choice<Act>({ op: "request", who: "k1", amount: 100000 }));
    return out;
  },
  act(w, a) {
    w.hosts.refunds.send(a);
  },
  check(w) {
    const s = w.snapshots.refunds as Snap;
    const live = s.refunds.filter((r) => r.status !== "REJECTED");
    expect(live.reduce((t, r) => t + r.amount, 0) <= s.paymentMinor, "refunds-never-exceed-the-payment").toEqual(true);
    // One RefundCompleted event per completed refund: not two when two managers approve at once, and none for a rejected one.
    expect(s.completedEvents === s.refunds.filter((r) => r.status === "COMPLETED").length, "each-refund-completes-once (RefundCompleted events)").toEqual(true);
    for (const r of s.refunds) {
      expect(r.status !== "COMPLETED" || r.approval === "APPROVED", "a completed refund was approved, not rejected").toEqual(true);
      expect(r.approvedBy !== null && r.approvedBy === r.requestedBy, "nobody-decides-their-own-request").toEqual(false);
    }
  },
});
