<?php

namespace Tests\Support;

use App\Models\ServerToken;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** @mixin TestCase */
trait ApiBanRequests
{
    protected function postBan(array $data): TestResponse
    {
        return $this->withServerToken()->postJson('http://api.localhost/v3/bans/uuid', [
            'event_id' => Str::uuid()->toString(),
            'event_type' => 'ban.create',
            'payload' => $data,
        ]);
    }

    protected function postBanState(ServerToken $serverToken, string $eventType, array $payload): TestResponse
    {
        return $this->withServerToken($serverToken)->postJson('http://api.localhost/v3/bans/uuid', [
            'event_id' => Str::uuid()->toString(),
            'event_type' => $eventType,
            'payload' => $payload,
        ]);
    }

    protected function putBan(int $id, array $data): TestResponse
    {
        return $this->withServerToken()->put("http://api.localhost/v3/bans/uuid/{$id}", $data);
    }
}
