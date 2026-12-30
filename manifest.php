<?php
return [
    'pluginVersion' => 'v1.0.3',
    'pluginName' => 'zenX Abandoned Cart',
    'pluginDescription' => 'Automatic abandoned-cart reminder emails with owner-approved settings: sequence delays, editable subject/body templates, optional existing coupon, sender/reply-to, test send, dry-run recipient list, opt-outs, history, and a CLI cron runner. Sending stays off until a dry run is reviewed and approved.',
    'pluginAuthor' => 'JNS Flooring and Supplies',
    'pluginId' => 0,
    'pluginHomePage' => 'https://github.com/jimmieJNS/zenx-abandoned-cart',
    'changelog' => 'v1.0.3 2026-12-30: direct-access guards on plugin PHP files (typing a plugin file URL now shows Illegal Access instead of a server error); uninstall configuration-group cleanup. v1.0.2 2026-12-23: Zen Cart 2.0.0-2.2.3 compatibility (PHP 8.0 or later; Zen Cart 2.2.x itself requires PHP 8.2+). Installer no longer requires the ScriptedInstallHelpers added in 2.0.1 / changed in 2.1.0, and executeUpgrade signature matches the 2.0.x parent class. No settings, data or feature changes. v1.0.1 Auto-delete send history older than merchant-set days (default 14, 0=off) on admin load and hourly cron; history rows only, audit count in settings. v1.0.0 Initial release.',
    'github_repo' => 'https://github.com/jimmieJNS/zenx-abandoned-cart',
    'zcVersions' => ['v200', 'v201', 'v210', 'v221', 'v222', 'v223'],
    'pluginGroups' => [],
    'removesOldVersions' => true,
];
