<?php

if (cfr('ROOT')) {
    $dbInfo = new DbInfo();

    //ajax data loaders
    //database check
    if (ubRouting::checkGet($dbInfo::ROUTE_CHECK)) {
        die(wf_tag('table', false, 'sortable', 'width="100%" border="0"') . $dbInfo->renderCheck() . wf_tag('table', true));
    }
    //database fix
    if (ubRouting::checkGet($dbInfo::ROUTE_REPAIR)) {
        die($dbInfo->repairTable(ubRouting::get($dbInfo::ROUTE_REPAIR)));
    }
    //database stats
    if (ubRouting::checkGet($dbInfo::ROUTE_STATS)) {
        die(wf_tag('table', false, 'sortable', 'width="100%" border="0"') . $dbInfo->renderStats() . wf_tag('table', true));
    }
    //database performance
    if (ubRouting::checkGet($dbInfo::ROUTE_PERF)) {
        die($dbInfo->renderPerformance());
    }

    show_window(__('MySQL database info'), $dbInfo->render());
    zb_BillingStats(true);
} else {
    show_error(__('Access denied'));
}
