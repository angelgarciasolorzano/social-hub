<?php

declare(strict_types=1);

namespace App\Modules\Comment\Enums;

enum CommentSort: string
{
    case Newest = 'newest';

    case Oldest = 'oldest';

    /**
     * The direction of the comment ids, which follow the order in which they were published.
     *
     * @return 'asc'|'desc'
     */
    public function direction(): string
    {
        return $this === self::Oldest ? 'asc' : 'desc';
    }
}
