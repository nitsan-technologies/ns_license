<?php

declare(strict_types=1);

namespace NITSAN\NsLicense\Service\Status;

use NITSAN\NsLicense\Domain\Repository\StatusStateRepository;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Merges cached feed with per-user state for toolbar / Status tab (local only).
 * Overlays title / message / action labels from ns_license LLL (BE user language).
 */
final class StatusFeedPresenter
{
    /** Max rows in the toolbar dropdown preview (bell + Ajax refresh). */
    public const TOOLBAR_PREVIEW_LIMIT = 5;

    private const UPDATE_TYPES = ['new_version'];

    private const LLL = 'LLL:EXT:ns_license/Resources/Private/Language/locallang.xlf:';

    /**
     * sprintf argument sources per signal type for message templates.
     * Keys: product | date | limit | version | latest
     *
     * @var array<string, list<string>>
     */
    private const MESSAGE_ARGS = [
        'trial_expired' => ['product'],
        'trial_ending' => ['product', 'date'],
        'licence_lapsed' => ['product', 'date'],
        'licence_expiring' => ['product', 'date'],
        'domain_limit' => ['product', 'limit'],
        'new_version' => ['product', 'latest'],
        'security_release' => ['product'],
        'action_required' => ['product', 'version'],
        'entitlement_missing' => ['product'],
    ];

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
        $eligibleIds = [];
        foreach ($rawItems as $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $id = (string) ($raw['id'] ?? '');
            if ($id !== '') {
                $eligibleIds[] = $id;
            }
        }
        // First sighting clock for "clear older than today" (feed timestamps reset on each fetch).
        $this->stateRepository->ensureFirstSeen($backendUserId, $eligibleIds);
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

            $state = $states[$id] ?? ['is_read' => 0, 'is_dismissed' => 0, 'snoozed_until' => 0, 'crdate' => 0];
            $isDismissed = (int) $state['is_dismissed'] === 1;
            // Cleared/dismissed items leave the inbox entirely.
            if ($isDismissed) {
                continue;
            }

            $raw = $this->localizeItem($raw, $type);

            if ($composerMode && in_array($type, self::UPDATE_TYPES, true)) {
                $composerUpdateSuppressed = true;
                $raw['composer_suppressed'] = true;
                $raw['primary_action'] = null;
                $note = $this->translate('status.composer.note_suffix');
                if ($note !== '') {
                    $raw['message'] = rtrim((string) ($raw['message'] ?? '')) . ' ' . $note;
                }
            }

            $snoozedUntil = (int) $state['snoozed_until'];
            $isSnoozed = $snoozedUntil > $now;
            $isRead = (int) $state['is_read'] === 1 || $isSnoozed;
            $firstSeen = (int) ($state['crdate'] ?? 0);
            $raw['id'] = $id;
            $raw['tier'] = $tier;
            $raw['type'] = $type;
            $raw['is_read'] = $isRead;
            $raw['is_snoozed'] = $isSnoozed;
            $raw['snoozed_until'] = $snoozedUntil;
            $raw['first_seen'] = $firstSeen > 0 ? $firstSeen : (int) ($raw['timestamp'] ?? 0);
            $raw['dismissed'] = false;
            $raw['needs_action'] = ($tier === 1 || $tier === 2);
            $raw['counts_for_badge'] = !$isRead && !$isSnoozed && ($tier === 1 || $tier === 2);
            $items[] = $raw;
        }

        // Prefer first-seen (stable per user); API timestamps reset on each feed fetch.
        usort($items, static function (array $a, array $b): int {
            $byFirstSeen = ((int) ($b['first_seen'] ?? 0)) <=> ((int) ($a['first_seen'] ?? 0));
            if ($byFirstSeen !== 0) {
                return $byFirstSeen;
            }
            return ((int) ($b['timestamp'] ?? 0)) <=> ((int) ($a['timestamp'] ?? 0));
        });

        $badge = 0;
        $unread = 0;
        $needsAction = 0;
        foreach ($items as $item) {
            if (!empty($item['counts_for_badge'])) {
                $badge++;
            }
            // Unread counter matches the bell: tier 1–2 only (exclude info e.g. new_version).
            if (empty($item['is_read']) && !empty($item['needs_action'])) {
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

    /**
     * Dismiss notifications first seen before local start-of-today.
     * Same-day items are kept so users do not miss fresh alerts.
     *
     * @return array{cleared: int, kept_today: int}
     */
    public function clearOlderThanToday(int $backendUserId): array
    {
        $presentation = $this->presentForUser($backendUserId);
        $states = $this->stateRepository->getStatesForUser($backendUserId);
        $startOfToday = (new \DateTimeImmutable('today'))->getTimestamp();
        $toClear = [];
        $keptToday = 0;

        foreach ($presentation['items'] as $item) {
            $id = trim((string) ($item['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $firstSeen = (int) ($states[$id]['crdate'] ?? 0);
            if ($firstSeen <= 0) {
                $firstSeen = time();
            }
            if ($firstSeen >= $startOfToday) {
                $keptToday++;
                continue;
            }
            $toClear[] = $id;
        }

        $cleared = $this->stateRepository->dismissMany($backendUserId, $toClear);
        return [
            'cleared' => $cleared,
            'kept_today' => $keptToday,
        ];
    }

    /**
     * @param array<string,mixed> $item
     * @return array<string,mixed>
     */
    private function localizeItem(array $item, string $type): array
    {
        if ($type === '' || !isset(self::MESSAGE_ARGS[$type])) {
            return $item;
        }

        $title = $this->translate('status.signal.' . $type . '.title');
        if ($title !== '') {
            $item['title'] = $title;
        }

        $messageTemplate = $this->translate('status.signal.' . $type . '.message');
        if ($messageTemplate !== '') {
            $args = $this->messageArguments($item, $type);
            $item['message'] = $args === []
                ? $messageTemplate
                : sprintf($messageTemplate, ...$args);
        }

        $actionLabel = $this->translate('status.signal.' . $type . '.action');
        if ($actionLabel !== '' && isset($item['primary_action']) && is_array($item['primary_action'])) {
            $item['primary_action']['label'] = $actionLabel;
        }

        return $item;
    }

    /**
     * @param array<string,mixed> $item
     * @return list<string|int>
     */
    private function messageArguments(array $item, string $type): array
    {
        $meta = is_array($item['meta'] ?? null) ? $item['meta'] : [];
        $product = (string) ($item['product_title'] ?? $item['product'] ?? '');
        $out = [];
        foreach (self::MESSAGE_ARGS[$type] as $key) {
            $out[] = match ($key) {
                'product' => $product,
                'date' => (string) ($meta['date'] ?? ''),
                'limit' => (string) ($meta['limit'] ?? ''),
                'version' => (string) ($meta['version'] ?? $item['primary_action']['params']['version'] ?? ''),
                'latest' => (string) ($meta['latest_version'] ?? $item['primary_action']['params']['version'] ?? ''),
                default => '',
            };
        }
        return $out;
    }

    private function translate(string $key): string
    {
        $lang = $GLOBALS['LANG'] ?? null;
        if (!$lang instanceof LanguageService) {
            return '';
        }
        $value = trim($lang->sL(self::LLL . $key));
        // sL returns the LLL path when missing — treat as empty.
        if ($value === '' || str_starts_with($value, 'LLL:')) {
            return '';
        }
        return $value;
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
