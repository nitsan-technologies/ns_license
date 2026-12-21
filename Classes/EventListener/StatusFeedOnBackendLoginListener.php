<?php

declare(strict_types=1);

namespace NITSAN\NsLicense\EventListener;

use NITSAN\NsLicense\Domain\Repository\StatusStateRepository;
use NITSAN\NsLicense\Service\Status\StatusFeedFetchService;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Authentication\Event\AfterUserLoggedInEvent;

/**
 * Refresh Status feed after a real backend login (systemMaintainer only),
 * at most once every 4 days — same cache-TTL idea as core Dashboard RssWidget.
 */
final class StatusFeedOnBackendLoginListener
{
    public function __construct(
        private readonly StatusFeedFetchService $fetchService,
        private readonly StatusStateRepository $stateRepository,
    ) {
    }

    public function __invoke(AfterUserLoggedInEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof BackendUserAuthentication) {
            return;
        }
        // Use the event user (login may not have finished wiring $GLOBALS['BE_USER'] yet).
        if (!$user->isSystemMaintainer()) {
            return;
        }

        $result = $this->fetchService->fetchAndCacheIfDue();
        if ($result['skipped']) {
            return;
        }

        // Opportunistic cleanup of old per-user state.
        $this->stateRepository->purgeOlderThanRetention();
    }
}
