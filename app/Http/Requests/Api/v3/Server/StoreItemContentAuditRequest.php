<?php

namespace App\Http\Requests\Api\v3\Server;

use App\Core\Domains\MinecraftUUID\Rules\MinecraftUUIDRule;
use App\Domains\ItemContentModeration\Data\ItemContentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use JsonException;
use stdClass;

final class StoreItemContentAuditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'event_id' => ['required', 'uuid'],
            'occurred_at' => [
                'required',
                'date',
                'regex:/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,9})?(?:Z|\+00:00)\z/',
            ],
            'player' => ['required', 'array:uuid,name'],
            'player.uuid' => ['required', new MinecraftUUIDRule],
            'player.name' => ['required', 'string', 'max:64'],
            'content_type' => ['required', Rule::enum(ItemContentType::class)],
            'content' => ['present'],
            'text_fields' => ['sometimes', 'array'],
            'metadata' => ['required', 'array'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->query->all() !== []) {
                    $validator->errors()->add('payload', 'The item content request does not accept query parameters.');
                }

                $requestBody = $this->getContent();
                if (strlen($requestBody) > (int) config('item_content_moderation.max_request_bytes')) {
                    $validator->errors()->add('payload', 'The item content request exceeds the maximum size.');

                    return;
                }

                try {
                    $payload = json_decode($requestBody, false, 16, JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    $validator->errors()->add('payload', 'The item content request must be valid JSON.');

                    return;
                }

                if (! $payload instanceof stdClass) {
                    $validator->errors()->add('payload', 'The item content request must be a JSON object.');

                    return;
                }

                $allowedFields = [
                    'event_id',
                    'occurred_at',
                    'player',
                    'content_type',
                    'content',
                    'text_fields',
                    'metadata',
                ];
                if (array_diff(array_keys(get_object_vars($payload)), $allowedFields) !== []) {
                    $validator->errors()->add('payload', 'The item content request contains unsupported fields.');
                }

                if (! property_exists($payload, 'content') || ! is_string($payload->content)) {
                    $validator->errors()->add('content', 'The content field must be a string.');
                } elseif (
                    strlen($payload->content) > (int) config('item_content_moderation.max_content_bytes')
                    || mb_strlen($payload->content, 'UTF-8') > (int) config('item_content_moderation.max_content_characters')
                ) {
                    $validator->errors()->add('content', 'The content field exceeds the maximum size.');
                }

                if (property_exists($payload, 'text_fields')) {
                    if (! $payload->text_fields instanceof stdClass) {
                        $validator->errors()->add('text_fields', 'The text fields must be a JSON object.');
                    } elseif (
                        is_string($payload->content_type ?? null)
                        && ItemContentType::tryFrom($payload->content_type) !== null
                    ) {
                        $this->validateTextFields($payload->content_type, $payload->text_fields, $validator);
                    }
                }

                if (property_exists($payload, 'player')) {
                    if (! $payload->player instanceof stdClass) {
                        $validator->errors()->add('player', 'The player field must be a JSON object.');
                    } elseif (array_diff(array_keys(get_object_vars($payload->player)), ['uuid', 'name']) !== []) {
                        $validator->errors()->add('player', 'The player field contains unsupported fields.');
                    }
                }

                if (! property_exists($payload, 'metadata') || ! $payload->metadata instanceof stdClass) {
                    $validator->errors()->add('metadata', 'The metadata field must be a JSON object.');
                } elseif (
                    is_string($payload->content_type ?? null)
                    && ItemContentType::tryFrom($payload->content_type) !== null
                ) {
                    $this->validateMetadata($payload->content_type, $payload->metadata, $validator);
                }
            },
        ];
    }

    public function rawContent(): string
    {
        $payload = json_decode($this->getContent(), false, 16, JSON_THROW_ON_ERROR);

        return $payload->content;
    }

    /**
     * @return array<string, mixed>
     */
    public function rawMetadata(): array
    {
        $payload = json_decode($this->getContent(), false, 16, JSON_THROW_ON_ERROR);

        return get_object_vars($payload->metadata);
    }

    /**
     * @return array<string, string>|null
     */
    public function rawTextFields(): ?array
    {
        $payload = json_decode($this->getContent(), false, 16, JSON_THROW_ON_ERROR);
        if (! property_exists($payload, 'text_fields')) {
            return null;
        }

        return get_object_vars($payload->text_fields);
    }

    private function validateTextFields(string $contentType, stdClass $fields, Validator $validator): void
    {
        $values = get_object_vars($fields);
        if (count($values) > 102) {
            $validator->errors()->add('text_fields', 'The text fields object contains too many fields.');
        }

        $totalBytes = 0;
        foreach ($values as $path => $value) {
            $validPath = match (ItemContentType::from($contentType)) {
                ItemContentType::SIGN => preg_match('/\Asign\.lines\[[0-3]\]\z/', $path) === 1,
                ItemContentType::BOOK => preg_match('/\Abook\.(?:title|author|pages\[(?:[0-9]|[1-9][0-9])\])\z/', $path) === 1,
                ItemContentType::ITEM_RENAME => $path === 'item.custom_name',
            };

            if (! $validPath) {
                $validator->errors()->add("text_fields.{$path}", 'The text field path is not valid for this item type.');
                continue;
            }

            if (! is_string($value)) {
                $validator->errors()->add("text_fields.{$path}", 'Each text field must be a string.');
                continue;
            }

            if (
                in_array($path, ['book.title', 'book.author'], true)
                && mb_strlen($value, 'UTF-8') > 64
            ) {
                $validator->errors()->add("text_fields.{$path}", 'Book titles and authors must be at most 64 characters.');
            }

            $totalBytes += strlen($value);
            if (
                strlen($value) > (int) config('item_content_moderation.max_content_bytes')
                || mb_strlen($value, 'UTF-8') > (int) config('item_content_moderation.max_content_characters')
            ) {
                $validator->errors()->add("text_fields.{$path}", 'The text field exceeds the maximum size.');
            }
        }

        if ($totalBytes > (int) config('item_content_moderation.max_content_bytes')) {
            $validator->errors()->add('text_fields', 'The text fields exceed the maximum combined size.');
        }
    }

    private function validateMetadata(string $contentType, stdClass $metadata, Validator $validator): void
    {
        $values = get_object_vars($metadata);

        match (ItemContentType::from($contentType)) {
            ItemContentType::SIGN => $this->validateSignMetadata($values, $validator),
            ItemContentType::BOOK => $this->validateBookMetadata($values, $validator),
            ItemContentType::ITEM_RENAME => $this->validateItemRenameMetadata($values, $validator),
        };
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function validateSignMetadata(array $metadata, Validator $validator): void
    {
        $this->validateMetadataKeys(
            metadata: $metadata,
            required: ['x', 'y', 'z'],
            allowed: ['world_uuid', 'x', 'y', 'z'],
            validator: $validator,
        );

        if (
            isset($metadata['world_uuid'])
            && (! is_string($metadata['world_uuid']) || ! Str::isUuid($metadata['world_uuid']))
        ) {
            $validator->errors()->add('metadata.world_uuid', 'The sign world UUID must be a valid UUID.');
        }

        foreach (['x', 'y', 'z'] as $coordinate) {
            $value = $metadata[$coordinate] ?? null;
            if ((! is_int($value) && ! is_float($value)) || ! is_finite((float) $value)) {
                $validator->errors()->add("metadata.{$coordinate}", 'Sign coordinates must be finite JSON numbers.');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function validateBookMetadata(array $metadata, Validator $validator): void
    {
        $this->validateMetadataKeys(
            metadata: $metadata,
            required: ['page_count'],
            allowed: ['page_count', 'title', 'author'],
            validator: $validator,
        );

        $pageCount = $metadata['page_count'] ?? null;
        if (! is_int($pageCount) || $pageCount < 0 || $pageCount > 100) {
            $validator->errors()->add('metadata.page_count', 'The book page count must be an integer from 0 to 100.');
        }

        foreach (['title' => 64, 'author' => 64] as $field => $maximumLength) {
            if (
                array_key_exists($field, $metadata)
                && (! is_string($metadata[$field]) || mb_strlen($metadata[$field], 'UTF-8') > $maximumLength)
            ) {
                $validator->errors()->add("metadata.{$field}", "The book {$field} must be a string of at most {$maximumLength} characters.");
            }
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function validateItemRenameMetadata(array $metadata, Validator $validator): void
    {
        $this->validateMetadataKeys(
            metadata: $metadata,
            required: ['item_type', 'quantity'],
            allowed: ['item_type', 'quantity'],
            validator: $validator,
        );

        if (
            ! is_string($metadata['item_type'] ?? null)
            || preg_match('/\A[A-Z0-9_]{1,64}\z/', $metadata['item_type']) !== 1
        ) {
            $validator->errors()->add('metadata.item_type', 'The item type must be a valid material name.');
        }

        $quantity = $metadata['quantity'] ?? null;
        if (! is_int($quantity) || $quantity < 1 || $quantity > 127) {
            $validator->errors()->add('metadata.quantity', 'The item quantity must be an integer from 1 to 127.');
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @param  list<string>  $required
     * @param  list<string>  $allowed
     */
    private function validateMetadataKeys(
        array $metadata,
        array $required,
        array $allowed,
        Validator $validator,
    ): void {
        if (array_diff(array_keys($metadata), $allowed) !== []) {
            $validator->errors()->add('metadata', 'The metadata object contains unsupported fields.');
        }

        if (array_diff($required, array_keys($metadata)) !== []) {
            $validator->errors()->add('metadata', 'The metadata object is missing required fields.');
        }
    }
}
