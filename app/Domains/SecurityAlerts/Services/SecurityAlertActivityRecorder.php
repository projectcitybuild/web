<?php

namespace App\Domains\SecurityAlerts\Services;

use App\Models\Account;
use App\Models\SecurityAlert;
use Closure;
use Illuminate\Support\Facades\DB;

final class SecurityAlertActivityRecorder
{
    /**
     * Locks the alert, applies the update, and records an activity
     * only when the update reports a change.
     *
     * @param  Closure(SecurityAlert): ?array<string, mixed>  $update  Returns the activity metadata, or null when nothing changed.
     */
    public function record(SecurityAlert $securityAlert, Account $account, string $action, Closure $update): void
    {
        DB::transaction(function () use ($securityAlert, $account, $action, $update): void {
            $lockedAlert = SecurityAlert::query()
                ->whereKey($securityAlert->id)
                ->lockForUpdate()
                ->firstOrFail();

            $metadata = $update($lockedAlert);
            if ($metadata === null) {
                return;
            }

            $lockedAlert->save();
            $lockedAlert->activities()->create([
                'account_id' => $account->id,
                'action' => $action,
                'metadata' => $metadata,
            ]);
        });
    }
}
