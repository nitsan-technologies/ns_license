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
        $unreadItems = array_values(array_filter(
            $presentation['items'],
            static fn(array $item): bool => empty($item['is_read'])
        ));
        $items = array_slice($unreadItems, 0, 5);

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
            if (empty($item['dismissible'])) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'This item cannot be dismissed while the condition is active.',
                ], 409);
            }
            $this->stateRepository->dismiss($this->backendUserId(), $id);
            return new JsonResponse(['success' => true]);
        }

        return new JsonResponse(['success' => false, 'message' => 'Item not found'], 404);
    }

    public function snoozeAction(ServerRequestInterface $request): ResponseInterface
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
            $tier = (int) ($item['tier'] ?? 0);
            if ($tier === 1 || empty($item['snoozable'])) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'This item cannot be snoozed.',
                ], 409);
            }
            $until = time() + (7 * 86400);
            $this->stateRepository->snooze($this->backendUserId(), $id, $until);
            return new JsonResponse(['success' => true, 'snoozed_until' => $until]);
        }

        return new JsonResponse(['success' => false, 'message' => 'Item not found'], 404);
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
