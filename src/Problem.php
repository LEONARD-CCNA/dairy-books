<?php
declare(strict_types=1);

namespace DairyBooks;

/** Something the user can put right. Its message is shown to them as it is. */
final class Problem extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
