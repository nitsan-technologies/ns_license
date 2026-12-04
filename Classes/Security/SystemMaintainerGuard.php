<?php

declare(strict_types=1);

namespace NITSAN\NsLicense\Security;

use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\JsonResponse;

/**
 * Backend Ajax routes must not rely on a logged-in user alone.
 * The license module is registered for system maintainers; these checks repeat that rule.
 */
final class SystemMaintainerGuard
{
    public static function isSystemMaintainer(): bool
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;

        return $backendUser instanceof BackendUserAuthentication
            && $backendUser->isSystemMaintainer();
    }

    public static function denyAsJson(): ?JsonResponse
    {
        if (self::isSystemMaintainer()) {
            return null;
        }

        return new JsonResponse([
            'success' => false,
            'message' => 'Forbidden',
        ], 403);
    }
}
