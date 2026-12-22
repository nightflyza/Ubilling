<?php

/**
 * Offline HAL routing and cache checks. Run with php docs/clitools/ponhalcheck.php
 * Uses the application autoloader and templates with in-memory SNMP and OLT data.
 */
if (PHP_SAPI != 'cli') {
    die();
}

chdir(__DIR__ . '/../..');
require_once('api/api.autolader.php');
require_once('api/libs/api.compat.php');
require_once('api/libs/api.networking.php');
require_once('api/libs/api.ubconfig.php');
require_once('modules/system/filesystem.php');

date_default_timezone_set('UTC');
error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) {
    if (error_reporting() & $level) {
        throw new ErrorException($message, 0, $level, $file, $line);
    }
});

/**
 * Never read the installation settings.
 */
class PonHalCheckConfig extends UbillingConfig {

    public function __construct($version, $showOnline = null) {
        $this->alterCfg = array();
        if ($version !== null) {
            $this->alterCfg['ZTEPON_ENABLE_NEW_CLASS_VERSION'] = $version;
        }
        if ($showOnline !== null) {
            $this->alterCfg['ZTEPON_SHOW_DEREG_ONLINE'] = $showOnline;
        }
    }
}

/**
 * Allow only the expected walks for this template.
 */
class SNMPHelper {

    public static $rows = array();
    public static $walks = array();

    public function walk($address, $community, $oid, $cache) {
        if (!isset(self::$rows[$oid])) {
            throw new Exception('Unexpected SNMP walk ' . $oid);
        }
        self::$walks[] = $oid;
        return (self::$rows[$oid]);
    }
}

/**
 * PONizer also references these path constants when the class is loaded.
 */
class OLTAttractor {

    const SIGCACHE_PATH = '';
    const SIGCACHE_EXT = '';
    const DISTCACHE_PATH = '';
    const DISTCACHE_EXT = '';
    const ONUCACHE_PATH = '';
    const ONUCACHE_EXT = '';
    const INTCACHE_PATH = '';
    const INTCACHE_EXT = '';
    const INTDESCRCACHE_EXT = '';
    const FDBCACHE_PATH = '';
    const FDBCACHE_EXT = '';
    const DEREGCACHE_PATH = '';
    const DEREGCACHE_EXT = '';
    const UPTIME_PATH = '';
    const UPTIME_EXT = '';
    const TEMPERATURE_PATH = '';
    const TEMPERATURE_EXT = '';
    const MACDEVIDCACHE_PATH = '';
    const MACDEVIDCACHE_EXT = '';
    const ONUSIG_PATH = '';

    public static $writes = array();
    public static $events = array();
    public static $signals = array();
    protected $id;

    public function __construct($oltid = 0) {
        $this->id = $oltid;
    }

    public function readDeregs() {
        return (self::$events[$this->id]);
    }

    public function readSignals() {
        return (self::$signals[$this->id]);
    }

    public function getDeregsAll() {
        return (self::$events[1] + self::$events[2]);
    }

    public function __call($method, $args) {
        self::$writes[] = array($method, $args);
    }
}

/**
 * Run the regular PONizer poll without database access, locks or logging.
 */
class PonHalCheck extends PONizer {

    public function __construct($template) {
        global $ubillingConfig;
        $this->ubConfig = $ubillingConfig;
        $this->loadAlter();
        $this->allOltDevices[1] = 'Test OLT';
        $this->allOltSnmp[1] = array('ip' => '192.0.2.1', 'community' => '', 'modelid' => 1, 'nofdbquery' => false);
        $this->snmpTemplates[1] = $template;
    }

    /**
     * Run the chart formatter without touching any live ONU histories.
     */
    public static function historyCsv($data, $prefix) {
        $handle = fopen('php://memory', 'w+');
        fwrite($handle, $data);
        rewind($handle);
        ob_start();
        self::outputOnuHistory($handle, $prefix);
        $result = ob_get_clean();
        fclose($handle);
        return ($result);
    }

    public function card($onu, $offline) {
        $this->oltData = new OLTAttractor();
        $this->allOnu[1] = $onu;
        return ($this->renderOnuMiscStats(1, array('isoffline' => $offline, 'polltime' => 0, 'pollnow' => false)));
    }

    protected function loadDistanceCache() {
    }

    protected function loadInterfaceCache() {
    }

    public function flushOnuAjListCache($oltId) {
    }

    protected function isPollingLocked($oltId) {
        return (false);
    }

    protected function pollingStatsUpdate($oltId, $pollingStartTime = 0, $pollingEndTime = 0, $finished = false) {
    }

    public function logPoll($oltId, $logData) {
        if (stripos($logData, 'FAIL') !== false or stripos($logData, 'FATAL') !== false) {
            throw new Exception($logData);
        }
    }
}

/**
 * @param array $template
 * @param string|null $version
 * @param array $rows
 * @param array $writes
 *
 * @return void
 */
function checkPonHal($template, $version, $rows, $writes) {
    global $ubillingConfig;
    $ubillingConfig = new PonHalCheckConfig($version);
    SNMPHelper::$rows = $rows;
    SNMPHelper::$walks = array();
    OLTAttractor::$writes = array();
    $poller = new PonHalCheck($template);
    $poller->pollOltSignal(1, true);
    if (SNMPHelper::$walks !== array_keys($rows) or OLTAttractor::$writes !== $writes) {
        throw new Exception($template['define']['DEVICE'] . ' unexpected walks or writes ' .
            var_export(array(SNMPHelper::$walks, OLTAttractor::$writes), true));
    }
}

$versions = array(null, '0', 'invalid', '1');
foreach (array('Huawei-MA-Gpon', 'Huawei-MA58xx-Gpon', 'Eltex-LTP') as $model) {
    $template = rcms_parse_ini_file('config/snmptemplates/' . $model, true);
    $signal = $template['signal'];
    $eltex = ($model == 'Eltex-LTP');
    $fast = ($model == 'Huawei-MA58xx-Gpon');
    $first = '4194304000.0';
    $second = '4194304000.2';
    $sn = $signal['SNINDEX'];
    $sig = $signal['SIGINDEX'];
    $rows = array($sn => $sn . '.' . $first . ' = Hex-STRING: 48 57 54 43 11 22 33 44' . "\n" .
        $sn . '.' . $second . ' = STRING: "HWTC1234"');
    $online = $sig . $first . ' = INTEGER: -2111';
    $offline = $sig . $second . ' = INTEGER: ' . $signal['DOWNVALUE'];
    if ($fast) {
        $rows[rtrim($sig, '.')] = $online . "\n" . $offline;
    } else {
        $rows[$sig . $first] = $online;
        $rows[$sig . $second] = $offline;
    }

    // Eltex decodes the vendor prefix, Huawei retains all eight bytes in hex.
    $prefix = $eltex ? 'HWTC' : '48575443';
    $firstSn = $prefix . '11223344';
    $secondSn = $prefix . '31323334';
    $level = $eltex ? -211.1 : -21.11;
    $writes = array(
        array('writeSignalHistory', array($firstSn, $level)),
        array('writeSignalHistory', array($secondSn, -9000)),
        array('writeSignals', array(array($firstSn => $level, $secondSn => 'Offline')))
    );
    if (!$eltex) {
        $dist = $signal['DISTANCE'];
        $one = $dist . '.' . $first . ' = INTEGER: 320';
        $two = $dist . '.' . $second . ' = INTEGER: 604';
        if ($fast) {
            $rows[$dist] = $one . "\n" . $two;
        } else {
            $rows[$dist . '.' . $first] = $one;
            $rows[$dist . '.' . $second] = $two;
        }
        $writes[] = array('writeDistances', array(array($firstSn => '320', $secondSn => '604')));
        if ($fast) {
            $name = $template['misc']['INTERFACENAME'];
            $rows[$name] = $name . '.4194304000 = STRING: GPON 0/5/1';
            $writes[] = array('writeInterfaces', array(array($firstSn => 'GPON 0/5/1:0', $secondSn => 'GPON 0/5/1:2')));
        }
    }

    // Exercise current HAL, direct references from private templates and pre-HAL Huawei.
    $direct = $template;
    $direct['define']['DEVICE'] = 'Private GPON template';
    $direct['signal']['COLLECTORNAME'] = 'PonZte';
    $direct['signal']['COLLECTORMETHOD'] = $eltex ? 'pollGpon' : 'huaweiPollGpon';
    $direct['signal']['COLLECTORTYPE'] = 'GPON';
    foreach ($versions as $version) {
        checkPonHal($template, $version, $rows, $writes);
        checkPonHal($direct, $version, $rows, $writes);
        if (!$eltex) {
            $old = $template;
            $old['signal']['SIGNALMODE'] = 'HUAWEI_GPON';
            checkPonHal($old, $version, $rows, $writes);
        }
    }
    if ($fast) {
        // An empty ifName walk must not change the signal or distance results.
        $rows[$name] = '';
        array_pop($writes);
        $writes[] = array('writeInterfaces', array(array()));
        checkPonHal($template, '1', $rows, $writes);
    }
}
if (class_exists('PonZteLegacy', false) or class_exists('PonZte', false) or class_exists('PONZteHal', false)) {
    throw new Exception('A non-ZTE poll loaded a ZTE collector');
}

foreach (glob('config/snmptemplates/ZTE_*') as $file) {
    $template = rcms_parse_ini_file($file, true);
    $collector = ($template['onu_reg']['TYPE'] == 'GPON') ? 'PONZteGpon' : 'PONZteEpon';
    if ($template['signal']['SIGNALMODE'] != 'HAL' or $template['signal']['COLLECTORNAME'] != $collector) {
        throw new Exception('Unexpected collector in ' . $file);
    }
}

// Legacy must ignore all last event columns. Only the new collector requests IF-MIB.
foreach ($versions as $version) {
    foreach (array('ZTE_C620_GPON', 'ZTE_C620_EPON_ONURX') as $model) {
        $template = rcms_parse_ini_file('config/snmptemplates/' . $model, true);
        unset($template['misc']['CARDOFFSET'], $template['system'], $template['signal']['DISTANCE']);
        if ($version === '1') {
            unset($template['misc']);
        }
        $signal = $template['signal'];
        $gpon = ($template['onu_reg']['TYPE'] == 'GPON');
        $index = '285278465.1';
        $id = $gpon ? 'ZTEG00000001' : '02:00:00:00:00:01';
        $oid = $signal[$gpon ? 'SNINDEX' : 'MACINDEX'];
        $sig = $signal['SIGINDEX'];
        $rows = array($oid => $oid . '.' . $index . ' = Hex-STRING: ' . ($gpon ? '5A 54 45 47 00 00 00 01' : '02 00 00 00 00 01'),
            rtrim($sig, '.') => $sig . $index . ($gpon ? ' = INTEGER: -21111' : ' = STRING: "-21"'));
        $level = $gpon ? -21.111 : '-21';
        $writes = array(
            array('writeSignalHistory', array($id, $level)),
            array('writeSignals', array(array($id => $level)))
        );
        if ($version === '1') {
            $type = $gpon ? 'gpon' : 'epon';
            $name = '.1.3.6.1.2.1.31.1.1.1.1';
            $rows[$name] = $name . '.285278465 = STRING: ' . $type . '_olt-1/1/1';
            $writes[] = array('writeInterfaces', array(array($id => $type . '-onu_1/1/1:1')));
            $writes[] = array('writeOnuCache', array(array($index => $id)));
        }
        checkPonHal($template, $version, $rows, $writes);
        $template['signal']['COLLECTORMETHOD'] = $gpon ? 'pollGpon' : 'pollEpon';
        checkPonHal($template, $version, $rows, $writes);
        $template['signal']['COLLECTORNAME'] = 'PonZte';
        checkPonHal($template, $version, $rows, $writes);
        $template['signal']['SIGNALMODE'] = $gpon ? 'ZTE_GPON' : 'ZTE';
        checkPonHal($template, $version, $rows, $writes);
        if (!class_exists('PonZteLegacy', false) or class_exists('PonZte', false) !== ($version === '1')) {
            throw new Exception('Unexpected ZTE collector selection');
        }
    }
}

// Selecting a V2 template must preserve the original walks and writes in legacy mode.
foreach (array('ZTE_300' => '2434728192', 'ZTE_320' => '2416968192') as $model => $index) {
    $original = rcms_parse_ini_file('config/snmptemplates/' . $model, true);
    $v2 = rcms_parse_ini_file('config/snmptemplates/' . $model . '_v2', true);
    if ($v2['onu_reg'] !== $original['onu_reg'] or $v2['signal'] !== $original['signal']) {
        throw new Exception('Unexpected V2 EPON registration or signal change');
    }
    $macOid = $original['signal']['MACINDEX'];
    $sigOid = $original['signal']['SIGINDEX'] . $index;
    $rows = array($macOid => $macOid . '.' . $index . ' = Hex-STRING: 00 11 22 33 44 55',
        $sigOid => $sigOid . ' = STRING: "-21"', $original['misc']['ALLCARDS'] => '', $original['misc']['FDBINDEX'] => '');
    $ubillingConfig = new PonHalCheckConfig(null);
    SNMPHelper::$rows = $rows;
    OLTAttractor::$writes = array();
    $poller = new PonHalCheck($original);
    $poller->pollOltSignal(1, true);
    checkPonHal($v2, null, $rows, OLTAttractor::$writes);
}

// Minimal rendering and database helpers for the real ONU card and map lookup.
function __($label) {
    return ($label);
}

function wf_tag($tag, $close = false, $class = '', $options = '') {
    return ($close ? '</' . $tag . '>' : '<' . $tag . ($options ? ' ' . $options : '') . '>');
}

function wf_img_sized($icon, $title, $size) {
    return ($icon);
}

class NyanORM {

    public static $onus = array();

    public function whereRaw($query) {
    }

    public function getAll() {
        return (self::$onus);
    }
}

$onu = array('oltid' => 1, 'mac' => '02:00:00:00:AA:BB', 'serial' => 'zteg00000001', 'login' => 'test');
NyanORM::$onus = array($onu);
$event = 'Power off 2026-01-31 16:10:30';
foreach (glob('config/snmptemplates/ZTE_*') as $file) {
    $template = rcms_parse_ini_file($file, true);
    $key = ($template['onu_reg']['TYPE'] == 'GPON') ? strtoupper($onu['serial']) : strtolower($onu['mac']);
    $styled = '<font color="' . PONizer::COLOR_BAD . '">Power off</font> 2026-01-31 16:10:30';
    foreach (array(null, '1', '0') as $showOnline) {
        $ubillingConfig = new PonHalCheckConfig('1', $showOnline);
        $poller = new PonHalCheck($template);
        OLTAttractor::$events = array(1 => array($key => $event), 2 => array($key => 'LOS'));
        foreach (array(false, true) as $offline) {
            OLTAttractor::$signals[1] = array($key => $offline ? 'Offline' : -21);
            $card = $poller->card($onu, $offline);
            $visible = ($offline or $showOnline !== '0');
            if ((strpos($card, $offline ? $styled : $event) !== false) !== $visible
                or substr_count($card, 'skins/offline_icon.png') !== (int) $visible
                or (strpos($card, 'alt="Last dereg reason"') !== false) !== $visible
                or (strpos($card, 'title="Last dereg reason"') !== false) !== $visible
                or strpos(strip_tags($card), 'Last dereg reason') !== false
                or (strpos($card, '<font') !== false) !== $offline
                or (!$visible and preg_match('/Last dereg reason|Power off|2026-01-31/', $card))) {
                throw new Exception('Incorrect ONU card for ' . $file . ' ' . $card);
            }
            $expected = $offline ? array('test' => array('raw' => 'Power off', 'styled' => $styled)) : array();
            if ($poller->getAllONUDeregReasons() !== $expected) {
                throw new Exception('Incorrect power outage for ' . $file);
            }
        }
    }
    OLTAttractor::$events[1][$key] = '2026-01-31 16:10:30';
    $card = $poller->card($onu, true);
    if (strpos($card, '2026-01-31 16:10:30') === false or strpos($card, '<font') !== false) {
        throw new Exception('Unexpected timestamp color for ' . $file);
    }
    OLTAttractor::$events[1][$key] = 'LOS';
    if (strpos($poller->card($onu, true), '<font color="' . PONizer::COLOR_BAD . '">LOS</font>') === false) {
        throw new Exception('Missing reason without timestamp for ' . $file);
    }
    OLTAttractor::$events[1][$key] = $event;
    foreach (array(null, '0', 'invalid') as $version) {
        $ubillingConfig = new PonHalCheckConfig($version);
        $legacy = new PonHalCheck($template);
        if (strpos($legacy->card($onu, true), 'Power off') !== false or strpos($legacy->card($onu, false), $event) !== false
            or $legacy->getAllONUDeregReasons()) {
            throw new Exception('Stale deregistration after rollback for ' . $file);
        }
    }
    $ubillingConfig = new PonHalCheckConfig('1');
    OLTAttractor::$events[1] = array();
    $card = $poller->card($onu, true);
    if (strpos($card, 'LOS') !== false or strpos($card, 'offline_icon.png') !== false) {
        throw new Exception('Deregistration from another OLT for ' . $file);
    }
}
// Other vendors still display their own reasons only when offline.
OLTAttractor::$events[1] = array($onu['serial'] => 'LOS');
foreach (array('Huawei-MA-Gpon', 'Huawei-MA58xx-Gpon', 'Eltex-LTP') as $model) {
    $poller = new PonHalCheck(rcms_parse_ini_file('config/snmptemplates/' . $model, true));
    if (strpos($poller->card($onu, false), 'LOS') !== false or strpos($poller->card($onu, true), 'LOS') === false
        or strpos($poller->card($onu, true), '<font') !== false) {
        throw new Exception('Unexpected deregistration display for ' . $model);
    }
}
// Preserve the first measurement, missing samples and numeric offline markers.
$header = "Time,Signal\n";
$first = "2026-01-31 23:59:00,-19.62573\n";
$day = "2026-02-02 10:00:00,0\n2026-02-02 10:01:00,-9000\n";
$month = "2026-02-01 10:00:00,\n" . $day;
$history = $first . "2026-02-01 10:00:00,N/A\r\n" . $day . "2026-02-30 10:00:00,-1\ninvalid\n";
if (PonHalCheck::historyCsv($history, '') !== $header . $first . $month
    or PonHalCheck::historyCsv($history, '2026-02-') !== $header . $month
    or PonHalCheck::historyCsv($history, '2026-02-02 ') !== $header . $day
    or PonHalCheck::historyCsv($history, '2026-03-') !== $header
    or PonHalCheck::historyCsv('2026-02-02 10:00:00,Unavailable', '') !== $header . "2026-02-02 10:00:00,\n") {
    throw new Exception('Unexpected ONU history CSV');
}
echo "PON HAL checks passed\n";
