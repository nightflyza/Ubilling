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

    public function __construct($version) {
        $this->alterCfg = array();
        if ($version !== null) {
            $this->alterCfg['ZTEPON_ENABLE_NEW_CLASS_VERSION'] = $version;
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

    public function __construct($oltid) {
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
        $this->allOltDevices[1] = 'Test OLT';
        $this->allOltSnmp[1] = array('ip' => '192.0.2.1', 'community' => '', 'modelid' => 1, 'nofdbquery' => false);
        $this->snmpTemplates[1] = $template;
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

// Remove optional columns to isolate dispatch. Only the new collector requests IF-MIB.
foreach ($versions as $version) {
    foreach (array('ZTE_C620_GPON', 'ZTE_C620_EPON_ONURX') as $model) {
        $template = rcms_parse_ini_file('config/snmptemplates/' . $model, true);
        unset($template['misc'], $template['system'], $template['signal']['DISTANCE']);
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
echo "PON HAL checks passed\n";
