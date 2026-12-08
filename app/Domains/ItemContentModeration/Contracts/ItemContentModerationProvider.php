<?php

namespace App\Domains\ItemContentModeration\Contracts;

use App\Domains\ItemContentModeration\Data\ItemContentModerationResultData;

interface ItemContentModerationProvider
{
    /**
     * @param  array<string, string>  $textFields
     * @return list<ItemContentModerationResultData>
     */
    public function scan(array $textFields): array;
}
