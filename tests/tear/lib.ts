// Shared helper for the Tear models: run one action in its own PHP process (tests/tear/act.php) and parse its JSON reply.
import { execFile } from "node:child_process";
import { join } from "node:path";

const here = import.meta.dir;
const ACT = join(here, "act.php");
const root = join(here, "..", "..");

// The same demo settings as scripts/dev-env.ps1, filled in only when the shell did not already dot-source it.
const env: Record<string, string> = { ...(process.env as Record<string, string>) };
function def(k: string, v: string) {
  if (env[k] === undefined || env[k] === "") env[k] = v;
}
def("DB_ADMIN_HOST", "127.0.0.1");
def("DB_ADMIN_PORT", "1433");
if (env.DB_ADMIN_USER === undefined) {
  env.DB_ADMIN_USER = "";
  env.DB_ADMIN_PASS = "";
}
for (const s of ["booking", "roomops", "billing", "portal"]) {
  const S = s.toUpperCase();
  def(`${S}_DB_HOST`, "127.0.0.1");
  def(`${S}_DB_PORT`, env.DB_ADMIN_PORT);
  def(`${S}_DB_NAME`, `${s}_db`);
  def(`${S}_DB_USER`, `${s}_app`);
  def(`${S}_DB_PASS`, `dev-${s}-pass`);
}
for (const f of ["portal", "booking", "roomops", "billing"])
  for (const t of ["portal", "booking", "roomops", "billing"])
    if (f !== t) def(`TOKEN_${f.toUpperCase()}_TO_${t.toUpperCase()}`, `dev-pair-${f}-${t}`);
def("QUOTE_SECRET", "dev-quote-secret");
def("PAYMONGO_WEBHOOK_SECRET", "dev-webhook-secret");
def("PAYMONGO_MODE", "mock");
def("PUBLIC_BASE_URL", "http://127.0.0.1:8100");
def("BOOKING_URL", "http://127.0.0.1:8101");
def("ROOMOPS_URL", "http://127.0.0.1:8102");
def("BILLING_URL", "http://127.0.0.1:8103");
def("PORTAL_URL", "http://127.0.0.1:8104");

/** One action in its own PHP process. Two calls started in the same tick overlap in the database. */
export function act<T = any>(action: Record<string, unknown>): Promise<T> {
  return new Promise((resolve, reject) => {
    const child = execFile("php", [ACT], { cwd: root, env, maxBuffer: 20_000_000, windowsHide: true, timeout: 120_000 }, (err, stdout, stderr) => {
      const line = String(stdout).trim().split(/\r?\n/).pop() ?? "";
      try {
        resolve(JSON.parse(line) as T);
      } catch {
        reject(new Error(`act.php gave no JSON for ${JSON.stringify(action).slice(0, 200)}: ${err?.message ?? ""} ${String(stderr).slice(0, 400)} ${String(stdout).slice(0, 400)}`));
      }
    });
    child.stdin!.end(JSON.stringify(action));
  });
}

/** Fixed pretend staff accounts: any UUID works as the service-to-service user context. */
export const USERS: Record<string, { accountId: string; role: string }> = {
  c1: { accountId: "7ea40000-0000-4000-8000-0000000000c1", role: "housekeeping" },
  c2: { accountId: "7ea40000-0000-4000-8000-0000000000c2", role: "housekeeping" },
  m1: { accountId: "7ea40000-0000-4000-8000-0000000000e1", role: "manager" },
  m2: { accountId: "7ea40000-0000-4000-8000-0000000000e2", role: "manager" },
  k1: { accountId: "7ea40000-0000-4000-8000-0000000000d1", role: "cashier" },
  g1: { accountId: "7ea40000-0000-4000-8000-000000000001", role: "guest" },
};
