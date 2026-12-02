<?php

declare(strict_types=1);

use VeraTag\Concrete\Contract\JsonEncoder;

$package = \Concrete\Core\Package\Package::getByHandle('veratag');
$base = '/packages/veratag';
$config = [
    'restApiBaseUrl' => '/veratag/admin/v1/',
    'settingsPageUrl' => '/dashboard/veratag/settings',
    'iconsBaseUrl' => $base . '/assets/icons/',
    'statusIcons' => ['failure' => $base . '/assets/icons/l/circle-x.svg', 'success' => $base . '/assets/icons/l/circle-check-big.svg'],
    'wordmarkUrl' => $base . '/assets/logos/veratag/vera-tag-wordmark.svg',
    'adminAuthHeaderName' => 'X-CCM-Token',
    'adminAuthToken' => $veratagToken,
    'assetBaseUrl' => $base . '/assets',
    'currentPage' => $veratagPage,
    'currentUserDisplayName' => $veratagUserName,
    'cmsDisplayName' => 'Concrete CMS',
    'artifactKind' => 'package',
    'channelDashboardUrl' => $veratagDashboardBaseUrl,
    'formIcons' => ['selectChevron' => $base . '/assets/icons/l/chevron-down.svg', 'server' => $base . '/assets/icons/l/server.svg', 'userRound' => $base . '/assets/icons/l/user-round.svg'],
    'userLanguage' => 'en',
];
?>
<div id="veratag-admin-root"></div>
<script>window.veratagAdminConfig = <?= JsonEncoder::encode($config) ?>;</script>
<link rel="stylesheet" href="<?= $base ?>/assets/admin/veratag-admin-ui.css" />
<style>
/* Concrete recolours paragraphs and headings by element, for a dark dashboard when the browser prefers dark. The
   vera[tag] screens are always light, so their own colours are restated with the two IDs needed to win. */
div#ccm-dashboard-content #veratag-admin-root :where(p, h1, h2, h3, h4, h5, h6) {
    color: var(--veratag-color-text-primary);
    border-bottom: 0;
}
div#ccm-dashboard-content #veratag-admin-root :is(.veratag-panel__title, .veratag-content-overview-section__title,
    .veratag-render-script-status-section__title) {
    color: var(--veratag-color-text-heading);
}
div#ccm-dashboard-content #veratag-admin-root :is(.veratag-panel__text, .veratag-content-overview-section__description,
    .veratag-render-script-status-section__description, .veratag-input-select__hint, .veratag-input-text__hint) {
    color: var(--veratag-color-text-secondary);
}
div#ccm-dashboard-content #veratag-admin-root :is(.veratag-input-select__error, .veratag-input-text__error) {
    color: var(--veratag-color-text-red);
}
div#ccm-dashboard-content #veratag-admin-root .veratag-content-overview-section__content-text {
    color: var(--veratag-grid-text-primary);
}
</style>
<script type="module" src="<?= $base ?>/assets/admin/veratag-admin-ui.js"></script>
