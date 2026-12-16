<?php

/**
 * MySQL database info module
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
    const ROUTE_PERF = 'ajaxdbperf';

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
     * Converts SHOW STATUS / SHOW VARIABLES rows into name=>value map
     * 
     * @param array $rows
     * 
     * @return array
     */
    protected function statusRowsToMap($rows) {
        $result = array();
        if (!empty($rows)) {
            foreach ($rows as $io => $each) {
                if (isset($each['Variable_name']) and isset($each['Value'])) {
                    $result[$each['Variable_name']] = $each['Value'];
                }
            }
        }
        return ($result);
    }

    /**
     * Picks named keys from status/variables map preserving order
     * 
     * @param array $source
     * @param array $keys
     * 
     * @return array
     */
    protected function pickStatusKeys($source, $keys) {
        $result = array();
        if (!empty($keys)) {
            foreach ($keys as $io => $key) {
                if (isset($source[$key])) {
                    $result[$key] = $source[$key];
                }
            }
        }
        return ($result);
    }

    /**
     * Returns style name for hit-ratio style percents
     * 
     * @param float $ratio
     * @param float $good
     * @param float $warn
     * 
     * @return string
     */
    protected function getHitRatioStyle($ratio, $good = 99, $warn = 95) {
        $result = 'warning';
        if ($ratio >= $good) {
            $result = 'success';
        } else {
            if ($ratio >= $warn) {
                $result = 'info';
            }
        }
        return ($result);
    }

    /**
     * Returns style name for "lower is better" percents
     * 
     * @param float $ratio
     * @param float $good
     * @param float $warn
     * 
     * @return string
     */
    protected function getLowRatioStyle($ratio, $good = 10, $warn = 25) {
        $result = 'warning';
        if ($ratio <= $good) {
            $result = 'success';
        } else {
            if ($ratio <= $warn) {
                $result = 'info';
            }
        }
        return ($result);
    }

    /**
     * Renders Parameter/Value HTML table from name=>value map
     * 
     * @param array $data
     * @param array $byteKeys variable names that should be rendered as human size
     * 
     * @return string
     */
    protected function renderParamValueTable($data, $byteKeys = array()) {
        $result = '';
        $cells = wf_TableCell(__('Parameter'));
        $cells .= wf_TableCell(__('Value'));
        $rows = wf_TableRow($cells, 'row1');
        if (!empty($data)) {
            foreach ($data as $name => $value) {
                $cells = wf_TableCell($name);
                if (!empty($byteKeys) and isset($byteKeys[$name])) {
                    $cells .= wf_TableCell(stg_convert_size($value) . ' (' . $value . ')', '', '', 'sorttable_customkey="' . $value . '"');
                } else {
                    $cells .= wf_TableCell($value);
                }
                $rows .= wf_TableRow($cells, 'row3');
            }
        }
        $result .= wf_TableBody($rows, '100%', 0, 'sortable');
        return ($result);
    }

    /**
     * Aggregates table counts/sizes by storage engine
     * 
     * @return array
     */
    protected function getEngineSummary() {
        $result = array();
        $all = $this->getTableStats();
        if (!empty($all)) {
            foreach ($all as $io => $each) {
                $engine = __('Unknown');
                if (!empty($each['engine'])) {
                    $engine = $each['engine'];
                } else {
                    if (!empty($each['comment'])) {
                        $engine = $each['comment'];
                    }
                }
                if (!isset($result[$engine])) {
                    $result[$engine] = array(
                        'tables' => 0,
                        'rows' => 0,
                        'data' => 0,
                        'index' => 0
                    );
                }
                $result[$engine]['tables']++;
                if (!empty($each['rows'])) {
                    $result[$engine]['rows'] = $result[$engine]['rows'] + $each['rows'];
                }
                if (!empty($each['size'])) {
                    $result[$engine]['data'] = $result[$engine]['data'] + $each['size'];
                }
                if (isset($each['raw']['Index_length']) and !empty($each['raw']['Index_length'])) {
                    $result[$engine]['index'] = $result[$engine]['index'] + $each['raw']['Index_length'];
                }
            }
        }
        return ($result);
    }

    /**
     * Renders storage engine usage summary table
     * 
     * @return string
     */
    protected function renderEngineSummary() {
        $result = '';
        $summary = $this->getEngineSummary();
        $cells = wf_TableCell(__('Engine'));
        $cells .= wf_TableCell(__('Tables'));
        $cells .= wf_TableCell(__('Rows'));
        $cells .= wf_TableCell(__('Data size'));
        $cells .= wf_TableCell(__('Index size'));
        $cells .= wf_TableCell(__('Total'));
        $rows = wf_TableRow($cells, 'row1');
        if (!empty($summary)) {
            foreach ($summary as $engine => $stats) {
                $totalSize = $stats['data'] + $stats['index'];
                $cells = wf_TableCell($engine);
                $cells .= wf_TableCell($stats['tables']);
                $cells .= wf_TableCell($stats['rows']);
                $cells .= wf_TableCell(stg_convert_size($stats['data']), '', '', 'sorttable_customkey="' . $stats['data'] . '"');
                $cells .= wf_TableCell(stg_convert_size($stats['index']), '', '', 'sorttable_customkey="' . $stats['index'] . '"');
                $cells .= wf_TableCell(stg_convert_size($totalSize), '', '', 'sorttable_customkey="' . $totalSize . '"');
                $rows .= wf_TableRow($cells, 'row3');
            }
        }
        $result .= wf_TableBody($rows, '100%', 0, 'sortable');
        return ($result);
    }

    /**
     * Renders database performance stats for InnoDB and MyISAM diagnostics
     * 
     * @return string
     */
    public function renderPerformance() {
        $result = '';

        $statusRaw = simple_queryall("SHOW GLOBAL STATUS WHERE Variable_name IN (
            'Uptime',
            'Questions',
            'Slow_queries',
            'Threads_connected',
            'Threads_running',
            'Max_used_connections',
            'Aborted_connects',
            'Aborted_clients',
            'Bytes_received',
            'Bytes_sent',
            'Created_tmp_tables',
            'Created_tmp_disk_tables',
            'Select_full_join',
            'Select_scan',
            'Sort_merge_passes',
            'Table_locks_immediate',
            'Table_locks_waited',
            'Open_tables',
            'Opened_tables',
            'Open_files',
            'Handler_read_key',
            'Handler_read_rnd_next',
            'Key_read_requests',
            'Key_reads',
            'Key_write_requests',
            'Key_writes',
            'Key_blocks_used',
            'Key_blocks_unused',
            'Innodb_buffer_pool_read_requests',
            'Innodb_buffer_pool_reads',
            'Innodb_buffer_pool_read_ahead',
            'Innodb_buffer_pool_read_ahead_evicted',
            'Innodb_buffer_pool_read_ahead_rnd',
            'Innodb_buffer_pool_pages_total',
            'Innodb_buffer_pool_pages_free',
            'Innodb_buffer_pool_pages_data',
            'Innodb_buffer_pool_pages_dirty',
            'Innodb_buffer_pool_wait_free',
            'Innodb_row_lock_waits',
            'Innodb_row_lock_time',
            'Innodb_row_lock_time_avg',
            'Innodb_row_lock_current_waits',
            'Innodb_deadlocks',
            'Innodb_log_waits',
            'Innodb_data_pending_reads',
            'Innodb_data_pending_writes',
            'Innodb_data_pending_fsyncs',
            'Innodb_rows_read',
            'Innodb_rows_inserted',
            'Innodb_rows_updated',
            'Innodb_rows_deleted'
        )");
        $variablesRaw = simple_queryall("SHOW VARIABLES WHERE Variable_name IN (
            'max_connections',
            'table_open_cache',
            'open_files_limit',
            'tmp_table_size',
            'max_heap_table_size',
            'sort_buffer_size',
            'join_buffer_size',
            'key_buffer_size',
            'key_cache_block_size',
            'concurrent_insert',
            'innodb_buffer_pool_size',
            'innodb_log_file_size',
            'innodb_log_buffer_size',
            'innodb_flush_log_at_trx_commit',
            'innodb_file_per_table'
        )");
        $engineStatus = simple_query('SHOW ENGINE INNODB STATUS');

        $status = $this->statusRowsToMap($statusRaw);
        $variables = $this->statusRowsToMap($variablesRaw);

        // Summary hints for modal
        $hints = '';
        if (isset($status['Uptime']) and ($status['Uptime'] > 0) and isset($status['Questions'])) {
            $qps = round($status['Questions'] / $status['Uptime'], 2);
            $hints .= $this->messages->getStyledMessage('QPS: ' . $qps . ' (' . __('Uptime') . ': ' . $status['Uptime'] . 's)', 'info');
        }

        if (isset($status['Innodb_buffer_pool_read_requests']) and isset($status['Innodb_buffer_pool_reads']) and ($status['Innodb_buffer_pool_read_requests'] > 0)) {
            $innodbHit = round((1 - ($status['Innodb_buffer_pool_reads'] / $status['Innodb_buffer_pool_read_requests'])) * 100, 2);
            $hints .= $this->messages->getStyledMessage(__('Buffer pool hit ratio') . ': ' . $innodbHit . '%', $this->getHitRatioStyle($innodbHit));
        }

        if (isset($status['Key_read_requests']) and isset($status['Key_reads']) and ($status['Key_read_requests'] > 0)) {
            $myisamHit = round((1 - ($status['Key_reads'] / $status['Key_read_requests'])) * 100, 2);
            $hints .= $this->messages->getStyledMessage(__('Key cache hit ratio') . ': ' . $myisamHit . '%', $this->getHitRatioStyle($myisamHit));
        }

        if (isset($status['Created_tmp_tables']) and isset($status['Created_tmp_disk_tables']) and ($status['Created_tmp_tables'] > 0)) {
            $tmpDisk = zb_PercentValue($status['Created_tmp_tables'], $status['Created_tmp_disk_tables']);
            $hints .= $this->messages->getStyledMessage(__('Temporary tables on disk') . ': ' . $tmpDisk . '%', $this->getLowRatioStyle($tmpDisk, 10, 25));
        }

        if (isset($status['Table_locks_immediate']) and isset($status['Table_locks_waited'])) {
            $lockTotal = $status['Table_locks_immediate'] + $status['Table_locks_waited'];
            if ($lockTotal > 0) {
                $lockWait = zb_PercentValue($lockTotal, $status['Table_locks_waited']);
                $hints .= $this->messages->getStyledMessage(__('Table lock waits') . ': ' . $lockWait . '%', $this->getLowRatioStyle($lockWait, 1, 5));
            }
        }

        if (isset($status['Max_used_connections']) and isset($variables['max_connections']) and ($variables['max_connections'] > 0)) {
            $connUsage = zb_PercentValue($variables['max_connections'], $status['Max_used_connections']);
            if ($connUsage >= 80) {
                $connStyle = 'warning';
            } else {
                $connStyle = 'info';
            }
            $hints .= $this->messages->getStyledMessage(__('Max used connections') . ': ' . $status['Max_used_connections'] . ' / ' . $variables['max_connections'] . ' (' . $connUsage . '%)', $connStyle);
        }

        if (isset($status['Innodb_deadlocks']) and ($status['Innodb_deadlocks'] > 0)) {
            $hints .= $this->messages->getStyledMessage('Innodb_deadlocks: ' . $status['Innodb_deadlocks'], 'warning');
        }
        if (isset($status['Innodb_buffer_pool_wait_free']) and ($status['Innodb_buffer_pool_wait_free'] > 0)) {
            $hints .= $this->messages->getStyledMessage('Innodb_buffer_pool_wait_free: ' . $status['Innodb_buffer_pool_wait_free'], 'warning');
        }
        if (isset($status['Innodb_log_waits']) and ($status['Innodb_log_waits'] > 0)) {
            $hints .= $this->messages->getStyledMessage('Innodb_log_waits: ' . $status['Innodb_log_waits'], 'warning');
        }
        if (isset($status['Select_full_join']) and ($status['Select_full_join'] > 0)) {
            $hints .= $this->messages->getStyledMessage('Select_full_join: ' . $status['Select_full_join'], 'warning');
        }
        if (isset($status['Sort_merge_passes']) and ($status['Sort_merge_passes'] > 0)) {
            $hints .= $this->messages->getStyledMessage('Sort_merge_passes: ' . $status['Sort_merge_passes'], 'warning');
        }
        if (isset($status['Open_tables']) and isset($variables['table_open_cache']) and ($variables['table_open_cache'] > 0)) {
            $tableCacheUsage = zb_PercentValue($variables['table_open_cache'], $status['Open_tables']);
            if ($tableCacheUsage >= 95) {
                $hints .= $this->messages->getStyledMessage('Open_tables: ' . $status['Open_tables'] . ' / table_open_cache: ' . $variables['table_open_cache'] . ' (' . $tableCacheUsage . '%)', 'warning');
            }
        }
        if (isset($status['Open_files']) and isset($variables['open_files_limit']) and ($variables['open_files_limit'] > 0)) {
            $filesUsage = zb_PercentValue($variables['open_files_limit'], $status['Open_files']);
            if ($filesUsage >= 80) {
                $hints .= $this->messages->getStyledMessage('Open_files: ' . $status['Open_files'] . ' / open_files_limit: ' . $variables['open_files_limit'] . ' (' . $filesUsage . '%)', 'warning');
            }
        }

        $innodbStatusBody = '';
        
        if (!empty($engineStatus) and isset($engineStatus['Status'])) {
            $innodbStatusBody .= wf_tag('pre', false, '', 'style="max-height:480px; overflow:auto; white-space:pre-wrap;"') . htmlspecialchars($engineStatus['Status']) . wf_tag('pre', true);
        } else {
            $innodbStatusBody .= $this->messages->getStyledMessage(__('Nothing to show'), 'warning');
        }

        $result .= wf_delimiter(0);
        if (!empty($hints)) {
            $result .= wf_modal(wf_img('skins/admannouncements.png') . ' ' . __('Unsolicited advice'), __('Unsolicited advice'), $hints, 'ubButton', '800', '600') . ' ';
        }
        $result .= wf_modalAuto(wf_img('skins/log_icon_small.png') . ' ' . 'InnoDB ' . __('Status'), 'InnoDB ' . __('Status'), $innodbStatusBody, 'ubButton');
        $result .= wf_tag('br');

        $result .= wf_tag('h3') . __('Storage engines') . wf_tag('h3', true);
        $result .= $this->renderEngineSummary();

        $sharedKeys = array(
            'Uptime',
            'Questions',
            'Slow_queries',
            'Threads_connected',
            'Threads_running',
            'Max_used_connections',
            'Aborted_connects',
            'Aborted_clients',
            'Bytes_received',
            'Bytes_sent',
            'Created_tmp_tables',
            'Created_tmp_disk_tables',
            'Select_full_join',
            'Select_scan',
            'Sort_merge_passes',
            'Table_locks_immediate',
            'Table_locks_waited',
            'Open_tables',
            'Opened_tables',
            'Open_files',
            'Handler_read_key',
            'Handler_read_rnd_next'
        );
        $result .= wf_tag('h3') . __('Shared') . wf_tag('h3', true);
        $result .= $this->renderParamValueTable($this->pickStatusKeys($status, $sharedKeys));

        $innodbKeys = array(
            'Innodb_buffer_pool_read_requests',
            'Innodb_buffer_pool_reads',
            'Innodb_buffer_pool_read_ahead',
            'Innodb_buffer_pool_read_ahead_evicted',
            'Innodb_buffer_pool_read_ahead_rnd',
            'Innodb_buffer_pool_pages_total',
            'Innodb_buffer_pool_pages_free',
            'Innodb_buffer_pool_pages_data',
            'Innodb_buffer_pool_pages_dirty',
            'Innodb_buffer_pool_wait_free',
            'Innodb_row_lock_waits',
            'Innodb_row_lock_time',
            'Innodb_row_lock_time_avg',
            'Innodb_row_lock_current_waits',
            'Innodb_deadlocks',
            'Innodb_log_waits',
            'Innodb_data_pending_reads',
            'Innodb_data_pending_writes',
            'Innodb_data_pending_fsyncs',
            'Innodb_rows_read',
            'Innodb_rows_inserted',
            'Innodb_rows_updated',
            'Innodb_rows_deleted'
        );
        $result .= wf_tag('h3') . 'InnoDB' . wf_tag('h3', true);
        $result .= $this->renderParamValueTable($this->pickStatusKeys($status, $innodbKeys));

        $myisamKeys = array(
            'Key_read_requests',
            'Key_reads',
            'Key_write_requests',
            'Key_writes',
            'Key_blocks_used',
            'Key_blocks_unused'
        );
        $result .= wf_tag('h3') . 'MyISAM' . wf_tag('h3', true);
        $result .= $this->renderParamValueTable($this->pickStatusKeys($status, $myisamKeys));

        $configKeys = array(
            'max_connections',
            'table_open_cache',
            'open_files_limit',
            'tmp_table_size',
            'max_heap_table_size',
            'sort_buffer_size',
            'join_buffer_size',
            'key_buffer_size',
            'key_cache_block_size',
            'concurrent_insert',
            'innodb_buffer_pool_size',
            'innodb_log_file_size',
            'innodb_log_buffer_size',
            'innodb_flush_log_at_trx_commit',
            'innodb_file_per_table'
        );
        $byteKeys = array(
            'tmp_table_size' => true,
            'max_heap_table_size' => true,
            'sort_buffer_size' => true,
            'join_buffer_size' => true,
            'key_buffer_size' => true,
            'innodb_buffer_pool_size' => true,
            'innodb_log_file_size' => true,
            'innodb_log_buffer_size' => true
        );
        $result .= wf_tag('h3') . __('Configuration') . wf_tag('h3', true);
        $result .= $this->renderParamValueTable($this->pickStatusKeys($variables, $configKeys), $byteKeys);

        return ($result);
    }

    /**
     * Renders Database stats tab content with PHP driver info
     * 
     * @return string
     */
    public function renderStatsTab() {
        global $ubillingDatabaseDriver;
        $result = '';
        $result .= $this->messages->getStyledMessage(__('Using MySQL PHP extension') . ': ' . $ubillingDatabaseDriver, 'info');
        $result .= wf_tag('table', false, 'sortable', 'width="100%" border="0"') . $this->renderStats() . wf_tag('table', true);
        return ($result);
    }

    /**
     * Renders full database info page content
     * 
     * @return string
     */
    public function render() {
        $result = '';
        $result .= $this->renderControls() . ' ';
        $result .= wf_AjaxLoader();
        $result .= wf_AjaxLink(self::URL_ME . '&' . self::ROUTE_STATS . '=true', wf_img_sized('skins/icon_stats.gif', '', 16, 16) . ' ' . __('Database stats'), 'dbscontainer', false, 'ubButton');
        $result .= wf_AjaxLink(self::URL_ME . '&' . self::ROUTE_CHECK . '=true', wf_img_sized('skins/icon_repair.gif', '', 16, 16) . ' ' . __('Check database'), 'dbscontainer', false, 'ubButton');
        if (cfr('ROOT')) {
            $result .= wf_Link(DBmon::URL_ME, wf_img('skins/icon_time_small.png') . ' ' . __('Database monitor'), false, 'ubButton') . ' ';
            $result .= wf_AjaxLink(self::URL_ME . '&' . self::ROUTE_PERF . '=true', wf_img('skins/icon_speed.gif') . ' ' . __('Performance'), 'dbscontainer', false, 'ubButton');
            $result .= wf_Link(DbConvert::URL_ME, wf_img('skins/icon_restoredb.png') . ' ' . __('Database conversion'), false, 'ubButton') . ' ';
            if (SQL_DEBUG) {
                $backUrl = '';
                if (!empty($_SERVER['REQUEST_URI'])) {
                    $backUrl = '&back=' . base64_encode($_SERVER['REQUEST_URI']);
                }
                $result .= wf_Link('?module=sqldebug' . $backUrl, wf_img('skins/log_icon_small.png') . ' ' . __('All SQL queries log'), true, 'ubButton');
            }
        }

        $result .= wf_tag('br');
        $result .= wf_AjaxContainer('dbrepaircontainer');
        $result .= wf_tag('div', false, '', 'id="dbscontainer"') . $this->renderStatsTab() . wf_tag('div', true);
        return ($result);
    }

}
