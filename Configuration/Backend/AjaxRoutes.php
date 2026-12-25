<?php

use NITSAN\NsLicense\Controller\AllLicensesAjaxController;
use NITSAN\NsLicense\Controller\NsLicenseModuleController;
use NITSAN\NsLicense\Controller\StatusAjaxController;

/**
 * Every route inherits the license module permission (systemMaintainer).
 * Without inheritAccessFromModule, TYPO3 only requires a logged-in backend user.
 */
$inheritAccessFromModule = 'nitsan_nslicensemodule';

return [
    'add_domain' => [
        'path' => '/license/add-domain',
        'target' => NsLicenseModuleController::class . '::addDomainAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'delete_domain' => [
        'path' => '/license/delete-domain',
        'target' => NsLicenseModuleController::class . '::deleteDomainAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'update_domain' => [
        'path' => '/license/update-domain',
        'target' => NsLicenseModuleController::class . '::updateDomainAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'fetch_data' => [
        'path' => '/license/fetch-data',
        'target' => NsLicenseModuleController::class . '::fetchDataAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'catalog_product_detail' => [
        'path' => '/license/catalog-product-detail',
        'target' => NsLicenseModuleController::class . '::getCatalogProductDetailAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'get_products' => [
        'path' => '/license/get-products',
        'target' => NsLicenseModuleController::class . '::getProductsAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'start_trial' => [
        'path' => '/license/start-trial',
        'target' => NsLicenseModuleController::class . '::startTrialAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'verify_trial_otp' => [
        'path' => '/license/verify-trial-otp',
        'target' => NsLicenseModuleController::class . '::verifyTrialOtpAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'send_license_email_otp' => [
        'path' => '/license/send-license-email-otp',
        'target' => AllLicensesAjaxController::class . '::sendLicenseEmailOtpAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'verify_license_email_otp' => [
        'path' => '/license/verify-license-email-otp',
        'target' => AllLicensesAjaxController::class . '::verifyLicenseEmailOtpAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'get_licenses_by_email' => [
        'path' => '/license/get-licenses-by-email',
        'target' => AllLicensesAjaxController::class . '::getLicensesByEmailAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'clear_all_licenses_session' => [
        'path' => '/license/clear-all-licenses-session',
        'target' => AllLicensesAjaxController::class . '::clearAllLicensesSessionAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'prepare_checkout' => [
        'path' => '/license/prepare-checkout',
        'target' => NsLicenseModuleController::class . '::prepareCheckoutAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'resolve_purchase_token' => [
        'path' => '/license/resolve-purchase-token',
        'target' => NsLicenseModuleController::class . '::resolvePurchaseTokenAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'activate_license' => [
        'path' => '/license/activate-license',
        'target' => NsLicenseModuleController::class . '::activateLicenseAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'status_dropdown' => [
        'path' => '/license/status-dropdown',
        'target' => StatusAjaxController::class . '::dropdownAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
        'parameters' => ['skipSessionUpdate' => 1],
    ],
    'status_list' => [
        'path' => '/license/status-list',
        'target' => StatusAjaxController::class . '::listAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
        'parameters' => ['skipSessionUpdate' => 1],
    ],
    'status_mark_read' => [
        'path' => '/license/status-mark-read',
        'target' => StatusAjaxController::class . '::markReadAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'status_mark_all_read' => [
        'path' => '/license/status-mark-all-read',
        'target' => StatusAjaxController::class . '::markAllReadAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'status_dismiss' => [
        'path' => '/license/status-dismiss',
        'target' => StatusAjaxController::class . '::dismissAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'status_dismiss_many' => [
        'path' => '/license/status-dismiss-many',
        'target' => StatusAjaxController::class . '::dismissManyAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
    'status_clear_older' => [
        'path' => '/license/status-clear-older',
        'target' => StatusAjaxController::class . '::clearOlderAction',
        'inheritAccessFromModule' => $inheritAccessFromModule,
    ],
];
