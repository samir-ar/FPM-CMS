<?php

namespace App\Support;

use App\ConnectStaffAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

// Refreshes connect_staff_access from FPM Connect (3 times a day once scheduled; a "sync now" for an admin). The table is
// REPLACED only when the whole answer is complete and sane; otherwise the last good copy stays and the refusal is
// recorded (connect_staff_sync_runs) and logged. Nobody edits the table by hand.
class ConnectStaffSync
{
    // the new list must hold at least this share of the previous number of rows (guards against an empty/broken answer)
    const MIN_SHARE_OF_PREVIOUS = 0.5;
    const HARD_CAP = 1000;

    public function __construct(private FpmConnectGateway $gateway) {}

    /** @return array{ok: bool, rows: int, ambiguous: int, message: ?string} */
    public function run(string $trigger = 'command', bool $acceptBigDrop = false): array
    {
        try {
            $snap = $this->gateway->staffSnapshot();
            $rows = $this->validate($snap, $acceptBigDrop);
        } catch (Throwable $e) {
            return $this->refuse($trigger, $e->getMessage());
        }

        $now = now();
        DB::transaction(function () use ($rows, $now) {
            $keep = [];
            foreach ($rows as $r) {
                $keep[] = $r['member_id'];
                ConnectStaffAccess::updateOrCreate(['member_id' => $r['member_id']], [
                    'fpm_user_id' => $r['fpm_user_id'],
                    'roles' => $r['roles'],
                    'perms' => $r['perms'],
                    'department_id' => $r['department_id'],
                    'local_department_id' => $r['local_department_id'],
                    'synced_at' => $now,
                ]);
            }
            // anyone not in the new list lost access in FPM Connect (disabled, deleted, member id removed)
            ConnectStaffAccess::whereNotIn('member_id', $keep)->delete();
        });

        $ambiguous = count($snap['ambiguous']);
        DB::table('connect_staff_sync_runs')->insert(['ok' => 1, 'rows' => count($rows), 'ambiguous' => $ambiguous, 'trigger' => $trigger, 'message' => null, 'ran_at' => $now]);

        return ['ok' => true, 'rows' => count($rows), 'ambiguous' => $ambiguous, 'message' => null];
    }

    /** Clean rows, or an exception that says why the answer is refused (no personal data in the message). */
    private function validate(array $snap, bool $acceptBigDrop): array
    {
        $users = $snap['users'];
        if ((int) $snap['total'] !== count($users)) {
            throw new \RuntimeException('total does not match the rows');
        }
        if (count($users) > self::HARD_CAP) {
            throw new \RuntimeException('more rows than the hard cap');
        }
        if (!hash_equals(self::checksum($users), (string) $snap['checksum'])) {
            throw new \RuntimeException('checksum does not match');
        }

        $clean = [];
        $seen = [];
        $ambiguousIds = collect($snap['ambiguous'])->pluck('member_id')->map(fn($m) => MemberId::normalize($m))->all();
        foreach ($users as $u) {
            $memberId = MemberId::normalize($u['member_id'] ?? '');
            // fail closed: a row that is not a clean, single, active account never becomes access
            if ($memberId === '' || !ctype_digit($memberId) || isset($seen[$memberId]) || in_array($memberId, $ambiguousIds, true)) {
                continue;
            }
            if ((int) ($u['status'] ?? 0) !== 1 || empty($u['user_id']) || !is_array($u['perms'] ?? null)) {
                continue;
            }
            $seen[$memberId] = true;
            $clean[] = [
                'member_id' => $memberId,
                'fpm_user_id' => (int) $u['user_id'],
                'roles' => array_values(array_map('strval', (array) ($u['roles'] ?? []))),
                'perms' => $u['perms'],
                'department_id' => isset($u['department_id']) ? (int) $u['department_id'] : null,
                'local_department_id' => isset($u['local_department_id']) ? (int) $u['local_department_id'] : null,
            ];
        }

        $previous = ConnectStaffAccess::count();
        if (!$acceptBigDrop && $previous > 0 && count($clean) < $previous * self::MIN_SHARE_OF_PREVIOUS) {
            throw new \RuntimeException('the new list is much shorter than the last one');
        }
        if (empty($clean) && $previous > 0 && !$acceptBigDrop) {
            throw new \RuntimeException('the new list is empty');
        }

        return $clean;
    }

    /** PROVISIONAL rule (to be agreed with FPM Connect): sha256 of the sorted "member_id:user_id" lines. */
    public static function checksum(array $users): string
    {
        $lines = array_map(fn($u) => MemberId::normalize($u['member_id'] ?? '') . ':' . (int) ($u['user_id'] ?? 0), $users);
        sort($lines, SORT_STRING);

        return hash('sha256', implode("\n", $lines));
    }

    private function refuse(string $trigger, string $why): array
    {
        $why = mb_substr($why, 0, 250);
        DB::table('connect_staff_sync_runs')->insert(['ok' => 0, 'rows' => 0, 'ambiguous' => 0, 'trigger' => $trigger, 'message' => $why, 'ran_at' => now()]);
        Log::warning('FPM Connect staff sync refused (last good copy kept): ' . $why);

        return ['ok' => false, 'rows' => 0, 'ambiguous' => 0, 'message' => $why];
    }
}
