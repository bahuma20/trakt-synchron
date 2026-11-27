<?php
declare(strict_types=1);
namespace App\Exception;

final class RateLimitException extends \RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('Wikidata begrenzt gerade Anfragen. Der Abgleich wird nach der Wartezeit automatisch fortgesetzt.');
    }
}
