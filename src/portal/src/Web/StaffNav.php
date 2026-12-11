<?php
declare(strict_types=1);

namespace Portal\Web;

/**
 * The staff menu, written once: path, label, icon, group and who sees it. The sidebar and the phone menu both read this list.
 * It only decides what is shown. Every page still checks the person's role itself (Ctx::require and the service's own checks).
 * One label per page, one icon per meaning (see staff_icon() in helpers.php).
 */
final class StaffNav
{
    /** @var list<array{0:string,1:string,2:string,3:string,4:list<string>}> path, label, icon, group, roles */
    private const ITEMS = [
        ['/staff', 'Dashboard', 'dashboard', 'Today', ['reception', 'housekeeping', 'maintenance', 'cashier', 'manager', 'it', 'steward']],
        ['/staff/approvals', 'Approvals', 'approvals', 'Today', ['manager']],
        ['/staff/reception', 'Front desk', 'frontdesk', 'Today', ['reception', 'manager']],
        ['/staff/walk-in', 'Walk-in', 'walkin', 'Today', ['reception', 'manager']],
        ['/staff/guests', 'Guests', 'guests', 'Today', ['reception', 'manager', 'steward']],
        ['/staff/housekeeping', 'Housekeeping', 'housekeeping', 'Rooms', ['reception', 'housekeeping', 'manager']],
        // Housekeepers report a repair from the Housekeeping board (and are sent there if they open this page). Reception only reads the list.
        ['/staff/maintenance', 'Maintenance', 'maintenance', 'Rooms', ['reception', 'maintenance', 'manager']],
        // The cashier's way into a staying guest's bill (reception and the manager use the front desk's In house list).
        ['/staff/staying', 'Guests staying', 'guests', 'Money', ['cashier']],
        ['/staff/finance', 'Payments', 'payments', 'Money', ['cashier', 'manager']],
        ['/staff/reports', 'Reports', 'reports', 'Money', ['cashier', 'manager', 'it']],
        ['/staff/ota', 'Partners', 'partners', 'Setup', ['reception', 'manager']],
        ['/staff/settings', 'Rates', 'rates', 'Setup', ['manager']],
        ['/staff/guests/duplicates', 'Duplicate guests', 'duplicates', 'Data', ['steward']],
        ['/staff/admin/users', 'Users', 'users', 'Admin', ['it']],
        ['/staff/admin/privacy', 'Privacy requests', 'privacy', 'Admin', ['it']],
        ['/staff/admin/audit', 'Audit log', 'audit', 'Admin', ['it', 'manager']],
        ['/staff/admin/health', 'System health', 'health', 'Admin', ['it', 'manager']],
    ];

    /** Pages that read differently for one role. Reception only sees a list of blocked rooms, not the tool. */
    private const ROLE_LABEL = ['/staff/maintenance' => ['reception' => 'Blocked rooms']];

    /**
     * The menu for one role, in groups.
     * @return list<array{group:string,links:list<array{0:string,1:string,2:string}>}> links are path, label, icon
     */
    public static function forRole(string $role): array
    {
        $groups = [];
        foreach (self::ITEMS as [$path, $label, $icon, $group, $roles]) {
            if (in_array($role, $roles, true)) {
                $groups[$group][] = [$path, self::ROLE_LABEL[$path][$role] ?? $label, $icon];
            }
        }
        $out = [];
        foreach ($groups as $name => $links) {
            $out[] = ['group' => $name, 'links' => $links];
        }
        return $out;
    }

    /** The label of the page being shown, for the phone header. */
    public static function labelFor(string $role, string $path): string
    {
        $cur = self::current($role, $path);
        foreach (self::forRole($role) as $g) {
            foreach ($g['links'] as [$p, $label]) {
                if ($p === $cur) {
                    return $label;
                }
            }
        }
        return '';
    }

    /** Is this link the current page? The longest matching path wins, so Guests is not lit on Duplicate guests. */
    public static function current(string $role, string $path): string
    {
        // A booking page belongs to the list the person came from: Payments for a cashier, the front desk for everyone else.
        if (str_starts_with($path, '/staff/reservations/')) {
            return $role === 'cashier' ? '/staff/finance' : '/staff/reception';
        }
        $best = '';
        foreach (self::forRole($role) as $g) {
            foreach ($g['links'] as [$p]) {
                if (($path === $p || ($p !== '/staff' && str_starts_with($path, $p . '/'))) && strlen($p) > strlen($best)) {
                    $best = $p;
                }
            }
        }
        return $best;
    }
}
