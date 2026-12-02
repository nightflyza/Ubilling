<?php

if (cfr('REPORTFINANCE')) {
    $reportFinance = new ReportFinance();
    $reportFinance->render();
    zb_BillingStats(true);
} else {
    show_error(__('You cant control this module'));
}
