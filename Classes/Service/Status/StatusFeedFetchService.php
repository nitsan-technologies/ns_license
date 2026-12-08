<?php

declare(strict_types=1);

namespace NITSAN\NsLicense\Service\Status;

use NITSAN\NsLicense\Domain\Repository\NsLicenseRepository;
use NITSAN\NsLicense\Service\ComposerApiClient;
use NITSAN\NsLicense\Service\LicenseService;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Fetches Status feed from composer API into local cache.
 * Never called from toolbar render — login listener (throttled) is the customer path.
 */
final class StatusFeedFetchService
{
    private const TIMEOUT_SECONDS = 8;

    public function __construct(
        private readonly ComposerApiClient $composerApiClient,
        private readonly LicenseService $licenseService,
        private readonly StatusFeedCacheService $cacheService,
        private readonly NsLicenseRepository $nsLicenseRepository,
    ) {
    }

    /**
     * Fetch only when cache is empty or older than {@see StatusFeedCacheService::REFRESH_INTERVAL_SECONDS}.
     *
     * @return array{ok:bool, skipped:bool, item_count:int, stale:bool, message:string}
     */
    public function fetchAndCacheIfDue(?string $domainOverride = null): array
    {
        if (!$this->cacheService->isRefreshDue()) {
            $current = $this->cacheService->get();
            return [
                'ok' => true,
                'skipped' => true,
                'item_count' => count($current['items'] ?? []),
                'stale' => (bool) ($current['stale'] ?? false),
                'message' => 'Status feed still fresh (within 4-day window)',
            ];
        }

        $result = $this->fetchAndCache($domainOverride);
        $result['skipped'] = false;
        return $result;
    }

    /**
     * @return array{ok:bool, skipped?:bool, item_count:int, stale:bool, message:string}
     */
    public function fetchAndCache(?string $domainOverride = null): array
    {
        $domain = $domainOverride !== null && $domainOverride !== ''
            ? $domainOverride
            : $this->licenseService->getHttpHost();

        $body = [
            'domain' => $domain,
            'composer_mode' => Environment::isComposerMode() ? 'composer' : 'classic',
            'typo3_version' => (string) GeneralUtility::makeInstance(Typo3Version::class)->getMajorVersion(),
            'products' => $this->buildProductsPayload(),
        ];
        $rawBody = json_encode($body, JSON_THROW_ON_ERROR);
        $url = $this->licenseService->getApiBaseUrl() . 'GetStatusFeed.php';

        try {
            $headers = array_merge(
                ['Content-Type' => 'application/json'],
                $this->licenseService->buildSignedHeaders($rawBody)
            );
            $decoded = $this->composerApiClient->requestJsonArray($url, 'POST', [
                'headers' => $headers,
                'body' => $rawBody,
                'timeout' => self::TIMEOUT_SECONDS,
                'connect_timeout' => 3,
                'http_errors' => false,
            ]);
        } catch (\Throwable $e) {
            $this->cacheService->markStale();
            return [
                'ok' => false,
                'item_count' => count($this->cacheService->get()['items'] ?? []),
                'stale' => true,
                'message' => 'Fetch failed: ' . $e->getMessage(),
            ];
        }

        if (!is_array($decoded) || ($decoded['status'] ?? false) !== true) {
            $this->cacheService->markStale();
            return [
                'ok' => false,
                'item_count' => count($this->cacheService->get()['items'] ?? []),
                'stale' => true,
                'message' => 'Invalid status feed response',
            ];
        }

        $items = $decoded['items'] ?? [];
        if (!is_array($items)) {
            $items = [];
        }
        $generatedAt = (int) ($decoded['generated_at'] ?? time());
        $this->cacheService->store(array_values($items), $generatedAt, $domain, false);

        return [
            'ok' => true,
            'item_count' => count($items),
            'stale' => false,
            'message' => 'Status feed cached',
        ];
    }

    /**
     * @return list<array{extension_key:string,version:string,license_key:string}>
     */
    private function buildProductsPayload(): array
    {
        $rows = $this->nsLicenseRepository->fetchData();
        $packageManager = GeneralUtility::makeInstance(PackageManager::class);
        $products = [];
        foreach ($rows as $row) {
            $extensionKey = trim((string) ($row['extension_key'] ?? ''));
            if ($extensionKey === '') {
                continue;
            }
            $version = '';
            try {
                if ($packageManager->isPackageActive($extensionKey)) {
                    $version = (string) $packageManager->getPackage($extensionKey)->getPackageMetaData()->getVersion();
                }
            } catch (\Throwable) {
                $version = (string) ($row['version'] ?? '');
            }
            $products[] = [
                'extension_key' => $extensionKey,
                'version' => $version !== '' ? $version : (string) ($row['version'] ?? ''),
                'license_key' => (string) ($row['license_key'] ?? ''),
            ];
        }
        return $products;
    }

}
