<?php

declare(strict_types=1);

namespace NITSAN\NsLicense\Toolbar;

use NITSAN\NsLicense\Security\SystemMaintainerGuard;
use NITSAN\NsLicense\Service\Status\StatusFeedPresenter;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Toolbar\RequestAwareToolbarItemInterface;
use TYPO3\CMS\Backend\Toolbar\ToolbarItemInterface;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * T3Planet Status bell in the global backend toolbar.
 * getItem() / getDropDown() must never perform network I/O.
 */
final class StatusToolbarItem implements ToolbarItemInterface, RequestAwareToolbarItemInterface
{
    private ServerRequestInterface $request;

    public function __construct(
        private readonly BackendViewFactory $backendViewFactory,
        private readonly StatusFeedPresenter $statusFeedPresenter,
    ) {
    }

    public function setRequest(ServerRequestInterface $request): void
    {
        $this->request = $request;
    }

    public function checkAccess(): bool
    {
        return SystemMaintainerGuard::isSystemMaintainer();
    }

    public function getItem(): string
    {
        $presentation = $this->present();
        $badgeCount = (int) ($presentation['badge_count'] ?? 0);
        $overflow = !empty($presentation['badge_overflow']);
        $badgeLabel = $overflow ? '99+' : (string) $badgeCount;

        $lang = $this->getLanguageService();
        $accessibleName = $badgeCount > 0
            ? sprintf(
                $lang->sL('LLL:EXT:ns_license/Resources/Private/Language/locallang.xlf:status.toolbar.unread') ?: '%s unread licence alerts',
                $badgeLabel
            )
            : ($lang->sL('LLL:EXT:ns_license/Resources/Private/Language/locallang.xlf:status.toolbar.none') ?: 'Licence alerts, none unread');

        $this->includeToolbarAssets();

        $view = $this->backendViewFactory->create($this->request, ['nitsan/ns-license']);
        $view->assignMultiple([
            'badgeLabel' => $badgeLabel,
            'showBadge' => $badgeCount > 0,
            'accessibleName' => $accessibleName,
            'title' => $lang->sL('LLL:EXT:ns_license/Resources/Private/Language/locallang.xlf:status.toolbar.title') ?: 'Licence alerts',
        ]);
        return $view->render('Toolbar/StatusItem');
    }

    /**
     * Load toolbar assets from PHP so v12–v14 share one path (no Fluid asset ViewHelper split).
     */
    private function includeToolbarAssets(): void
    {
        $pageRenderer = GeneralUtility::makeInstance(PageRenderer::class);
        $pageRenderer->loadJavaScriptModule('@nitsan/ns-license/status-toolbar.js');

        // Core badge sits above the bell on 13/14 and clips at the top of the bar.
        if ((new Typo3Version())->getMajorVersion() >= 13) {
            $pageRenderer->addCssFile('EXT:ns_license/Resources/Public/css/status-toolbar.css');
        }
    }

    public function hasDropDown(): bool
    {
        return true;
    }

    public function getDropDown(): string
    {
        $presentation = $this->present();
        // Same set as the bell badge (all unread); Status tab All keeps read + unread.
        $badgeItems = array_values(array_filter(
            $presentation['items'] ?? [],
            static fn(array $item): bool => !empty($item['counts_for_badge'])
        ));
        $items = array_slice($badgeItems, 0, StatusFeedPresenter::TOOLBAR_PREVIEW_LIMIT);
        $uriBuilder = GeneralUtility::makeInstance(UriBuilder::class);
        $moduleUrl = (string) $uriBuilder->buildUriFromRoute('nitsan_nslicensemodule', ['statusTab' => 1]);

        $view = $this->backendViewFactory->create($this->request, ['nitsan/ns-license']);
        $view->assignMultiple([
            'items' => $items,
            'badgeCount' => (int) ($presentation['badge_count'] ?? 0),
            'stale' => !empty($presentation['stale']),
            'moduleUrl' => $moduleUrl,
            'composerUpdateSuppressed' => !empty($presentation['composer_update_suppressed']),
        ]);
        return $view->render('Toolbar/StatusDropDown');
    }

    public function getAdditionalAttributes(): array
    {
        // Only class survives AttributesViewHelper on all branches; put data-* in getItem().
        return [
            'class' => 't3js-ns-license-status-toolbar',
        ];
    }

    public function getIndex(): int
    {
        return 50;
    }

    /**
     * @return array<string,mixed>
     */
    private function present(): array
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        $uid = $user instanceof BackendUserAuthentication ? (int) $user->user['uid'] : 0;
        return $this->statusFeedPresenter->presentForUser($uid);
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
