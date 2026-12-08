<?php

declare(strict_types=1);

namespace NITSAN\NsLicense\Service\Status;

use NITSAN\NsLicense\Domain\Repository\StatusStateRepository;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Merges cached feed with per-user state for toolbar / Status tab (local only).
 */
final class StatusFeedPresenter
{
    private const UPDATE_TYPES = ['new_version'];

    public function __construct(
        private readonly StatusFeedCacheService $cacheService,
        private readonly StatusStateRepository $stateRepository,
    ) {
    }

    /**
     * @return array{
     *   items: list<array<string,mixed>>,
     *   badge_count: int,
     *   unread_count: int,
     *   needs_action_count: int,
     *   stale: bool,
     *   fetched_at: int,
     *   generated_at: int,
     *   composer_mode: bool,
     *   composer_update_suppressed: bool,
     *   offers_enabled: bool
     * }
     */
    public function presentForUser(int $backendUserId): array
    {
        $cache = $this->cacheService->get();
        $rawItems = is_array($cache['items'] ?? null) ? $cache['items'] : [];
        $states = $this->stateRepository->getStatesForUser($backendUserId);
        $composerMode = Environment::isComposerMode();
        $offersEnabled = $this->isOffersEnabled();
        $now = time();
        $composerUpdateSuppressed = false;

        $items = [];
        foreach ($rawItems as $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $id = (string) ($raw['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $type = (string) ($raw['type'] ?? '');
            $tier = (int) ($raw['tier'] ?? 3);

            // Offers category reserved; never show until compliance ships types.
            if ($tier === 4 || str_starts_with($type, 'offer_') || in_array($type, ['renewal_available', 'upgrade_path'], true)) {
                if (!$offersEnabled) {
                    continue;
                }
                continue;
            }

            if ($composerMode && in_array($type, self::UPDATE_TYPES, true)) {
                $composerUpdateSuppressed = true;
                $raw['composer_suppressed'] = true;
                $raw['primary_action'] = null;
                $raw['message'] = (string) ($raw['message'] ?? '')
                    . ' Updates are managed by Composer on this installation; security and licence items still appear.';
            }

            $state = $states[$id] ?? ['is_read' => 0, 'is_dismissed' => 0, 'snoozed_until' => 0];
            if ((int) $state['is_dismissed'] === 1) {
                $raw['dismissed'] = true;
                // Default views hide dismissed; still available under All with filter.
                continue;
            }

            $snoozedUntil = (int) $state['snoozed_until'];
            $isSnoozed = $snoozedUntil > $now;
            $isRead = (int) $state['is_read'] === 1 || $isSnoozed;
            $raw['id'] = $id;
            $raw['tier'] = $tier;
            $raw['type'] = $type;
            $raw['is_read'] = $isRead;
            $raw['is_snoozed'] = $isSnoozed;
            $raw['snoozed_until'] = $snoozedUntil;
            $raw['needs_action'] = $tier === 1 || $tier === 2;
            $raw['counts_for_badge'] = !$isRead && !$isSnoozed && ($tier === 1 || $tier === 2);
            $items[] = $raw;
        }

        usort($items, static function (array $a, array $b): int {
            return ((int) ($b['timestamp'] ?? 0)) <=> ((int) ($a['timestamp'] ?? 0));
        });

        $badge = 0;
        $unread = 0;
        $needsAction = 0;
        foreach ($items as $item) {
            if (!empty($item['counts_for_badge'])) {
                $badge++;
            }
            if (empty($item['is_read'])) {
                $unread++;
            }
            if (!empty($item['needs_action'])) {
                $needsAction++;
            }
        }

        return [
            'items' => $items,
            'badge_count' => min($badge, 99),
            'badge_overflow' => $badge > 99,
            'unread_count' => $unread,
            'needs_action_count' => $needsAction,
            'stale' => (bool) ($cache['stale'] ?? false),
            'fetched_at' => (int) ($cache['fetched_at'] ?? 0),
            'generated_at' => (int) ($cache['generated_at'] ?? 0),
            'composer_mode' => $composerMode,
            'composer_update_suppressed' => $composerUpdateSuppressed,
            'offers_enabled' => $offersEnabled,
        ];
    }

    private function isOffersEnabled(): bool
    {
        try {
            $value = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get('ns_license', 'statusOffersEnabled');
            if ($value === false || $value === '0' || $value === 0) {
                return false;
            }
        } catch (\Throwable) {
            // default on
        }
        return true;
    }
}
