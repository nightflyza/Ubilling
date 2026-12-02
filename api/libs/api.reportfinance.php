<?php

/**
 * Finance payments report
 */
class ReportFinance {

    /**
     * Contains alter config as key=>value
     *
     * @var array
     */
    protected $altCfg = array();

    /**
     * Selected year to show
     *
     * @var int
     */
    protected $year = '';

    /**
     * System cache object placeholder
     *
     * @var object
     */
    protected $cache = '';

    /**
     * Payments database abstraction layer placeholder
     *
     * @var object
     */
    protected $paymentsDb = '';

    /**
     * Some routes, urls, defines etc
     */
    const TABLE_PAYMENTS = 'payments';
    const URL_ME = '?module=report_finance';
    const URL_PROFILE = '?module=userprofile&username=';
    const URL_PAYFIND = '?module=payfind';
    const URL_ARPU = '?module=report_arpu';
    const URL_AGENTFINANCE = '?module=report_agentfinance';
    const URL_SELLING = '?module=report_selling';
    const URL_PAYMENTSFIXER = '?module=paymentsfixer';
    const PROUTE_YEAR = 'yearsel';
    const PROUTE_DATE = 'showdatepayments';
    const ROUTE_MONTH = 'month';
    const ROUTE_BRANCH = 'branchreport';
    const ROUTE_FORCECACHE = 'forcecache';
    const CACHE_KEY_LAST = 'YPD_LAST';
    const CACHE_KEY_DATA = 'YPD_CACHE';
    const CACHE_TIME = 3600;

    public function __construct() {
        $this->loadConfig();
        $this->initCache();
        $this->initPayments();
        $this->setYear();
    }

    /**
     * Preloads required configs into protected properties
     *
     * @global object $ubillingConfig
     *
     * @return void
     */
    protected function loadConfig() {
        global $ubillingConfig;
        $this->altCfg = $ubillingConfig->getAlter();
    }

    /**
     * Inits system cache object for further usage
     *
     * @return void
     */
    protected function initCache() {
        $this->cache = new UbillingCache();
    }

    /**
     * Inits payments database abstraction layer
     *
     * @return void
     */
    protected function initPayments() {
        $this->paymentsDb = new NyanORM(self::TABLE_PAYMENTS);
    }

    /**
     * Sets selected year from request or current year as default
     *
     * @return void
     */
    protected function setYear() {
        if (ubRouting::checkPost(self::PROUTE_YEAR)) {
            $this->year = ubRouting::post(self::PROUTE_YEAR, 'int');
        } else {
            $this->year = curyear();
        }
    }

    /**
     * Applies ignored cashtype IDs filters to payments query
     *
     * @return void
     */
    protected function applyIgnoreCashTypes() {
        if (@$this->altCfg['REPORT_FINANCE_IGNORE_ID']) {
            $exIdArr = array_map('trim', explode(',', $this->altCfg['REPORT_FINANCE_IGNORE_ID']));
            $exIdArr = array_filter($exIdArr);
            if (!empty($exIdArr)) {
                foreach ($exIdArr as $eachId) {
                    $this->paymentsDb->where('cashtypeid', '!=', $eachId);
                }
            }
        }
    }

    /**
     * Returns datetime BETWEEN bounds for year (YYYY), month (YYYY-MM) or day (YYYY-MM-DD) mask
     *
     * @param string $dateMask
     *
     * @return array
     */
    protected function getDateRangeBounds($dateMask) {
        $result = array('from' => '', 'to' => '');
        $dateMask = trim($dateMask);

        if (preg_match('/^\d{4}$/', $dateMask)) {
            $result['from'] = $dateMask . '-01-01 00:00:00';
            $result['to'] = $dateMask . '-12-31 23:59:59';
        } else {
            if (preg_match('/^\d{4}-\d{2}$/', $dateMask)) {
                $result['from'] = $dateMask . '-01 00:00:00';
                $result['to'] = date('Y-m-t', strtotime($dateMask . '-01')) . ' 23:59:59';
            } else {
                $result['from'] = $dateMask . ' 00:00:00';
                $result['to'] = $dateMask . ' 23:59:59';
            }
        }
        return ($result);
    }

    /**
     * Returns payments list filtered by date mask
     *
     * @param string $dateMask
     *
     * @return array
     */
    protected function getPaymentsByDateMask($dateMask) {
        $result = array();
        $bounds = $this->getDateRangeBounds($dateMask);
        $this->paymentsDb->where('date', 'BETWEEN', $bounds['from'] . "' AND '" . $bounds['to']);
        $this->applyIgnoreCashTypes();
        $this->paymentsDb->orderBy('date', 'DESC');
        $allPayments = $this->paymentsDb->getAll();
        if (!empty($allPayments)) {
            $result = $allPayments;
        }
        return ($result);
    }

    /**
     * Returns year payments with optional negative sums handling
     *
     * @param int $year
     *
     * @return array
     */
    protected function getYearPayments($year) {
        $result = array();
        $bounds = $this->getDateRangeBounds($year);

        if (@$this->altCfg['REPORT_FINANCE_CONSIDER_NEGATIVE']) {
            // ugly way to get payments with negative sums
            // performance degradation is kinda twice
            $this->paymentsDb->where('date', 'BETWEEN', $bounds['from'] . "' AND '" . $bounds['to']);
            $this->paymentsDb->where('summ', '<', '0');
            $this->paymentsDb->where('note', 'NOT LIKE', 'Service:%');
            $this->paymentsDb->where('note', 'NOT LIKE', 'PENALTY%');
            $this->paymentsDb->where('note', 'NOT LIKE', 'OMEGATV%');
            $this->paymentsDb->where('note', 'NOT LIKE', 'MEGOGO%');
            $this->paymentsDb->where('note', 'NOT LIKE', 'TRINITYTV%');
            $this->applyIgnoreCashTypes();
            $negativePayments = $this->paymentsDb->getAll();
            if (empty($negativePayments)) {
                $negativePayments = array();
            }

            $this->paymentsDb->where('date', 'BETWEEN', $bounds['from'] . "' AND '" . $bounds['to']);
            $this->paymentsDb->where('summ', '>', '0');
            $this->applyIgnoreCashTypes();
            $positivePayments = $this->paymentsDb->getAll();
            if (empty($positivePayments)) {
                $positivePayments = array();
            }

            $result = array_merge($negativePayments, $positivePayments);
        } else {
            $this->paymentsDb->where('date', 'BETWEEN', $bounds['from'] . "' AND '" . $bounds['to']);
            $this->paymentsDb->where('summ', '>', '0');
            $this->applyIgnoreCashTypes();
            $allPayments = $this->paymentsDb->getAll();
            if (!empty($allPayments)) {
                $result = $allPayments;
            }
        }
        return ($result);
    }

    /**
     * Renders single float control cell
     *
     * @param string $title
     * @param string $content
     *
     * @return string
     */
    protected function renderControlCell($title = '', $content = '') {
        $result = '';
        $style = 'style="float:left; display:block; height:90px; margin-right: 20px;"';
        $result .= wf_tag('div', false, '', $style);
        $result .= wf_tag('h3') . $title . wf_tag('h3', true);
        $result .= wf_tag('br');
        $result .= $content;
        $result .= wf_tag('div', true);
        return ($result);
    }

    /**
     * Renders module controls grid with year/date forms and related links
     *
     * @return string
     */
    protected function renderControls() {
        $result = '';

        $yearinputs = wf_YearSelectorPreset(self::PROUTE_YEAR, '', false, $this->year);
        $yearinputs .= wf_Submit(__('Show'));
        $yearform = wf_Form('', 'POST', $yearinputs, 'glamour');

        $dateSelectorPreset = (ubRouting::checkPost(self::PROUTE_DATE)) ? ubRouting::post(self::PROUTE_DATE) : curdate();
        $dateinputs = wf_DatePickerPreset(self::PROUTE_DATE, $dateSelectorPreset);
        $dateinputs .= wf_Submit(__('Show'));
        $dateform = wf_Form(self::URL_ME, 'POST', $dateinputs, 'glamour');

        $result .= $this->renderControlCell(__('Year'), $yearform);
        $result .= $this->renderControlCell(__('Payments by date'), $dateform);
        if (cfr('PAYFIND')) {
            $result .= $this->renderControlCell(__('Payment search'), wf_Link(self::URL_PAYFIND, web_icon_search() . ' ' . __('Find'), false, 'ubButton'));
        }

        $result .= $this->renderControlCell(__('ARPU'), wf_Link(self::URL_ARPU, wf_img('skins/ukv/report.png') . ' ' . __('Show'), false, 'ubButton'));

        if (@$this->altCfg['AGENTS_ASSIGN'] == '2') {
            if (cfr('PAYFIND')) {
                $result .= $this->renderControlCell(__('Agent payments'), wf_Link(self::URL_AGENTFINANCE, wf_img('skins/corporate_small.png') . ' ' . __('Search'), false, 'ubButton'));
            }
        }
        if (@$this->altCfg['PAYMENTCARDS_ENABLED']) {
            $result .= $this->renderControlCell(__('Selling'), wf_Link(self::URL_SELLING, wf_img('skins/menuicons/selling.png') . ' ' . __('Show'), false, 'ubButton'));
        }

        return ($result);
    }

    /**
     * Renders payments table from already loaded payments data
     *
     * @param array $allapayments
     *
     * @return string
     */
    protected function renderPayments($allapayments) {
        $allUserData = zb_UserGetAllDataCache();
        $alltypes = zb_CashGetAllCashTypes();
        $allservicenames = zb_VservicesGetAllNamesLabeled();
        $idencEnabled = (@$this->altCfg['IDENC_ENABLED']) ? true : false;

        $total = 0;
        $totalPaycount = 0;

        $cells = wf_TableCell(__('ID'));
        if ($idencEnabled) {
            $cells .= wf_TableCell(__('IDENC'));
        }
        $cells .= wf_TableCell(__('Date'));
        $cells .= wf_TableCell(__('Cash'));
        //optional contract display
        if (@$this->altCfg['FINREP_CONTRACT']) {
            $cells .= wf_TableCell(__('Contract'));
        }
        $cells .= wf_TableCell(__('Login'));
        $cells .= wf_TableCell(__('Full address'));
        $cells .= wf_TableCell(__('Real Name'));
        //optional tariff display
        if (@$this->altCfg['FINREP_TARIFF']) {
            $cells .= wf_TableCell(__('Tariff'));
        }
        $cells .= wf_TableCell(__('Cash type'));
        $cells .= wf_TableCell(__('Notes'));
        $cells .= wf_TableCell(__('Admin'));
        $rows = wf_TableRow($cells, 'row1');

        if (!empty($allapayments)) {
            foreach ($allapayments as $io => $eachpayment) {
                $userLogin = $eachpayment['login'];
                $userData = (isset($allUserData[$userLogin])) ? $allUserData[$userLogin] : array();

                if (@$this->altCfg['TRANSLATE_PAYMENTS_NOTES']) {
                    $eachpayment['note'] = zb_TranslatePaymentNote($eachpayment['note'], $allservicenames);
                }

                $cells = wf_TableCell($eachpayment['id']);
                if ($idencEnabled) {
                    $cells .= wf_TableCell(zb_NumEncode($eachpayment['id']));
                }
                $cells .= wf_TableCell($eachpayment['date']);
                $cells .= wf_TableCell($eachpayment['summ']);
                //optional contract display
                if (@$this->altCfg['FINREP_CONTRACT']) {
                    $cells .= wf_TableCell(@$userData['contract']);
                }
                $cells .= wf_TableCell(wf_Link(self::URL_PROFILE . $userLogin, (web_profile_icon() . ' ' . $userLogin), false, ''));
                $cells .= wf_TableCell(@$userData['fulladress']);
                $cells .= wf_TableCell(@$userData['realname']);
                //optional tariff display
                if (@$this->altCfg['FINREP_TARIFF']) {
                    $cells .= wf_TableCell(@$userData['Tariff']);
                }
                $cells .= wf_TableCell(@__($alltypes[$eachpayment['cashtypeid']]));
                $cells .= wf_TableCell($eachpayment['note']);
                $cells .= wf_TableCell($eachpayment['admin']);
                $rows .= wf_TableRow($cells, 'row3');

                if ($eachpayment['summ'] > 0) {
                    $total = $total + $eachpayment['summ'];
                    $totalPaycount++;
                }
            }
        }

        $result = wf_TableBody($rows, '100%', '0', 'sortable');
        $result .= wf_tag('strong') . __('Cash') . ': ' . $total . wf_tag('strong', true) . wf_tag('br');
        $result .= wf_tag('strong') . __('Count') . ': ' . $totalPaycount . wf_tag('strong', true);
        return ($result);
    }

    /**
     * Shows payments year graph with caching
     *
     * @param int $year
     *
     * @return void
     */
    protected function renderYearGraph($year) {
        $months = months_array();
        $year_summ = 0;
        $curtime = time();
        $yearPayData = array();
        $yearStats = array();
        $result = '';
        $updateCache = false;

        $cells = wf_TableCell('');
        $cells .= wf_TableCell(__('Month'));
        $cells .= wf_TableCell(__('Payments count'));
        $cells .= wf_TableCell(__('ARPU'));
        $cells .= wf_TableCell(__('Cash'));
        $cells .= wf_TableCell(__('Visual'), '50%');
        $rows = wf_TableRow($cells, 'row1');

        //caching subroutine
        $renewTime = $this->cache->get(self::CACHE_KEY_LAST, self::CACHE_TIME);
        if (empty($renewTime)) {
            //first usage
            $renewTime = $curtime;
            $this->cache->set(self::CACHE_KEY_LAST, $renewTime, self::CACHE_TIME);
            $updateCache = true;
        } else {
            //cache time already set
            $timeShift = $curtime - $renewTime;
            if ($timeShift > self::CACHE_TIME) {
                //cache update needed
                $updateCache = true;
            } else {
                //load data from cache or init new cache
                $yearPayData_raw = $this->cache->get(self::CACHE_KEY_DATA, self::CACHE_TIME);
                if (empty($yearPayData_raw)) {
                    //first usage
                    $emptyCache = array();
                    $emptyCache = serialize($emptyCache);
                    $emptyCache = base64_encode($emptyCache);
                    $this->cache->set(self::CACHE_KEY_DATA, $emptyCache, self::CACHE_TIME);
                    $updateCache = true;
                } else {
                    // data loaded from cache
                    $yearPayData = base64_decode($yearPayData_raw);
                    $yearPayData = unserialize($yearPayData);
                    $updateCache = false;
                    //check is current year already cached?
                    if (!isset($yearPayData[$year]['graphs'])) {
                        $updateCache = true;
                    }

                    //check is manual cache refresh is needed?
                    if (ubRouting::checkGet(self::ROUTE_FORCECACHE)) {
                        $updateCache = true;
                        ubRouting::nav(self::URL_ME);
                    }
                }
            }
        }

        if ($updateCache) {
            $allYearPayments = $this->getYearPayments($year);
            if (!empty($allYearPayments)) {
                foreach ($allYearPayments as $idx => $eachYearPayment) {
                    //Here we can get up to 50% of CPU time on month extraction, but this hacks is to ugly :(
                    //Benchmark results: http://pastebin.com/i7kadpN7
                    $statsMonth = date("m", strtotime($eachYearPayment['date']));
                    if (isset($yearStats[$statsMonth])) {
                        $yearStats[$statsMonth]['count']++;
                        $yearStats[$statsMonth]['summ'] = $yearStats[$statsMonth]['summ'] + $eachYearPayment['summ'];
                    } else {
                        $yearStats[$statsMonth]['count'] = 1;
                        $yearStats[$statsMonth]['summ'] = $eachYearPayment['summ'];
                    }
                    $year_summ += $eachYearPayment['summ'];
                }
            }

            foreach ($months as $eachmonth => $monthname) {
                $month_summ = (isset($yearStats[$eachmonth])) ? $yearStats[$eachmonth]['summ'] : 0;
                $paycount = (isset($yearStats[$eachmonth])) ? $yearStats[$eachmonth]['count'] : 0;
                if ($paycount != 0) {
                    $monthArpu = @round($month_summ / $paycount, 2);
                } else {
                    $monthArpu = 0;
                }

                if (is_nan($monthArpu)) {
                    $monthArpu = 0;
                }
                $cells = wf_TableCell($eachmonth);
                $cells .= wf_TableCell(wf_Link(self::URL_ME . '&' . self::ROUTE_MONTH . '=' . $year . '-' . $eachmonth, rcms_date_localise($monthname)));
                $cells .= wf_TableCell($paycount);
                $cells .= wf_TableCell($monthArpu);
                $cells .= wf_TableCell(zb_CashBigValueFormat($month_summ), '', '', 'align="right"');
                $cells .= wf_TableCell(web_bar($month_summ, $year_summ), '', '', 'sorttable_customkey="' . $month_summ . '"');
                $rows .= wf_TableRow($cells, 'row3');
            }
            $result = wf_TableBody($rows, '100%', '0', 'sortable');
            $yearPayData[$year]['graphs'] = $result;
            //write to cache
            $this->cache->set(self::CACHE_KEY_LAST, $curtime, self::CACHE_TIME);
            $newCache = serialize($yearPayData);
            $newCache = base64_encode($newCache);
            $this->cache->set(self::CACHE_KEY_DATA, $newCache, self::CACHE_TIME);
        } else {
            //take data from cache
            if (isset($yearPayData[$year]['graphs'])) {
                $result = $yearPayData[$year]['graphs'];
                $result .= __('Cache state at time') . ': ' . date("Y-m-d H:i:s", ($renewTime)) . ' ';
                $result .= wf_Link(self::URL_ME . '&' . self::ROUTE_FORCECACHE . '=true', wf_img('skins/icon_cleanup.png', __('Renew')), false, '');
            } else {
                $result = __('Strange exeption');
            }
        }

        $winControl = '';
        if (@$this->altCfg['BRANCHES_ENABLED']) {
            $winControl .= wf_Link(self::URL_ME . '&' . self::ROUTE_BRANCH . '=true', wf_img_sized('skins/icon_branch.png', __('Branches'), 12)) . ' ';
        }
        show_window($winControl . __('Payments by') . ' ' . $year, $result);
    }

    /**
     * Shows payments year graph per branch
     *
     * @param int $year
     *
     * @return void
     */
    protected function renderYearGraphPerBranch($year) {
        $months = months_array();
        $year_summ = 0;
        $yearStats = array();
        $result = '';
        $branches = new UbillingBranches();
        $allBranches = array();
        $allBranches[0] = __('No');
        $allBranches += $branches->getBranchesAvailable();

        $allYearPayments = $this->getYearPayments($year);
        if (!empty($allYearPayments)) {
            foreach ($allYearPayments as $idx => $eachYearPayment) {
                $userBranchId = $branches->userGetBranch($eachYearPayment['login']);
                if (empty($userBranchId)) {
                    $userBranchId = 0;
                }
                $statsMonth = date("m", strtotime($eachYearPayment['date']));
                if (isset($yearStats[$userBranchId][$statsMonth])) {
                    $yearStats[$userBranchId][$statsMonth]['count']++;
                    $yearStats[$userBranchId][$statsMonth]['summ'] = $yearStats[$userBranchId][$statsMonth]['summ'] + $eachYearPayment['summ'];
                } else {
                    $yearStats[$userBranchId][$statsMonth]['count'] = 1;
                    $yearStats[$userBranchId][$statsMonth]['summ'] = $eachYearPayment['summ'];
                }
                $year_summ += $eachYearPayment['summ'];
            }
        }

        foreach ($allBranches as $eachBranchId => $eachBranchName) {
            $branchTotalSumm = 0;
            $result .= wf_tag('strong') . __('Branch') . ': ' . $eachBranchName . wf_tag('strong', true);
            $result .= wf_tag('br');

            $cells = wf_TableCell('');
            $cells .= wf_TableCell(__('Month'));
            $cells .= wf_TableCell(__('Payments count'));
            $cells .= wf_TableCell(__('ARPU'));
            $cells .= wf_TableCell(__('Cash'));
            $cells .= wf_TableCell(__('Visual'), '50%');
            $rows = wf_TableRow($cells, 'row1');

            foreach ($months as $eachmonth => $monthname) {
                $month_summ = (isset($yearStats[$eachBranchId][$eachmonth])) ? $yearStats[$eachBranchId][$eachmonth]['summ'] : 0;
                $paycount = (isset($yearStats[$eachBranchId][$eachmonth])) ? $yearStats[$eachBranchId][$eachmonth]['count'] : 0;
                if ($paycount != 0) {
                    $monthArpu = @round($month_summ / $paycount, 2);
                } else {
                    $monthArpu = 0;
                }
                $branchTotalSumm += $month_summ;
                if (is_nan($monthArpu)) {
                    $monthArpu = 0;
                }

                $cells = wf_TableCell($eachmonth);
                $cells .= wf_TableCell(rcms_date_localise($monthname));
                $cells .= wf_TableCell($paycount);
                $cells .= wf_TableCell($monthArpu);
                $cells .= wf_TableCell(zb_CashBigValueFormat($month_summ), '', '', 'align="right"');
                $cells .= wf_TableCell(web_bar($month_summ, $year_summ), '', '', 'sorttable_customkey="' . $month_summ . '"');
                $rows .= wf_TableRow($cells, 'row3');
            }

            $result .= wf_TableBody($rows, '100%', '0', 'sortable');
            $result .= __('Total money') . ': ' . zb_CashBigValueFormat($branchTotalSumm);
            $result .= wf_delimiter();
        }
        $winControl = '';
        if (@$this->altCfg['BRANCHES_ENABLED']) {
            $winControl .= wf_Link(self::URL_ME, wf_img_sized('skins/icon_dollar_16.gif', __('Normal'), 12)) . ' ';
        }
        show_window($winControl . __('Payments by') . ' ' . $year . ' / ' . __('Branches'), $result);
    }

    /**
     * Renders day or month payments list based on current request
     *
     * @return void
     */
    protected function renderPaymentsList() {
        if (!ubRouting::checkGet(self::ROUTE_MONTH)) {
            // payments by somedate
            if (ubRouting::checkPost(self::PROUTE_DATE)) {
                $paydate = ubRouting::post(self::PROUTE_DATE, 'mres');
                $paydate = (!empty($paydate)) ? $paydate : curdate();
                $fixerControl = (cfr('ROOT')) ? wf_Link(self::URL_PAYMENTSFIXER, ' ' . wf_img('skins/icon_repair.gif', __('Unprocessed payments repair'))) : '';
                show_window(__('Payments by date') . ' ' . $paydate . $fixerControl, $this->renderPayments($this->getPaymentsByDateMask($paydate)));
            } else {
                // today payments
                show_window(__('Today payments'), $this->renderPayments($this->getPaymentsByDateMask(curdate())));
            }
        } else {
            // show monthly payments
            $paymonth = ubRouting::get(self::ROUTE_MONTH, 'mres');
            show_window(__('Month payments'), $this->renderPayments($this->getPaymentsByDateMask($paymonth)));
        }
    }

    /**
     * Renders full finance report
     *
     * @return void
     */
    public function render() {
        show_window('', $this->renderControls() . wf_CleanDiv());

        //display year payments summary
        if (!ubRouting::checkGet(self::ROUTE_BRANCH)) {
            $this->renderYearGraph($this->year);
        } else {
            $this->renderYearGraphPerBranch($this->year);
        }

        $this->renderPaymentsList();
    }

}
