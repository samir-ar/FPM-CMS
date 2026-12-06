<?php

namespace App\Console\Commands;

use App\Support\ConnectStaffSync;
use Illuminate\Console\Command;

// Refreshes who has FPM Connect access. NOT scheduled yet (a $schedule line would also run on production): the
// 3-times-a-day schedule is added only when the owner says the server part is ready.
class SyncConnectStaff extends Command
{
    protected $signature = 'connect:sync-staff {--accept-big-drop : accept a much shorter list (an admin decision)}';
    protected $description = 'Refresh the table of members who have an active FPM Connect account (from FPM Connect)';

    public function handle(ConnectStaffSync $sync)
    {
        $r = $sync->run('command', (bool) $this->option('accept-big-drop'));
        if ($r['ok']) {
            $this->info("FPM Connect staff refreshed: {$r['rows']} members, {$r['ambiguous']} ambiguous (no access).");
            return 0;
        }
        $this->error('Refused, the last good copy was kept: ' . $r['message']);

        return 1;
    }
}
