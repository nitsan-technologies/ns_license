<?php

declare(strict_types=1);

namespace NITSAN\NsLicense\Service\Status;

use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Local Status feed cache. Toolbar render path reads this only (no network).
 * Login-triggered refresh uses {@see REFRESH_INTERVAL_SECONDS} (core RssWidget-style TTL).
 */
final class StatusFeedCacheService
{
    public const CACHE_IDENTIFIER = 'ns_license_status';
    /** 4 days — do not hit the licence API on every maintainer login. */
    public const REFRESH_INTERVAL_SECONDS = 345600;
    /** Keep cache entries longer than the refresh interval. */
    public const CACHE_LIFETIME_SECONDS = 604800;

    private const CACHE_ENTRY = 'status_feed';

    private FrontendInterface $cache;

    public function __construct(?CacheManager $cacheManager = null)
    {
        $cacheManager ??= GeneralUtility::makeInstance(CacheManager::class);
        $this->cache = $cacheManager->getCache(self::CACHE_IDENTIFIER);
    }

    /**
     * @return array{
     *   items: list<array<string,mixed>>,
     *   generated_at: int,
     *   fetched_at: int,
     *   stale: bool,
     *   domain: string
     * }|null
     */
    public function get(): ?array
    {
        $payload = $this->cache->get(self::CACHE_ENTRY);
        return is_array($payload) ? $payload : null;
    }

    /**
     * True when there is no usable cache or the last successful fetch is older than 4 days.
     */
    public function isRefreshDue(): bool
    {
        $current = $this->get();
        if ($current === null) {
            return true;
        }
        $fetchedAt = (int) ($current['fetched_at'] ?? 0);
        if ($fetchedAt <= 0) {
            return true;
        }
        // Stale (failed) cache still counts for throttle unless never successfully fetched.
        return (time() - $fetchedAt) >= self::REFRESH_INTERVAL_SECONDS;
    }

    /**
     * @param list<array<string,mixed>> $items
     */
    public function store(array $items, int $generatedAt, string $domain, bool $stale = false): void
    {
        $this->cache->set(
            self::CACHE_ENTRY,
            [
                'items' => $items,
                'generated_at' => $generatedAt,
                'fetched_at' => time(),
                'stale' => $stale,
                'domain' => $domain,
            ],
            [],
            self::CACHE_LIFETIME_SECONDS
        );
    }

    /**
     * Keep last items but mark stale (fail-open after fetch error).
     * Never-successful empty cache keeps fetched_at=0 so the next login can retry.
     */
    public function markStale(): void
    {
        $current = $this->get();
        if ($current === null || (int) ($current['fetched_at'] ?? 0) <= 0) {
            $this->cache->set(
                self::CACHE_ENTRY,
                [
                    'items' => [],
                    'generated_at' => 0,
                    'fetched_at' => 0,
                    'stale' => true,
                    'domain' => '',
                ],
                [],
                self::CACHE_LIFETIME_SECONDS
            );
            return;
        }
        $current['stale'] = true;
        $this->cache->set(self::CACHE_ENTRY, $current, [], self::CACHE_LIFETIME_SECONDS);
    }
}
