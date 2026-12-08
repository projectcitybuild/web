<?php

namespace App\Domains\ItemContentModeration\Data;

enum ItemContentType: string
{
    case SIGN = 'sign';
    case BOOK = 'book';
    case ITEM_RENAME = 'item_rename';
}
