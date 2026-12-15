<?php

if (cfr('ROOT')) {
    $cacheInfo = new CacheInfo();

    //ajax data loaders
    // Cache keys info
    if (ubRouting::checkGet($cacheInfo::ROUTE_INFO)) {
        die($cacheInfo->renderKeysList());
    }
    // Cache keys and data info
    if (ubRouting::checkGet($cacheInfo::ROUTE_DATA)) {
        die($cacheInfo->renderKeysList(true));
    }
    //cache key data preview 
    if (ubRouting::checkGet($cacheInfo::ROUTE_VIEW)) {
        die($cacheInfo->renderKeyView(ubRouting::get($cacheInfo::ROUTE_VIEW)));
    }
    // Clear cache
    if (ubRouting::checkGet($cacheInfo::ROUTE_CLEAR)) {
        die($cacheInfo->clearAll());
    }
    //memcached stats
    if (ubRouting::checkGet($cacheInfo::ROUTE_MEMCACHED)) {
        die($cacheInfo->renderMemcachedStats());
    }
    //redis stats
    if (ubRouting::checkGet($cacheInfo::ROUTE_REDIS)) {
        die($cacheInfo->renderRedisStats());
    }
    //cache key destroy
    if (ubRouting::checkGet($cacheInfo::ROUTE_DELETE)) {
        die($cacheInfo->destroyKey(ubRouting::get($cacheInfo::ROUTE_DELETE)));
    }

    show_window(__('Cache information'), $cacheInfo->render());
    zb_BillingStats(true);
} else {
    show_error(__('Access denied'));
}
