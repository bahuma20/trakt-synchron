<?php
declare(strict_types=1);
namespace App\Mapping;

use App\Exception\RateLimitException;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Lock\LockFactory;

/** One shared schedule for all PHP requests/tabs, including upstream cooldowns. */
final class WikidataRequestGate
{
    private const KEY = 'wikidata.request-schedule.v1';
    public function __construct(private CacheItemPoolInterface $cache, private LockFactory $lockFactory) {}

    public function reserve(): void
    {
        $lock = $this->lockFactory->createLock('wikidata-request-schedule');
        $lock->acquire(true);
        try {
            $item = $this->cache->getItem(self::KEY);
            $state = $item->isHit() ? $item->get() : [];
            $now = microtime(true);
            if (($state['blockedUntil'] ?? 0) > $now) { throw new RateLimitException((int) ceil($state['blockedUntil'] - $now)); }
            $delay = max(0, ($state['next'] ?? 0) - $now);
            // Do not tie up a PHP worker behind another tab's queue.
            if ($delay > 2) { throw new RateLimitException((int) ceil($delay)); }
            $state['next'] = $now + $delay + 1;
            $item->set($state)->expiresAfter(86400);
            $this->cache->save($item);
        } finally { $lock->release(); }
        if ($delay > 0) { usleep((int) ceil($delay * 1_000_000)); }
    }

    public function defer(int $seconds): void
    {
        $lock = $this->lockFactory->createLock('wikidata-request-schedule');
        $lock->acquire(true);
        try {
            $item = $this->cache->getItem(self::KEY);
            $state = $item->isHit() ? $item->get() : [];
            $state['blockedUntil'] = max($state['blockedUntil'] ?? 0, microtime(true) + max(1, $seconds));
            $item->set($state)->expiresAfter(max(86400, $seconds + 60));
            $this->cache->save($item);
        } finally { $lock->release(); }
    }
}
