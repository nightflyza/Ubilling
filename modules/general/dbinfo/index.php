<?php

if (cfr('ROOT')) {
    $dbInfo = new DbInfo();

    //ajax data loaders
    //database check
    if (ubRouting::checkGet($dbInfo::ROUTE_CHECK)) {
        die($dbInfo->renderCheck());
    }
    //database fix
    if (ubRouting::checkGet($dbInfo::ROUTE_REPAIR)) {
        die($dbInfo->repairTable(ubRouting::get($dbInfo::ROUTE_REPAIR)));
    }
    //database stats
    if (ubRouting::checkGet($dbInfo::ROUTE_STATS)) {
        die($dbInfo->renderStats());
    }

    show_window(__('MySQL database info'), $dbInfo->render());
    zb_BillingStats(true);
} else {
    show_error(__('Access denied'));
}
