<?php

namespace App\Http\Requests\Api\v3\Server;

use App\Core\Domains\MinecraftUUID\Rules\MinecraftUUIDRule;
use App\Domains\SecurityAlerts\Data\SecurityAlertSeverity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use JsonException;
use stdClass;

final class StoreSecurityAlertRequest extends FormRequest
{
    private const MAX_REQUEST_BYTES = 48 * 1024;
    private const MAX_EVIDENCE_BYTES = 32 * 1024;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'event_id' => ['required', 'uuid'],
            'type' => ['required', 'string', 'max:100', 'regex:/\A[a-z0-9][a-z0-9._-]*\z/'],
            'detector' => ['required', 'string', 'max:100', 'regex:/\A[a-z0-9][a-z0-9._-]*\z/'],
            'severity' => ['required', Rule::enum(SecurityAlertSeverity::class)],
            'occurred_at' => [
                'required',
                'date',
                'regex:/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,9})?(?:Z|\+00:00)\z/',
            ],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:4000'],
            'deduplication_key' => ['required', 'string', 'max:191'],
            'evidence' => ['required', 'array'],
            'evidence.findings' => ['present', 'array'],
            'player' => ['sometimes', 'array:uuid,name'],
            'player.uuid' => ['required_with:player', new MinecraftUUIDRule],
            'player.name' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $content = $this->getContent();
                if (strlen($content) > self::MAX_REQUEST_BYTES) {
                    $validator->errors()->add('payload', 'The alert request must not exceed 48 kilobytes.');

                    return;
                }

                try {
                    $payload = json_decode($content, false, 32, JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    $validator->errors()->add('payload', 'The alert request must be valid JSON.');

                    return;
                }

                if (! $payload instanceof stdClass) {
                    $validator->errors()->add('payload', 'The alert request must be a JSON object.');

                    return;
                }

                $allowedFields = [
                    'event_id',
                    'type',
                    'detector',
                    'severity',
                    'occurred_at',
                    'title',
                    'description',
                    'deduplication_key',
                    'evidence',
                    'player',
                ];
                if (array_diff(array_keys(get_object_vars($payload)), $allowedFields) !== []) {
                    $validator->errors()->add('payload', 'The alert request contains unsupported fields.');
                }

                if (! ($payload->evidence ?? null) instanceof stdClass) {
                    $validator->errors()->add('evidence', 'The evidence field must be a JSON object.');
                } elseif (
                    strlen(json_encode(
                        $payload->evidence,
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                    )) > self::MAX_EVIDENCE_BYTES
                ) {
                    $validator->errors()->add('evidence', 'The evidence object must not exceed 32 kilobytes.');
                } elseif ($this->exceedsEvidenceDepth($payload->evidence)) {
                    $validator->errors()->add('evidence', 'The evidence object must not exceed five levels of nesting.');
                }

                if (property_exists($payload, 'player') && ! $payload->player instanceof stdClass) {
                    $validator->errors()->add('player', 'The player field must be a JSON object.');
                }
            },
        ];
    }

    private function exceedsEvidenceDepth(mixed $value, int $depth = 1): bool
    {
        if ($depth > 5) {
            return true;
        }

        if ($value instanceof stdClass) {
            foreach (get_object_vars($value) as $child) {
                if ($this->exceedsEvidenceDepth($child, $depth + 1)) {
                    return true;
                }
            }
        } elseif (is_array($value)) {
            foreach ($value as $child) {
                if ($this->exceedsEvidenceDepth($child, $depth + 1)) {
                    return true;
                }
            }
        }

        return false;
    }
}
