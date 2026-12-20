<?php
return [
    'pluginVersion' => 'v1.0.1',
    'pluginName' => 'zenX Abandoned Cart',
    'pluginDescription' => 'Automatic abandoned-cart reminder emails with owner-approved settings: sequence delays, editable subject/body templates, optional existing coupon, sender/reply-to, test send, dry-run recipient list, opt-outs, history, and a CLI cron runner. Sending stays off until a dry run is reviewed and approved.',
    'pluginAuthor' => 'JNS Flooring and Supplies',
    'pluginId' => 0,
    'pluginHomePage' => 'https://github.com/jimmieJNS/zenx-abandoned-cart',
    'changelog' => 'v1.0.1 Auto-delete send history older than merchant-set days (default 14, 0=off) on admin load and hourly cron; history rows only, audit count in settings. v1.0.0 Initial release.',
    'github_repo' => 'https://github.com/jimmieJNS/zenx-abandoned-cart',
    'zcVersions' => ['v2.2.0', 'v2.2.1', 'v2.2.2'],
    'pluginGroups' => [],
    'removesOldVersions' => true,
];
