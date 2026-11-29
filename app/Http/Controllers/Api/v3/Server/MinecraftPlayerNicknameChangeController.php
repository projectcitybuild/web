<?php

namespace App\Http\Controllers\Api\v3\Server;

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Core\Domains\MinecraftUUID\Rules\MinecraftUUIDRule;
use App\Models\MinecraftPlayer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class MinecraftPlayerNicknameChangeController
{
    public function store(Request $request): Response
    {
        $validated = $request->validate([
            'uuid' => ['required', new MinecraftUUIDRule],
            'new_nickname' => ['sometimes', 'nullable', 'string', 'max:191'],
        ]);
        $newNickname = $validated['new_nickname'] ?? null;

        $player = MinecraftPlayer::query()
            ->where('uuid', (new MinecraftUUID($validated['uuid']))->trimmed())
            ->firstOrFail();

        DB::transaction(function () use ($player, $newNickname): void {
            $player->update(['nickname' => $newNickname]);
            $player->nicknameChanges()->create([
                'new_nickname' => $newNickname,
                'changed_at' => now(),
            ]);
        });

        return response()->noContent();
    }
}
