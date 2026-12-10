<?php

namespace App\Domains\SecurityAlerts\Queries;

use App\Models\Audit;
use App\Models\MinecraftPlayer;
use App\Models\SecurityAlert;
use App\Models\SecurityAlertActivity;
use Illuminate\Database\Eloquent\Collection;

final class SecurityAlertDetailQuery
{
    /**
     * @return Collection<int, SecurityAlertActivity>
     */
    public function recentActivities(SecurityAlert $securityAlert): Collection
    {
        return $securityAlert->activities()
            ->with('account:id,username')
            ->latest()
            ->limit(100)
            ->get();
    }

    /**
     * Audit entries for the player linked to the alert, newest first.
     *
     * @return list<array{id: int, event: string, created_at: string}>
     */
    public function relatedAudits(SecurityAlert $alert): array
    {
        if ($alert->player_uuid === null) {
            return [];
        }

        $player = MinecraftPlayer::query()->where('uuid', $alert->player_uuid)->first();
        if ($player === null) {
            return [];
        }

        return Audit::query()
            ->where('auditable_type', $player->getMorphClass())
            ->where('auditable_id', $player->getKey())
            ->latest('created_at')
            ->limit(25)
            ->get(['id', 'event', 'created_at'])
            ->map(fn (Audit $audit): array => [
                'id' => $audit->id,
                'event' => $audit->event,
                'created_at' => $audit->created_at->toIso8601String(),
            ])
            ->all();
    }
}
