<?php

/**
 * Optional statistics for one ZTE collector. Keep only counters, elapsed times
 * and numeric ONU indexes. Never persist SNMP commands, replies or cache data.
 */
class PonZteProfile {

    const PATH = 'exports/pondata/races/ZTEPROFILE_';
    const HISTORY = 10;
    const SLOWEST = 10;

    protected $oltId;
    protected $mode;
    protected $columns = array();
    protected $started;
    protected $time;
    protected $samples = array();
    protected $slow = array();
    protected $unexpected = array();
    protected $pollType;
    protected $signalColumn;

    /**
     * Resolve the OIDs once, including template overrides and IF-MIB fallbacks.
     *
     * @param int $oltId
     * @param int $mode
     * @param array $template
     */
    public function __construct($oltId, $mode, $template) {
        $this->oltId = (int) $oltId;
        $this->mode = $mode;
        $this->pollType = ($template['signal']['POLLTYPE'] == 'fast') ? 'fast' : 'default';
        $this->signalColumn = ($template['signal']['SIGNALTYPE'] == 'ONURX') ? 'ONURXINDEX' : 'SIGINDEX';
        $columns = array('MACINDEX', 'SNINDEX', 'SIGINDEX', 'ONURXINDEX', 'DISTANCE', 'EPONSTATUS',
            'DEREGREASON', 'LASTDEREGTIME', 'DEREGREASONIFINDEX', 'LASTDEREGTIMEIFINDEX',
            'INTERFACENAME', 'ALLCARDS', 'FDBINDEX', 'FDBINDEXAN', 'UPTIME', 'TEMPERATURE');
        foreach (array('signal', 'misc', 'onu_reg', 'system') as $section) {
            foreach ($columns as $column) {
                if (!empty($template[$section][$column])) {
                    $this->columns[trim($template[$section][$column], '.')] = $column;
                }
            }
        }
        $this->columns[trim(PonZte::OID_IFNAME, '.')] = 'IFNAME';
        $this->columns[trim(PonZte::OID_IFDESCR, '.')] = 'IFDESCR';
    }

    /**
     * Starts a clean sample even if the collector instance is reused.
     *
     * @return void
     */
    public function start() {
        $this->samples = array();
        $this->slow = array();
        $this->unexpected = array();
        $this->started = time();
        $this->time = microtime(true);
    }

    /**
     * Record one operation. Times are in milliseconds.
     *
     * @param string $name
     * @param float $ms
     * @param int $rows
     * @param bool $empty
     * @param bool $timeout
     *
     * @return void
     */
    protected function record($name, $ms, $rows, $empty = false, $timeout = false) {
        if (!isset($this->samples[$name])) {
            $this->samples[$name] = array('times' => array(), 'rows' => 0, 'empty' => 0, 'timeout' => 0, 'unexpected' => 0);
        }
        $this->samples[$name]['times'][] = $ms;
        $this->samples[$name]['rows'] += $rows;
        $this->samples[$name]['empty'] += (int) $empty;
        $this->samples[$name]['timeout'] += (int) $timeout;
    }

    /**
     * Group individual walks by column. Count bindings, not continuation lines.
     * An empty reply alone is not evidence of a timeout.
     *
     * @param string $oid
     * @param string $raw
     * @param float $ms
     *
     * @return void
     */
    public function recordWalk($oid, $raw, $ms) {
        $key = trim($oid, '.');
        $index = '';
        $name = 'SNMP';
        if (isset($this->columns[$key])) {
            $name = $this->columns[$key];
        } else {
            foreach ($this->columns as $prefix => $column) {
                if (strpos($key, $prefix . '.') === 0) {
                    $name = $column;
                    $suffix = substr($key, strlen($prefix) + 1);
                    if (preg_match('/^\d{1,10}(?:\.\d{1,10})?$/D', $suffix)) {
                        $index = $suffix;
                    }
                    break;
                }
            }
        }
        $raw = trim((string) $raw);
        $rows = preg_match_all('/^\.?\d+(?:\.\d+)+[ \t]*=[ \t]*(?![ \t]*(?:No Such|No more variables))/im', $raw, $matches);
        $timeout = preg_match('/^Timeout\b/im', $raw);
        $this->record($name, $ms, $rows, $raw === '', $timeout);
        // A walk for a single ONU may return the next port or a whole subtree.
        $unexpected = ($index !== '' and $rows and ($rows > 1 or !preg_match('/^\.?' . preg_quote($key, '/') . '\s*=/', $raw)));
        $this->samples[$name]['unexpected'] += (int) $unexpected;
        if ($this->mode == 2) {
            $status = $timeout ? 'Timeout' : ($raw === '' ? '∅' : ($unexpected ? 'OID ≠' : ''));
            $entry = array('name' => $name, 'index' => $index, 'ms' => round($ms, 3), 'rows' => $rows, 'status' => $status);
            if ($unexpected and count($this->unexpected) < self::SLOWEST) {
                $this->unexpected[] = $entry;
            }
            $this->slow[] = $entry;
            if (count($this->slow) > self::SLOWEST) {
                $min = 0;
                foreach ($this->slow as $id => $each) {
                    if ($each['ms'] < $this->slow[$min]['ms']) {
                        $min = $id;
                    }
                }
                array_splice($this->slow, $min, 1);
            }
        }
    }

    /**
     * Track accepted records separately from raw SNMP bindings.
     *
     * @param string $oid
     * @param int $count
     * @return void
     */
    public function matchedOid($oid, $count) {
        $key = trim($oid, '.');
        if (isset($this->columns[$key], $this->samples[$this->columns[$key]])) {
            $this->samples[$this->columns[$key]]['matched'] = $count;
        }
    }

    /**
     * Count saved records, including multiple learned MACs behind one ONU.
     *
     * @param string $method
     * @param mixed $data
     * @param float $ms
     *
     * @return void
     */
    public function recordWrite($method, $data, $ms) {
        $rows = is_array($data) ? count($data) : 1;
        if ($method == 'writeFdb') {
            $rows = array_sum(array_map('count', $data));
        }
        if ($method == 'writeOnuCache') {
            $column = isset($this->samples['MACINDEX']) ? 'MACINDEX' : 'SNINDEX';
        } elseif ($method == 'writeSignals') {
            $column = $this->signalColumn;
        } elseif ($method == 'writeDistances') {
            $column = 'DISTANCE';
        }
        if (isset($column, $this->samples[$column])) {
            $this->samples[$column]['matched'] = $rows;
        }
        $this->record($method, $ms, $rows);
    }

    /**
     * Read a bounded history. Incomplete files do not prevent the next poll.
     *
     * @param int $oltId
     *
     * @return array
     */
    public static function read($oltId) {
        $file = self::PATH . (int) $oltId;
        $result = array();
        if (is_file($file)) {
            $data = json_decode((string) @file_get_contents($file), true);
            if (is_array($data)) {
                foreach (array_slice($data, 0, self::HISTORY) as $run) {
                    if (isset($run['start'], $run['ms'], $run['snmp'], $run['cache'], $run['memory'],
                        $run['poll'], $run['mode'], $run['stats'], $run['slow']) and is_array($run['stats']) and is_array($run['slow'])) {
                        $result[] = $run;
                    }
                }
            }
        }
        return ($result);
    }

    /**
     * Save one completed run. PONizer already serializes polls for this OLT.
     * Do not hold up the collector if its optional history cannot be written.
     *
     * @return void
     */
    public function finish() {
        $total = (microtime(true) - $this->time) * 1000;
        $run = array('start' => $this->started, 'mode' => $this->mode, 'poll' => $this->pollType,
            'ms' => round($total, 3), 'snmp' => 0, 'cache' => 0, 'memory' => memory_get_peak_usage(true),
            'stats' => array(), 'slow' => $this->slow, 'unexpected' => $this->unexpected);
        foreach ($this->samples as $name => $sample) {
            $times = $sample['times'];
            sort($times, SORT_NUMERIC);
            $count = count($times);
            $sum = array_sum($times);
            $group = (strpos($name, 'write') === 0) ? 'cache' : 'snmp';
            $run[$group] += $sum;
            $run['stats'][$name] = array('count' => $count, 'rows' => $sample['rows'], 'empty' => $sample['empty'],
                'unexpected' => $sample['unexpected'], 'matched' => isset($sample['matched']) ? $sample['matched'] : null,
                'timeout' => $sample['timeout'], 'ms' => round($sum, 3), 'avg' => round($sum / $count, 3),
                'p95' => round($times[ceil(0.95 * $count) - 1], 3), 'p99' => round($times[ceil(0.99 * $count) - 1], 3),
                'max' => round(end($times), 3));
        }
        $run['snmp'] = round($run['snmp'], 3);
        $run['cache'] = round($run['cache'], 3);
        if ($run['slow']) {
            $times = array();
            foreach ($run['slow'] as $each) {
                $times[] = $each['ms'];
            }
            array_multisort($times, SORT_DESC, SORT_NUMERIC, $run['slow']);
        }
        $history = self::read($this->oltId);
        array_unshift($history, $run);
        $json = json_encode(array_slice($history, 0, self::HISTORY));
        $file = self::PATH . $this->oltId;
        $temp = $file . '.tmp';
        if ($json !== false and (@file_put_contents($temp, $json, LOCK_EX) !== strlen($json) or !@rename($temp, $file))) {
            @unlink($temp);
        }
    }

    /**
     * Build a report row with Ubilling's regular table styles.
     *
     * @param array $values
     * @param string $class
     * @return string
     */
    protected static function row($values, $class = 'row5') {
        $cells = '';
        foreach ($values as $value) {
            $cells .= wf_TableCell($value);
        }
        return (wf_TableRow($cells, $class));
    }

    /**
     * Show the last completed polls and the details of one selected poll.
     * Use the start time for links so a newer run does not change the selection.
     *
     * @param int $oltId
     * @param string $url
     * @param int $start
     * @return string
     */
    public static function render($oltId, $url, $start = 0) {
        $history = self::read($oltId);
        if (!$history) {
            return (__('Nothing to show'));
        }
        $rows = self::row(array(__('from'), __('Mode'), __('Total') . ' (ms)', 'SNMP (ms)',
            __('Cache') . ' (ms)', __('Processing') . ' (ms)', __('Memory usage') . ' (MiB)'), 'row1');
        $selected = reset($history);
        foreach ($history as $run) {
            $stamp = (int) $run['start'];
            if ($start == $stamp) {
                $selected = $run;
            }
            $link = wf_Link($url . '&zterun=' . $stamp, date('Y-m-d H:i:s', $stamp));
            $other = max(0, $run['ms'] - $run['snmp'] - $run['cache']);
            $rows .= self::row(array($link, (int) $run['mode'] . ' / ' . htmlspecialchars($run['poll'], ENT_QUOTES, 'UTF-8'),
                round($run['ms'], 2), round($run['snmp'], 2), round($run['cache'], 2), round($other, 2),
                round($run['memory'] / 1048576, 1)));
        }
        $result = wf_TableBody($rows, '100%');
        $result .= wf_tag('h3') . __('Details') . ' ' . date('Y-m-d H:i:s', $selected['start']) . wf_tag('h3', true);
        $rows = self::row(array(__('Operation'), __('Count'), __('Rows'), __('Result'), '∅', __('Timeout'), 'OID ≠',
            __('Total') . ' (ms)', 'Avg (ms)', 'P95 (ms)', 'P99 (ms)', 'Max (ms)'), 'row1');
        foreach ($selected['stats'] as $name => $stat) {
            $write = (strpos($name, 'write') === 0);
            $rows .= self::row(array(htmlspecialchars($name, ENT_QUOTES, 'UTF-8'), (int) $stat['count'],
                (int) $stat['rows'], isset($stat['matched']) ? (int) $stat['matched'] : '-',
                $write ? '-' : (int) $stat['empty'], $write ? '-' : (int) $stat['timeout'], $write ? '-' : (int) $stat['unexpected'],
                (float) $stat['ms'], (float) $stat['avg'], (float) $stat['p95'], (float) $stat['p99'], (float) $stat['max']));
        }
        $result .= wf_TableBody($rows, '100%', 0, 'sortable');
        $lists = array('slow' => 'SNMP · Top ' . count($selected['slow']) . ' (ms)', 'unexpected' => 'OID ≠');
        foreach ($lists as $key => $heading) {
            if (empty($selected[$key])) {
                continue;
            }
            $result .= wf_tag('h3') . $heading . wf_tag('h3', true);
            $rows = self::row(array(__('Operation'), 'ONU ID / ifIndex', __('Status'), __('Rows'), __('Time') . ' (ms)'), 'row1');
            foreach ($selected[$key] as $each) {
                $rows .= self::row(array(htmlspecialchars($each['name'], ENT_QUOTES, 'UTF-8'),
                    htmlspecialchars($each['index'], ENT_QUOTES, 'UTF-8'), htmlspecialchars($each['status'], ENT_QUOTES, 'UTF-8'),
                    (int) $each['rows'], (float) $each['ms']));
            }
            $result .= wf_TableBody($rows, '100%');
        }
        return ($result);
    }
}

/**
 * Time the existing SNMPHelper and OLTAttractor calls only while profiling.
 * Forward walk options and results unchanged, including GPON hex mode.
 */
class PonZteProfileProxy {

    protected $target;
    protected $profile;

    /**
     * @param SNMPHelper|OLTAttractor $target
     * @param PonZteProfile $profile
     */
    public function __construct($target, $profile) {
        $this->target = $target;
        $this->profile = $profile;
    }

    /**
     * @param string $method
     * @param array $args
     * @return mixed
     */
    public function __call($method, $args) {
        $start = microtime(true);
        $result = call_user_func_array(array($this->target, $method), $args);
        $ms = (microtime(true) - $start) * 1000;
        if ($method == 'walk') {
            $this->profile->recordWalk($args[2], $result, $ms);
        } elseif (strpos($method, 'write') === 0) {
            $this->profile->recordWrite($method, $args[0], $ms);
        }
        return ($result);
    }
}
