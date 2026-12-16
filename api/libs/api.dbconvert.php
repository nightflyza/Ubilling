<?php

/**
 * Database engine/encoding conversion dump generator
 */
class DbConvert {

    /**
     * System messages helper instance placeholder
     *
     * @var object
     */
    protected $messages = '';

    /**
     * Selected target storage engine
     *
     * @var string
     */
    protected $targetEngine = 'MyISAM';

    /**
     * Selected target collation
     *
     * @var string
     */
    protected $targetEncoding = 'utf8mb3_general_ci';

    /**
     * Last generated conversion queries text for preview
     *
     * @var string
     */
    protected $lastQueries = '';

    /**
     * Tables that should never be converted
     *
     * @var array
     */
    protected $ignoredTables = array();

    /**
     * Some predefined URLs and routes
     */
    const URL_ME = '?module=dbconvert';
    const ROUTE_DO = 'gendump';
    const DUMP_PATH = 'content/backups/sql/database_convert.sql';

    public function __construct() {
        $this->initMessages();
        $this->setOptions();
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
     * Sets selected target options from request
     *
     * @return void
     */
    protected function setOptions() {
        if (ubRouting::checkPost('targetengine')) {
            $engine = ubRouting::post('targetengine');
            $availableEngines = $this->getAvailableEngines();
            if (isset($availableEngines[$engine])) {
                $this->targetEngine = $engine;
            }
        }

        if (ubRouting::checkPost('targetencoding')) {
            $encoding = ubRouting::post('targetencoding');
            $availableEncodings = $this->getAvailableEncodings();
            if (isset($availableEncodings[$encoding])) {
                $this->targetEncoding = $encoding;
            }
        }
    }

    /**
     * Returns available storage engines selector map
     *
     * @return array
     */
    protected function getAvailableEngines() {
        $result = array(
            'MyISAM' => 'MyISAM',
            'InnoDB' => 'InnoDB'
        );
        return ($result);
    }

    /**
     * Returns available collations selector map
     *
     * @return array
     */
    protected function getAvailableEncodings() {
        $result = array(
            'utf8mb3_general_ci' => 'utf8mb3',
            'utf8mb4_general_ci' => 'utf8mb4'
        );
        return ($result);
    }

    /**
     * Extracts charset name from collation
     *
     * @param string $collation
     *
     * @return string
     */
    protected function getCharsetFromCollation($collation) {
        $result = '';
        if (!empty($collation)) {
            $parts = explode('_', strtolower($collation));
            $result = $parts[0];
            // utf8 and utf8mb3 are aliases in MySQL
            if ($result === 'utf8') {
                $result = 'utf8mb3';
            }
        }
        return ($result);
    }

    /**
     * Returns charset name for CONVERT TO CHARACTER SET
     *
     * @param string $targetEncoding
     *
     * @return string
     */
    protected function getConvertCharset($targetEncoding) {
        $charset = $this->getCharsetFromCollation($targetEncoding);
        $result = 'utf8';
        if ($charset === 'utf8mb4') {
            $result = 'utf8mb4';
        }
        return ($result);
    }

    /**
     * Checks whether table collation needs conversion
     *
     * @param string $currentCollation
     * @param string $targetEncoding
     *
     * @return bool
     */
    protected function needsEncodingFix($currentCollation, $targetEncoding) {
        $currentCharset = $this->getCharsetFromCollation($currentCollation);
        $targetCharset = $this->getCharsetFromCollation($targetEncoding);
        $result = true;
        if ($currentCharset !== '' and $currentCharset === $targetCharset) {
            $result = false;
        }
        return ($result);
    }

    /**
     * Returns BASE TABLE rows from information_schema
     *
     * @return array
     */
    protected function getBaseTables() {
        $result = array();
        $query = "SELECT `TABLE_NAME`, `TABLE_COLLATION`, `ENGINE`, `TABLE_TYPE`
                  FROM `information_schema`.`TABLES`
                  WHERE `TABLE_SCHEMA` = DATABASE()
                  AND `TABLE_TYPE` = 'BASE TABLE'
                  ORDER BY `TABLE_NAME` ASC";
        $all = simple_queryall($query);
        if (!empty($all)) {
            $result = $all;
        }
        return ($result);
    }

    /**
     * Builds conversion report and ALTER queries for selected targets
     *
     * @return array
     */
    public function buildConversionPlan() {
        $result = array(
            'issues' => array(),
            'engineQueries' => array(),
            'encodingQueries' => array(),
            'okCount' => 0,
            'ignoredCount' => 0,
            'checkedCount' => 0
        );

        $tables = $this->getBaseTables();
        if (!empty($tables)) {
            foreach ($tables as $io => $each) {
                $tableName = $each['TABLE_NAME'];
                $result['checkedCount']++;

                if (in_array($tableName, $this->ignoredTables)) {
                    $result['ignoredCount']++;
                } else {
                    $currentCollation = $each['TABLE_COLLATION'];
                    $currentEngine = $each['ENGINE'];
                    if ($currentEngine === null) {
                        $currentEngine = '';
                    }

                    $encodingNeedsFix = $this->needsEncodingFix($currentCollation, $this->targetEncoding);
                    $engineNeedsFix = (strtoupper(trim($currentEngine)) !== strtoupper(trim($this->targetEngine)));

                    if ($encodingNeedsFix or $engineNeedsFix) {
                        $issueParts = array();
                        if ($engineNeedsFix) {
                            $issueParts[] = __('Engine') . ': ' . $currentEngine . ' -> ' . $this->targetEngine;
                            $result['engineQueries'][] = 'ALTER TABLE `' . $tableName . '` ENGINE=' . $this->targetEngine . ';';
                        }
                        if ($encodingNeedsFix) {
                            $issueParts[] = __('Encoding') . ': ' . $currentCollation . ' -> ' . $this->targetEncoding;
                            $targetCharset = $this->getConvertCharset($this->targetEncoding);
                            $result['encodingQueries'][] = 'ALTER TABLE `' . $tableName . '` CONVERT TO CHARACTER SET ' . $targetCharset . ' COLLATE ' . $this->targetEncoding . ';';
                        }
                        $result['issues'][] = array(
                            'table' => $tableName,
                            'engine' => $currentEngine,
                            'collation' => $currentCollation,
                            'details' => implode(', ', $issueParts)
                        );
                    } else {
                        $result['okCount']++;
                    }
                }
            }
        }

        return ($result);
    }

    /**
     * Saves conversion dump if conversion is required
     *
     * @return string
     */
    public function generateDump() {
        $result = '';
        $this->lastQueries = '';
        $plan = $this->buildConversionPlan();
        $allQueries = array_merge($plan['engineQueries'], $plan['encodingQueries']);

        if (empty($allQueries)) {
            if (file_exists(self::DUMP_PATH)) {
                @unlink(self::DUMP_PATH);
            }
            $result .= $this->messages->getStyledMessage(__('Database is already in the selected format'), 'success');
        } else {
            $dumpBody = '';
            $dumpBody .= '-- Ubilling database conversion dump' . PHP_EOL;
            $dumpBody .= '-- Generated: ' . curdatetime() . PHP_EOL;
            $dumpBody .= '-- Target engine: ' . $this->targetEngine . PHP_EOL;
            $dumpBody .= '-- Target encoding: ' . $this->targetEncoding . PHP_EOL;
            $dumpBody .= '-- Tables to convert: ' . sizeof($plan['issues']) . PHP_EOL;
            $dumpBody .= PHP_EOL;
            foreach ($allQueries as $io => $query) {
                $dumpBody .= $query . PHP_EOL;
            }

            $saved = file_put_contents(self::DUMP_PATH, $dumpBody);
            if ($saved === false) {
                $result .= $this->messages->getStyledMessage(__('Failed to save conversion dump') . ': ' . self::DUMP_PATH, 'error');
            } else {
                log_register('DBCONVERT DUMP GENERATED `' . $this->targetEngine . '`/`' . $this->targetEncoding . '` TABLES `' . sizeof($plan['issues']) . '`');
                $this->lastQueries = $dumpBody;
                $result .= $this->messages->getStyledMessage(__('Conversion dump saved') . ': ' . self::DUMP_PATH, 'success');
                $result .= $this->renderIssuesTable($plan);
            }
        }

        return ($result);
    }

    /**
     * Returns true when conversion queries preview is available
     *
     * @return bool
     */
    public function hasQueriesPreview() {
        $result = false;
        if (!empty($this->lastQueries)) {
            $result = true;
        }
        return ($result);
    }

    /**
     * Renders conversion queries preview in read-only CMIRR SQL editor
     *
     * @return string
     */
    public function renderQueriesPreview() {
        $result = '';
        if (!empty($this->lastQueries)) {
            $cmirr = new CMIRR();
            $cmirr->setMode('text/x-sql');
            $cmirr->setHintOptions('sql');
            $cmirr->setReadOnly(true);
            $cmirr->setEnableSearch(true);
            $cmirr->setStyle('
            #editor-container {
                width: 100% !important;
                height: 55vh;
                border: 1px solid #ccc;
            }

            .CodeMirror {
                height: 100%;
                width: 100%;
                font-size: 14px;
            }
            ');
            $result .= $cmirr->getEditorArea('dbconvert_queries_preview', $this->lastQueries, 120, 25);
        }
        return ($result);
    }

    /**
     * Renders mismatched tables table
     *
     * @param array $plan
     *
     * @return string
     */
    protected function renderIssuesTable($plan) {
        $result = '';
        if (!empty($plan['issues'])) {
            $cells = wf_TableCell(__('Table name'));
            $cells .= wf_TableCell(__('Engine'));
            $cells .= wf_TableCell(__('Encoding'));
            $cells .= wf_TableCell(__('Details'));
            $rows = wf_TableRow($cells, 'row1');
            foreach ($plan['issues'] as $io => $each) {
                $cells = wf_TableCell($each['table']);
                $cells .= wf_TableCell($each['engine']);
                $cells .= wf_TableCell($each['collation']);
                $cells .= wf_TableCell($each['details']);
                $rows .= wf_TableRow($cells, 'row3');
            }
            $result .= wf_tag('h3') . __('Tables requiring conversion') . ': ' . sizeof($plan['issues']) . wf_tag('h3', true);
            $result .= wf_TableBody($rows, '100%', 0, 'sortable');
        }
        return ($result);
    }

    /**
     * Renders module controls and target selectors form
     *
     * @return string
     */
    public function renderControls() {
        $result = '';
        $result .= wf_BackLink(DbInfo::URL_ME);
        $result .= wf_delimiter();

        $inputs = '';
        $inputs .= wf_Selector('targetengine', $this->getAvailableEngines(), __('Engine'), $this->targetEngine, false) . ' ';
        $inputs .= wf_Selector('targetencoding', $this->getAvailableEncodings(), __('Encoding'), $this->targetEncoding, false) . ' ';
        $inputs .= wf_HiddenInput(self::ROUTE_DO, 'true');
        $inputs .= wf_Submit(__('Generate conversion dump'));
        $result .= wf_Form(self::URL_ME, 'POST', $inputs, 'glamour');

        return ($result);
    }

    /**
     * Renders current dump file info if present
     *
     * @return string
     */
    public function renderDumpInfo() {
        $result = '';
        if (file_exists(self::DUMP_PATH)) {
            $size = stg_convert_size(filesize(self::DUMP_PATH));
            $date = date('Y-m-d H:i:s', filemtime(self::DUMP_PATH));
            $result .= $this->messages->getStyledMessage(__('Existing conversion dump') . ': ' . self::DUMP_PATH . ' (' . $size . ', ' . $date . ')', 'info');
        }
        return ($result);
    }

    /**
     * Renders default module intro content
     *
     * @return string
     */
    public function renderIntro() {
        $result = '';
        $result .= $this->renderDumpInfo();
        $result .= $this->messages->getStyledMessage(__('Select target engine and encoding, then generate conversion dump'), 'info');
        return ($result);
    }

}
