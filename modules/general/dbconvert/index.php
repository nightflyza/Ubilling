<?php

if (cfr('ROOT')) {
    $dbConvert = new DbConvert();

    show_window('', $dbConvert->renderControls());

    if (ubRouting::checkPost($dbConvert::ROUTE_DO)) {
        show_window(__('Database conversion'), $dbConvert->generateDump());
        if ($dbConvert->hasQueriesPreview()) {
            show_window(__('All conversion queries'), $dbConvert->renderQueriesPreview());
        }
    } else {
        show_window(__('Database conversion'), $dbConvert->renderIntro());
    }

    zb_BillingStats(true);
} else {
    show_error(__('Access denied'));
}
