<?php

namespace App\Domains\SecurityAlerts\UseCases;

use App\Models\Account;
use App\Models\SecurityAlert;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class AddSecurityAlertNote
{
    /**
     * @throws ModelNotFoundException if the alert no longer exists
     */
    public function execute(SecurityAlert $securityAlert, Account $account, string $note): void
    {
        DB::transaction(function () use ($securityAlert, $account, $note): void {
            $lockedAlert = SecurityAlert::query()
                ->whereKey($securityAlert->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedAlert->activities()->create([
                'account_id' => $account->id,
                'action' => 'note_added',
                'note' => $note,
            ]);
        });
    }
}
