<?php

namespace Tests\Support;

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

    protected function putBan(int $id, array $data): TestResponse
    {
        return $this->withServerToken()->put("http://api.localhost/v3/bans/uuid/{$id}", $data);
    }
}
