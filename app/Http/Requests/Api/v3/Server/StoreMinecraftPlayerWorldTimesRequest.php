<?php

namespace App\Http\Requests\Api\v3\Server;

use App\Core\Domains\MinecraftUUID\Rules\MinecraftUUIDRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreMinecraftPlayerWorldTimesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'increments' => ['required', 'array', 'min:1', 'max:100'],
            'increments.*' => ['required', 'array:player_uuid,world_uuid,game_mode,duration_seconds'],
            /** @var string
             * @format uuid
             */
            'increments.*.player_uuid' => ['required', new MinecraftUUIDRule],
            'increments.*.world_uuid' => ['required', 'uuid'],
            'increments.*.game_mode' => ['required', 'in:survival,creative,adventure,spectator'],
            /** @var positive-int
             * @format int64
             */
            'increments.*.duration_seconds' => ['required', 'integer', 'min:1', 'max:2592000'],
        ];
    }
}
