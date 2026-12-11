// Money: a guest's payments and refunds for one booking, through the real Billing HTTP API, the provider webhook route and both outboxes.
// Each trial books 2 nights of "Standard" on 2031-01-01 (far-future, away from the e2e dates), and deletes everything it made at the end.
// Events for Portal and Room Operations are marked delivered at once (no reports, e-mails or arrivals); Billing <-> Booking events are delivered for real.
// What must hold after every step: money in minus refunds filed is never more than the booking is worth, and a cancelled
// paid booking always has a refund filed for everything paid.
import { choice, expect, host, test, type Choice } from "@anomaly/tear/mbt";
import { act, USERS } from "./lib.ts";

type Act =
  | { op: "hold" }
  | { op: "checkout" }
  | { op: "pay"; session: number }
  | { op: "cancel" }
  | { op: "expire" }
  | { op: "refund"; kind: "request" | "approve" | "reject"; who: "k1" | "m1" | "m2"; amount?: number };
type Reply = { status?: number; code?: string; crash?: string };
interface Snap {
  booking: { status: string; quote: number } | null;
  sessions: number;
  payments: { amount: number; status: string }[];
  refunds: { amount: number; approval: string; status: string; reason: string }[];
}
interface App { ids: string[]; sessions: string[]; payments: string[]; refundIds: string[] }

const money = host<App, Act, Reply, Snap>({
  open: async () => ({ ids: [], sessions: [], payments: [], refundIds: [] }),
  async act(app, a) {
    const rid = app.ids[0];
    let r: any = { status: 0, code: "NOT_APPLICABLE" };
    if (a.op === "hold") {
      if (rid) return r;
      r = await act<any>({ op: "moneyHold", checkIn: "2031-01-01", checkOut: "2031-01-03" });
      if (r.id) app.ids.push(r.id);
    } else if (!rid) {
      return r;
    } else if (a.op === "checkout") {
      r = await act<any>({ op: "moneyCheckout", id: rid });
      if (r.sessionId) app.sessions.push(r.sessionId);
    } else if (a.op === "pay") {
      if (!app.sessions[a.session]) return r;
      r = await act<any>({ op: "moneyPay", sessionId: app.sessions[a.session], key: `${rid}-${a.session}` });
    } else if (a.op === "cancel") r = await act<any>({ op: "moneyCancel", id: rid });
    else if (a.op === "expire") r = await act<any>({ op: "moneyExpire", id: rid });
    else {
      const s = await act<any>({ op: "moneyObserve", ids: [rid] });
      const pay = s.payments.find((p: any) => p.status === "CAPTURED");
      // A manager may reject a refund the system filed (a cancellation, a late or a double payment). That is a recorded decision to keep the money,
      // not a fault, so the model rejects only manual refunds. Approvals go to the first refund still waiting, else the first one.
      const ref = a.kind === "reject" ? s.refunds.find((x: any) => x.reason === "MANUAL" && x.status === "REQUESTED") : (s.refunds.find((x: any) => x.status === "REQUESTED") ?? s.refunds[0]);
      if (a.kind === "request" ? !pay : !ref) return r;
      r = await act<any>({ op: "moneyRefund", kind: a.kind, user: USERS[a.who], reservationId: rid, paymentId: pay?.id, refundId: ref?.id, amount: a.amount });
    }
    await act({ op: "drain", ids: app.ids });   // Billing <-> Booking events settle before the next step, like the job loop would do
    return { status: r.status, code: r.code ?? r.error?.code, crash: r.crash };
  },
  async observe(app) {
    if (!app.ids.length) return { booking: null, sessions: 0, payments: [], refunds: [] };
    const s = await act<any>({ op: "moneyObserve", ids: app.ids });
    const b = s.reservations[0];
    return {
      booking: b ? { status: b.status, quote: Number(b.quote) } : null,   // SQL BIGINT comes back as text; sums need numbers
      sessions: app.sessions.length,
      payments: s.payments.map((p: any) => ({ amount: Number(p.amount), status: p.status })),
      refunds: s.refunds.map((r: any) => ({ amount: Number(r.amount), approval: r.approval, status: r.status, reason: r.reason })),
    };
  },
  close: (app) => act({ op: "moneyPurge", ids: app.ids }).then(() => undefined),
});

export default test<Act, {}, { money: typeof money }>({
  id: "money-flow",
  maxSteps: 8,
  hosts: { money },
  state: () => ({}),
  choices(w): Choice<Act>[] {
    const s = w.snapshots.money as Snap;
    if (!s.booking) return [choice<Act>({ op: "hold" })];
    const out: Choice<Act>[] = [choice<Act>({ op: "checkout" }, 2), choice<Act>({ op: "cancel" }), choice<Act>({ op: "expire" })];
    for (let i = 0; i < s.sessions; i++) out.push(choice<Act>({ op: "pay", session: i }, 3));
    out.push(choice<Act>({ op: "refund", kind: "request", who: "k1", amount: 40000 }));
    out.push(choice<Act>({ op: "refund", kind: "reject", who: "m1" }), choice<Act>({ op: "refund", kind: "approve", who: "m2" }));
    return out;
  },
  act(w, a) {
    w.hosts.money.send(a);
  },
  reply(w, sent, reply) {
    const r = reply as Reply;
    expect(r.crash, "no-internal-error").toEqual(undefined);
  },
  check(w) {
    const s = w.snapshots.money as Snap;
    if (!s.booking) return;
    const captured = s.payments.filter((p) => p.status === "CAPTURED").reduce((t, p) => t + p.amount, 0);
    const filed = s.refunds.filter((r) => r.status !== "REJECTED").reduce((t, r) => t + r.amount, 0);
    const keeps = ["CONFIRMED", "CHECKED_IN", "CHECKED_OUT"].includes(s.booking.status) ? s.booking.quote : 0;
    expect(captured - filed <= keeps, "money-kept-never-exceeds-what-the-booking-is-worth").toEqual(true);
    expect(filed <= captured, "refunds-never-exceed-what-was-paid").toEqual(true);
    if (s.booking.status === "CANCELLED" && captured > 0) expect(filed >= captured, "a-cancelled-paid-booking-has-a-refund-filed-for-all-of-it").toEqual(true);
  },
});
