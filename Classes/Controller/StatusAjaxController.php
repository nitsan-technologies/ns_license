<?php

declare(strict_types=1);

namespace NITSAN\NsLicense\Controller;

use NITSAN\NsLicense\Domain\Repository\StatusStateRepository;
use NITSAN\NsLicense\Security\SystemMaintainerGuard;
use NITSAN\NsLicense\Service\Status\StatusFeedPresenter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\JsonResponse;

/**
 * Status Ajax endpoints. Poll route uses skipSessionUpdate so background refresh
 * does not keep backend sessions alive forever. Feed fetch runs on maintainer login (4-day throttle).
 */
final class StatusAjaxController
{
    public function __construct(
        private readonly StatusFeedPresenter $presenter,
        private readonly StatusStateRepository $stateRepository,
    ) {
    }

    public function dropdownAction(ServerRequestInterface $request): ResponseInterface
    {
        $deny = SystemMaintainerGuard::denyAsJson();
        if ($deny !== null) {
            return $deny;
        }

        $presentation = $this->presenter->presentForUser($this->backendUserId());
        // Same preview set as StatusToolbarItem::getDropDown() (all unread / badge items).
        $badgeItems = array_values(array_filter(
            $presentation['items'],
            static fn(array $item): bool => !empty($item['counts_for_badge'])
        ));
        $items = array_slice($badgeItems, 0, StatusFeedPresenter::TOOLBAR_PREVIEW_LIMIT);

        return new JsonResponse([
            'success' => true,
            'badge_count' => $presentation['badge_count'],
            'badge_overflow' => $presentation['badge_overflow'] ?? false,
            'unread_count' => $presentation['unread_count'],
            'stale' => $presentation['stale'],
            'fetched_at' => $presentation['fetched_at'],
            'items' => $items,
            'composer_update_suppressed' => $presentation['composer_update_suppressed'],
        ]);
    }

    public function listAction(ServerRequestInterface $request): ResponseInterface
    {
        $deny = SystemMaintainerGuard::denyAsJson();
        if ($deny !== null) {
            return $deny;
        }

        return new JsonResponse([
            'success' => true,
            ...$this->presenter->presentForUser($this->backendUserId()),
        ]);
    }

    public function markReadAction(ServerRequestInterface $request): ResponseInterface
    {
        $deny = SystemMaintainerGuard::denyAsJson();
        if ($deny !== null) {
            return $deny;
        }

        $payload = $this->jsonBody($request);
        $id = trim((string) ($payload['id'] ?? $request->getQueryParams()['id'] ?? ''));
        if ($id === '') {
            return new JsonResponse(['success' => false, 'message' => 'Missing id'], 400);
        }
        $this->stateRepository->markRead($this->backendUserId(), $id);
        return new JsonResponse(['success' => true]);
    }

    public function markAllReadAction(ServerRequestInterface $request): ResponseInterface
    {
        $deny = SystemMaintainerGuard::denyAsJson();
        if ($deny !== null) {
            return $deny;
        }

        $presentation = $this->presenter->presentForUser($this->backendUserId());
        $ids = array_map(static fn(array $item): string => (string) ($item['id'] ?? ''), $presentation['items']);
        $this->stateRepository->markAllRead($this->backendUserId(), $ids);
        return new JsonResponse(['success' => true]);
    }

    public function dismissAction(ServerRequestInterface $request): ResponseInterface
    {
        $deny = SystemMaintainerGuard::denyAsJson();
        if ($deny !== null) {
            return $deny;
        }

        $payload = $this->jsonBody($request);
        $id = trim((string) ($payload['id'] ?? ''));
        if ($id === '') {
            return new JsonResponse(['success' => false, 'message' => 'Missing id'], 400);
        }

        $presentation = $this->presenter->presentForUser($this->backendUserId());
        foreach ($presentation['items'] as $item) {
            if ((string) ($item['id'] ?? '') !== $id) {
                continue;
            }
            // Allow delete for any inbox item (same as clear-older). Live conditions may return after refresh.
            $this->stateRepository->dismiss($this->backendUserId(), $id);
            return new JsonResponse(['success' => true]);
        }

        return new JsonResponse(['success' => false, 'message' => 'Item not found'], 404);
    }

    public function dismissManyAction(ServerRequestInterface $request): ResponseInterface
    {
        $deny = SystemMaintainerGuard::denyAsJson();
        if ($deny !== null) {
            return $deny;
        }

        $payload = $this->jsonBody($request);
        $requested = $payload['ids'] ?? [];
        if (!is_array($requested) || $requested === []) {
            return new JsonResponse(['success' => false, 'message' => 'Missing ids'], 400);
        }

        $wanted = [];
        foreach ($requested as $id) {
            $id = trim((string) $id);
            if ($id !== '') {
                $wanted[$id] = true;
            }
        }
        if ($wanted === []) {
            return new JsonResponse(['success' => false, 'message' => 'Missing ids'], 400);
        }

        $presentation = $this->presenter->presentForUser($this->backendUserId());
        $toDismiss = [];
        foreach ($presentation['items'] as $item) {
            $id = (string) ($item['id'] ?? '');
            if ($id !== '' && isset($wanted[$id])) {
                $toDismiss[] = $id;
            }
        }
        if ($toDismiss === []) {
            return new JsonResponse(['success' => false, 'message' => 'Item not found'], 404);
        }

        $deleted = $this->stateRepository->dismissMany($this->backendUserId(), $toDismiss);
        return new JsonResponse(['success' => true, 'deleted' => $deleted]);
    }

    public function clearOlderAction(ServerRequestInterface $request): ResponseInterface
    {
        $deny = SystemMaintainerGuard::denyAsJson();
        if ($deny !== null) {
            return $deny;
        }

        $result = $this->presenter->clearOlderThanToday($this->backendUserId());
        return new JsonResponse([
            'success' => true,
            'cleared' => $result['cleared'],
            'kept_today' => $result['kept_today'],
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private function jsonBody(ServerRequestInterface $request): array
    {
        $parsed = $request->getParsedBody();
        if (is_array($parsed)) {
            return $parsed;
        }
        $raw = (string) $request->getBody();
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function backendUserId(): int
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        return $user instanceof BackendUserAuthentication ? (int) ($user->user['uid'] ?? 0) : 0;
    }
}
