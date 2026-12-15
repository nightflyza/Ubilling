<?php

/**
 * MySQL database info module controller
 */
class DbInfo {

    /**
     * System messages helper instance placeholder
     *
     * @var object
     */
    protected $messages = '';

    /**
     * Some predefined URLs and routes
     */
    const URL_ME = '?module=dbinfo';
    const URL_BACK = '?module=report_sysload';
    const ROUTE_STATS = 'ajaxdbstats';
    const ROUTE_CHECK = 'ajaxdbcheck';
    const ROUTE_REPAIR = 'dbrepairtable';

    public function __construct() {
        $this->initMessages();
    }

    /**
     * Inits system messages helper
     * 
     * @return void
     */
    protected function initMessages() {
        $this->messages = new UbillingMessageHelper();
    }

    /**
     * Renders module back-link controls
     * 
     * @return string
     */
    public function renderControls() {
        $result = '';
        $backUrl = self::URL_BACK;
        if (ubRouting::get('back') == 'tb') {
            $backUrl = '?module=taskbar';
        }
        $result .= wf_BackLink($backUrl);
        return ($result);
    }

    /**
     * Gets list of database tables with some stats
     * 
     * @return array
     */
    protected function getTableStats() {
        $detail_query = "SHOW TABLE STATUS WHERE `Name` LIKE '%'";
        $all = simple_queryall($detail_query);
        $stats = array();

        if (!empty($all)) {
            foreach ($all as $io => $each) {
                $filtered = array_values($each);
                $stats[$filtered[0]]['name'] = $each['Name'];
                $stats[$filtered[0]]['rows'] = $each['Rows'];
                $stats[$filtered[0]]['size'] = $each['Data_length'];
                $stats[$filtered[0]]['engine'] = $each['Engine'];
                $stats[$filtered[0]]['collation'] = $each['Collation'];
                $stats[$filtered[0]]['comment'] = $each['Comment'];
                $stats[$filtered[0]]['raw'] = $each;
            }
        }

        return ($stats);
    }

    /**
     * Returns database table stats as HTML table rows
     * 
     * @return string
     */
    public function renderStats() {
        $all = $this->getTableStats();
        $result = '';

        $totalRows = 0;
        $totalSize = 0;
        $totalCount = 0;
        if (!empty($all)) {
            $cells = wf_TableCell(__('Table name'));
            $cells .= wf_TableCell(__('Engine'));
            $cells .= wf_TableCell(__('Encoding'));
            $cells .= wf_TableCell(__('Rows'));
            $cells .= wf_TableCell(__('Size'));
            $rows = wf_TableRow($cells, 'row1');
            foreach ($all as $io => $each) {
                $cells = wf_TableCell($each['name']);
                if (!empty($each['rows'])) {
                    $dbrows = $each['rows'];
                    $totalRows = $totalRows + $each['rows'];
                } else {
                    $dbrows = 0;
                }

                if (!empty($each['engine'])) {
                    $tableEngine = $each['engine'];
                } else {
                    $tableEngine = $each['comment'];
                }
                $cells .= wf_TableCell($tableEngine);
                $cells .= wf_TableCell($each['collation']);
                $cells .= wf_TableCell($dbrows);
                if (!empty($each['size'])) {
                    @$size = stg_convert_size($each['size']);
                    $totalSize = $totalSize + $each['size'];
                } else {
                    $size = '0 b';
                }

                $cells .= wf_TableCell($size, '', '', 'sorttable_customkey="' . $each['size'] . '"');
                $rows .= wf_TableRow($cells, 'row3');
                $totalCount++;
            }
            $result .= $rows;
            $result .= wf_tag('b') . __('Total') . ': ' . wf_tag('b', true) . ' ' . __('Tables') . ' ' . $totalCount . ' ' . __('Rows') . ' ' . $totalRows . ' / ' . __('Size') . ' ' . stg_convert_size($totalSize);
        }
        return ($result);
    }

    /**
     * Checks database table state
     * 
     * @param string $tableName
     * 
     * @return string
     */
    protected function checkTable($tableName) {
        $result = '';
        if (!empty($tableName)) {
            $query = "CHECK TABLE `" . $tableName . "`";
            $data = simple_query($query);
            if (!empty($data)) {
                $result = $data['Msg_text'];
            }
        }
        return ($result);
    }

    /**
     * Tries to repair corrupted database table
     * 
     * @param string $tableName
     * 
     * @return string 
     */
    public function repairTable($tableName) {
        $tableNameF = mysql_real_escape_string($tableName);
        $query = "REPAIR TABLE `" . $tableNameF . "`;";
        nr_query($query);
        log_register('DATABASE TABLE `' . $tableName . '` REPAIRED');

        $repairResult_q = "CHECK TABLE `" . $tableNameF . "`";
        $repairResult = simple_query($repairResult_q);
        $result = $this->messages->getStyledMessage(__('Database table') . ' `' . $tableName . '` ' . __('was repaired') . '. ' . __('Now table status is') . ' "' . $repairResult['Msg_text'] . '"', 'success');
        return ($result);
    }

    /**
     * Returns database table check results as HTML table rows
     * 
     * @return string
     */
    public function renderCheck() {
        $result = '';
        $all = $this->getTableStats();
        if (!empty($all)) {
            $cells = wf_TableCell(__('Table name'));
            $cells .= wf_TableCell(__('Status'));
            $rows = wf_TableRow($cells, 'row1');
            foreach ($all as $io => $each) {
                $cells = wf_TableCell($each['name']);
                $tableStatus = $this->checkTable($each['name']);
                $fixControl = '';
                if ($tableStatus != 'OK') {
                    $fixControl = ' ' . wf_AjaxLink(self::URL_ME . '&' . self::ROUTE_REPAIR . '=' . $each['name'], wf_img('skins/icon_repair.gif', __('Fix')), 'dbrepaircontainer');
                }
                $cells .= wf_TableCell($tableStatus . $fixControl);
                $rows .= wf_TableRow($cells, 'row3');
            }
            $result .= $rows;
        }
        return ($result);
    }

    /**
     * Renders full database info page content
     * 
     * @return string
     */
    public function render() {
        global $ubillingDatabaseDriver;
        $result = '';
        $result .= $this->renderControls() . ' ';
        $result .= wf_AjaxLoader();
        $result .= wf_AjaxLink(self::URL_ME . '&' . self::ROUTE_STATS . '=true', wf_img_sized('skins/icon_stats.gif', '', 16, 16) . ' ' . __('Database stats'), 'dbscontainer', false, 'ubButton');
        $result .= wf_AjaxLink(self::URL_ME . '&' . self::ROUTE_CHECK . '=true', wf_img_sized('skins/icon_repair.gif', '', 16, 16) . ' ' . __('Check database'), 'dbscontainer', false, 'ubButton');
        if (cfr('ROOT')) {
            $result .= wf_Link(DBmon::URL_ME, wf_img('skins/icon_time_small.png') . ' ' . __('Database monitor'), false, 'ubButton') . ' ';
            if (SQL_DEBUG) {
                $backUrl = '';
                if (!empty($_SERVER['REQUEST_URI'])) {
                    $backUrl = '&back=' . base64_encode($_SERVER['REQUEST_URI']);
                }
                $result .= wf_Link('?module=sqldebug' . $backUrl, wf_img('skins/log_icon_small.png') . ' ' . __('All SQL queries log'), true, 'ubButton');
            }
        }

        $result .= $this->messages->getStyledMessage(__('Using MySQL PHP extension') . ': ' . $ubillingDatabaseDriver, 'info');
        $result .= wf_tag('br');
        $result .= wf_AjaxContainer('dbrepaircontainer');
        $result .= wf_tag('table', false, 'sortable', 'width="100%" border="0" id="dbscontainer"') . $this->renderStats() . wf_tag('table', true);
        return ($result);
    }

}
