<?php

declare(strict_types=1);

namespace NITSAN\NsLicense\Domain\Repository;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Per-backend-user Status notification state (read / dismissed / snoozed).
 */
final class StatusStateRepository
{
    public const RETENTION_DAYS = 90;

    /**
     * @return array<string, array{is_read:int, is_dismissed:int, snoozed_until:int, crdate:int}>
     */
    public function getStatesForUser(int $backendUserId): array
    {
        if ($backendUserId <= 0) {
            return [];
        }

        $qb = $this->getConnection()->createQueryBuilder();
        $rows = $qb->select('notification_id', 'is_read', 'is_dismissed', 'snoozed_until', 'crdate')
            ->from('ns_license_status_state')
            ->where(
                $qb->expr()->eq('backend_user_id', $qb->createNamedParameter($backendUserId, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAllAssociative();

        $map = [];
        foreach ($rows as $row) {
            $id = (string) ($row['notification_id'] ?? '');
            if ($id === '') {
                continue;
            }
            $map[$id] = [
                'is_read' => (int) ($row['is_read'] ?? 0),
                'is_dismissed' => (int) ($row['is_dismissed'] ?? 0),
                'snoozed_until' => (int) ($row['snoozed_until'] ?? 0),
                'crdate' => (int) ($row['crdate'] ?? 0),
            ];
        }
        return $map;
    }

    /**
     * Record first sighting of feed IDs without changing read/dismiss flags.
     * Used so "clear older" can protect notifications first seen today.
     *
     * @param list<string> $notificationIds
     */
    public function ensureFirstSeen(int $backendUserId, array $notificationIds): void
    {
        foreach ($notificationIds as $id) {
            $id = trim((string) $id);
            if ($id !== '') {
                $this->ensureRow($backendUserId, $id);
            }
        }
    }

    /**
     * @param list<string> $notificationIds
     */
    public function dismissMany(int $backendUserId, array $notificationIds): int
    {
        $count = 0;
        foreach ($notificationIds as $id) {
            $id = trim((string) $id);
            if ($id === '') {
                continue;
            }
            $this->dismiss($backendUserId, $id);
            $count++;
        }
        return $count;
    }

    public function markRead(int $backendUserId, string $notificationId): void
    {
        $this->upsertFlag($backendUserId, $notificationId, 'is_read', 1);
    }

    public function markAllRead(int $backendUserId, array $notificationIds): void
    {
        foreach ($notificationIds as $id) {
            $id = trim((string) $id);
            if ($id !== '') {
                $this->markRead($backendUserId, $id);
            }
        }
    }

    public function dismiss(int $backendUserId, string $notificationId): void
    {
        $this->upsertFlag($backendUserId, $notificationId, 'is_dismissed', 1);
        $this->upsertFlag($backendUserId, $notificationId, 'is_read', 1);
    }

    public function snooze(int $backendUserId, string $notificationId, int $untilTimestamp): void
    {
        $this->ensureRow($backendUserId, $notificationId);
        $this->getConnection()->update(
            'ns_license_status_state',
            [
                'snoozed_until' => $untilTimestamp,
                'is_read' => 1,
                'tstamp' => time(),
            ],
            [
                'backend_user_id' => $backendUserId,
                'notification_id' => $notificationId,
            ]
        );
    }

    public function purgeOlderThanRetention(): int
    {
        $cutoff = time() - (self::RETENTION_DAYS * 86400);
        return (int) $this->getConnection()->createQueryBuilder()
            ->delete('ns_license_status_state')
            ->where('tstamp < :cutoff')
            ->setParameter('cutoff', $cutoff, Connection::PARAM_INT)
            ->executeStatement();
    }

    private function upsertFlag(int $backendUserId, string $notificationId, string $column, int $value): void
    {
        $notificationId = trim($notificationId);
        if ($backendUserId <= 0 || $notificationId === '') {
            return;
        }
        $this->ensureRow($backendUserId, $notificationId);
        $allowed = ['is_read', 'is_dismissed'];
        if (!in_array($column, $allowed, true)) {
            return;
        }
        $this->getConnection()->update(
            'ns_license_status_state',
            [
                $column => $value,
                'tstamp' => time(),
            ],
            [
                'backend_user_id' => $backendUserId,
                'notification_id' => $notificationId,
            ]
        );
    }

    private function ensureRow(int $backendUserId, string $notificationId): void
    {
        $conn = $this->getConnection();
        $existing = $conn->createQueryBuilder()
            ->select('uid')
            ->from('ns_license_status_state')
            ->where('backend_user_id = :uid')
            ->andWhere('notification_id = :nid')
            ->setParameter('uid', $backendUserId, Connection::PARAM_INT)
            ->setParameter('nid', $notificationId)
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        if ($existing) {
            return;
        }

        $now = time();
        $conn->insert('ns_license_status_state', [
            'backend_user_id' => $backendUserId,
            'notification_id' => $notificationId,
            'is_read' => 0,
            'is_dismissed' => 0,
            'snoozed_until' => 0,
            'crdate' => $now,
            'tstamp' => $now,
        ]);
    }

    private function getConnection(): Connection
    {
        return GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('ns_license_status_state');
    }
}
