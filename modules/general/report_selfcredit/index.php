<?php

if (cfr('SCREPORT')) {

    $altCfg = $ubillingConfig->getAlter();
    if ($altCfg['SCREP_ENABLED']) {

    /**
     * I descend into forests long forgotten
     * The naked trees united in perfect
     * Melancholy,
     * And I saw spirits dancing
     * Swirling insane
     * Their knowledge revealed to me
    */

        class ReportSelfCredit {

            protected $data = array();
            protected $chartdata = array();
            protected $tabledata = '';
            protected $curyear = 0;
            protected $yearsumm = 0;
            protected $usertariffs = array();
            protected $usercash = array();
            protected $usercredits = array();
            protected $tariffstats = array();
            protected $yeardata = array();

            public function __construct() {
                //sets display year
                if (wf_CheckPost(array('setyear'))) {
                    $this->curyear = vf($_POST['setyear'], 3);
                } else {
                    $this->curyear = curyear();
                }
            }

            /**
             * Builds sargable payments WHERE for SCFEE rows in a year or month
             *
             * @param string $year
             * @param string $month
             *
             * @return string
             */
            protected function getScFeeDateWhere($year, $month = '') {
                $result = '';
                $year = vf($year, 3);
                if (!empty($year)) {
                    if (!empty($month)) {
                        $month = sprintf('%02d', vf($month, 3));
                        $dateFrom = $year . '-' . $month . '-01 00:00:00';
                        $dateTo = date('Y-m-d H:i:s', strtotime($dateFrom . ' +1 month'));
                    } else {
                        $dateFrom = $year . '-01-01 00:00:00';
                        $dateTo = ($year + 1) . '-01-01 00:00:00';
                    }
                    $result = "`note` = 'SCFEE' AND `date` >= '" . $dateFrom . "' AND `date` < '" . $dateTo . "'";
                }
                return ($result);
            }

            /**
             * parse data from payments table and stores it into protected data prop
             * 
             * @return void
             */
            protected function loadData() {
                $curmonth = date("m");
                $query = "SELECT `id`,`date`,`summ`,`login` FROM `payments` WHERE " . $this->getScFeeDateWhere($this->curyear, $curmonth) . " ORDER BY `id` DESC";
                $alldata = simple_queryall($query);

                if (!empty($alldata)) {
                    foreach ($alldata as $io => $each) {
                        $this->data[$each['id']]['id'] = $each['id'];
                        $this->data[$each['id']]['date'] = $each['date'];
                        $newSum = abs($each['summ']);
                        $this->data[$each['id']]['summ'] = $newSum;
                        $this->data[$each['id']]['login'] = $each['login'];
                    }
                }
            }

            /**
             * Loads tariff, cash and credit only for logins present in current report data
             *
             * @return void
             */
            protected function loadUsersMeta() {
                $this->usertariffs = array();
                $this->usercash = array();
                $this->usercredits = array();
                if (!empty($this->data)) {
                    $loginSqlParts = array();
                    foreach ($this->data as $io => $each) {
                        $safeLogin = mysql_real_escape_string($each['login']);
                        $loginSqlParts[$safeLogin] = "'" . $safeLogin . "'";
                    }
                    $query = "SELECT `login`,`Tariff`,`Cash`,`Credit` FROM `users` WHERE `login` IN (" . implode(',', $loginSqlParts) . ")";
                    $all = simple_queryall($query);
                    if (!empty($all)) {
                        foreach ($all as $io => $each) {
                            $this->usertariffs[$each['login']] = $each['Tariff'];
                            $this->usercash[$each['login']] = $each['Cash'];
                            $this->usercredits[$each['login']] = $each['Credit'];
                        }
                    }
                }
            }

            /**
             * returns protected property data
             * 
             * @return array
             */
            public function getData() {
                $result = $this->data;
                return ($result);
            }

            /**
             * returns protected property year
             * 
             * @return string
             */
            public function getYear() {
                $result = $this->curyear;
                return ($result);
            }

            /**
             * returns summ of self credit payments by year/month
             * 
             * @param string $year target year
             * @param string $month month number
             * 
             * @return string
             */
            protected function getMonthSumm($year, $month) {
                if (isset($this->yeardata[$year . '-' . $month])) {
                    $result = $this->yeardata[$year . '-' . $month]['summ'];
                } else {
                    $result = 0;
                }
                return($result);
            }

            /**
             * returns count of self credit payments by year/month
             * 
             * @param string $year target year
             * @param string $month month number
             * 
             * @return string
             */
            protected function getMonthCount($year, $month) {
                if (isset($this->yeardata[$year . '-' . $month])) {
                    $result = $this->yeardata[$year . '-' . $month]['count'];
                } else {
                    $result = 0;
                }
                return($result);
            }

            /**
             * returns summ of self credit payments by year
             * 
             * @param $year target year
             * 
             * @return string
             */
            protected function getYearSumm($year) {
                $result = 0;
                if (!empty($this->yeardata)) {
                    foreach ($this->yeardata as $io => $each) {
                        $result = $result + $each['summ'];
                    }
                }
                return ($result);
            }

            /**
             * Loads current year payments from database into protected yeardata prop
             * 
             * @param string $year target year
             * 
             * @return void
             */
            protected function loadYearPayments($year) {
                $year = vf($year);
                $query = "SELECT `id`,`date`,`summ` FROM `payments` WHERE " . $this->getScFeeDateWhere($year);
                $all = simple_queryall($query);
                if (!empty($all)) {
                    foreach ($all as $io => $each) {
                        $payTimestamp = strtotime($each['date']);
                        $payMonth = date("m", $payTimestamp);
                        if (isset($this->yeardata[$year . '-' . $payMonth])) {
                            $this->yeardata[$year . '-' . $payMonth]['count'] ++;
                            $this->yeardata[$year . '-' . $payMonth]['summ'] += abs($each['summ']);
                        } else {
                            $this->yeardata[$year . '-' . $payMonth]['count'] = 1;
                            $this->yeardata[$year . '-' . $payMonth]['summ'] = abs($each['summ']);
                        }
                    }
                }
            }

            /**
             * parse data from payments table and stores it into protected monthdata prop
             * 
             * @return void
             */
            protected function loadMonthData() {
                $months = months_array();
                $year = $this->curyear;
                $this->loadYearPayments($year);
                $yearSumm = $this->getYearSumm($year);

                $this->chartdata = array(0 => array(__('Month'), __('Count'), __('Cash')));

                $cells = wf_TableCell('');
                $cells .= wf_TableCell(__('Month'));
                $cells .= wf_TableCell(__('Payments count'));
                $cells .= wf_TableCell(__('Our final profit'));
                $cells .= wf_TableCell(__('Visual'));
                $this->tabledata = wf_TableRow($cells, 'row1');

                foreach ($months as $eachmonth => $monthname) {
                    $month_summ = $this->getMonthSumm($year, $eachmonth);
                    $paycount = $this->getMonthCount($year, $eachmonth);
                    $this->chartdata[] = (array($year . '-' . $eachmonth, $paycount, $month_summ));

                    $cells = wf_TableCell($eachmonth);
                    $cells .= wf_TableCell(rcms_date_localise($monthname));
                    $cells .= wf_TableCell($paycount);
                    $cells .= wf_TableCell($month_summ);
                    $cells .= wf_TableCell(web_bar($month_summ, $yearSumm));
                    $this->tabledata .= wf_TableRow($cells, 'row3');
                    $this->yearsumm = $this->yearsumm + $month_summ;
                }
            }

            /**
             * renders aself credit report using protected data property
             * 
             * @return string
             */
            public function render() {
                $this->loadData();
                $this->loadUsersMeta();
                $allAddress = zb_AddressGetFulladdresslistCached();
                $allRealNames = zb_UserGetAllRealnamesCache();
                $totalCount = 0;
                $totalSumm = 0;
                $result = '';

                $cells = wf_TableCell(__('ID'));
                $cells .= wf_TableCell(__('Date'));
                $cells .= wf_TableCell(__('Cash'));
                $cells .= wf_TableCell(__('Login'));
                $cells .= wf_TableCell(__('Real Name'));
                $cells .= wf_TableCell(__('Full address'));
                $cells .= wf_TableCell(__('Tariff'));
                $cells .= wf_TableCell(__('Balance'));
                $cells .= wf_TableCell(__('Credit'));
                $rows = wf_TableRow($cells, 'row1');

                if (!empty($this->data)) {
                    foreach ($this->data as $io => $each) {
                        $totalCount++;
                        @$usertariff = $this->usertariffs[$each['login']];
                        // fill tariff stats 
                        if (!empty($usertariff)) {
                            if (isset($this->tariffstats[$usertariff])) {
                                $this->tariffstats[$usertariff] ++;
                            } else {
                                $this->tariffstats[$usertariff] = 1;
                            }
                        }
                        @$usercash = $this->usercash[$each['login']];
                        @$usercredit = $this->usercredits[$each['login']];

                        $totalSumm = $totalSumm + $each['summ'];
                        $cells = wf_TableCell($each['id']);
                        $cells .= wf_TableCell($each['date']);
                        $cells .= wf_TableCell($each['summ']);
                        $loginLink = wf_Link("?module=userprofile&username=" . $each['login'], web_profile_icon() . ' ' . $each['login'], false, '');
                        $cells .= wf_TableCell($loginLink);
                        $cells .= wf_TableCell(@$allRealNames[$each['login']]);
                        $cells .= wf_TableCell(@$allAddress[$each['login']]);
                        $cells .= wf_TableCell($usertariff);
                        $cells .= wf_TableCell($usercash);
                        $cells .= wf_TableCell($usercredit);
                        $rows .= wf_TableRow($cells, 'row3');
                    }
                }

                $result .= wf_tag('div', false, 'glamour') . __('Count') . ': ' . $totalCount . wf_tag('div', true);
                $result .= wf_tag('div', false, 'glamour') . __('Our final profit') . ': ' . $totalSumm . wf_tag('div', true);
                $result .= wf_tag('div', false, '', 'style="clear:both;"') . wf_tag('div', 'true');
                $result .= wf_TableBody($rows, '100%', '0', 'sortable');

                return ($result);
            }

            /**
             * renders a self credit report using protected data property
             * 
             * @return string
             */
            public function renderMonthGraph() {
           
                $chartsOptions = "
                    'focusTarget': 'category',
                        'hAxis': {
                        'color': 'none',
                            'baselineColor': 'none',
                    },
                        'vAxis': {
                        'color': 'none',
                            'baselineColor': 'none',
                    },
                        'curveType': 'function',
                        'pointSize': 5,
                        'crosshair': {
                        trigger: 'none'
                    },";

                $this->loadMonthData();
                $result = '';
                $result .= wf_TableBody($this->tabledata, '100%', '0', 'sortable');
                $result .= wf_tag('span', false, 'glamour') . __('Our final profit') . ': ' . $this->yearsumm . wf_tag('span', true);
                $result .= wf_tag('span', false, 'style="clear:both;"') . wf_tag('div', true);
                $result .= wf_delimiter();

                $result .= wf_gchartsLine($this->chartdata, __('Year') . ' ' . $this->curyear, '100%;', '400px;', $chartsOptions);

                return ($result);
            }

            /**
             * returns year selector
             * 
             * @return string
             */
            public function yearSelector() {
                $inputs = wf_YearSelectorPreset('setyear', '', false, $this->curyear);
                $inputs .= wf_Submit(__('Show'));
                $result = wf_Form("", 'POST', $inputs, 'glamour');
                return ($result);
            }

            /**
             * returns tariffs graph
             * 
             * @return string
             */
            public function renderTariffsGraph() {
                $result = '';
                if (!empty($this->tariffstats)) {
                    $cells = wf_TableCell(__('Tariff'));
                    $cells .= wf_TableCell(__('Count'));
                    $cells .= wf_TableCell(__('Visual'));
                    $rows = wf_TableRow($cells, 'row1');

                    foreach ($this->tariffstats as $tariffName => $countCredits) {
                        $cells = wf_TableCell($tariffName);
                        $cells .= wf_TableCell($countCredits);
                        $cells .= wf_TableCell(web_bar($countCredits, sizeof($this->data)));
                        $rows .= wf_TableRow($cells, 'row3');
                    }

                    $graphs = wf_TableBody($rows, '100%', '0', 'sortable');
                    $result = wf_modal(wf_img('skins/icon_stats.gif', __('Tariffs')), __('Tariffs'), $graphs, '', '800', '600');
                }
                return ($result);
            }

        }

        /**
         * controller & view
         */
        $screport = new ReportSelfCredit();

        if (!wf_CheckGet(array('showgraph'))) {
            show_window('', wf_Link('?module=report_selfcredit&showgraph=true', wf_img('skins/icon_stats.gif') . ' ' . __('Self credit dynamic over the year'), false, 'ubButton'));
            $curmonthReport = $screport->render();
            show_window(__('Self credit report'), $curmonthReport);
        } else {
            show_window(__('Year'), $screport->yearSelector());
            show_window('', wf_BackLink('?module=report_selfcredit'));
            show_window(__('Self credit dynamic over the year') . ' ' . $screport->getYear(), $screport->renderMonthGraph());
        }
        zb_BillingStats(true);
    } else {
        show_error(__('This module is disabled'));
    }
} else {
    show_error(__('You cant control this module'));
}
?>