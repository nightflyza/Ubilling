<?php

/**
 * Offline ZTE PON collector checks. Run with php docs/clitools/ponztecheck.php
 */
if (PHP_SAPI != 'cli') {
    die();
}

require_once(__DIR__ . '/../../api/libs/api.compat.php');
require_once(__DIR__ . '/../../api/libs/api.networking.php');
require_once(__DIR__ . '/../../api/libs/api.oltattractor.php');
require_once(__DIR__ . '/../../api/libs/api.ponizer.php');
require_once(__DIR__ . '/../../api/libs/api.ponbase.php');
require_once(__DIR__ . '/../../api/libs/api.ponzte.php');

date_default_timezone_set('UTC');
error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) {
    throw new ErrorException($message, 0, $level, $file, $line);
});

/**
 * Collects OLT cache writes without touching a running installation.
 */
class PonZteCheckCache {

    public $data = array();

    /**
     * Records a write by method name.
     *
     * @param string $method
     * @param array $args
     *
     * @return void
     */
    public function __call($method, $args) {
        $this->data[$method] = $args[0];
    }
}

/**
 * Supplies numeric SNMP rows to the regular GPON and EPON pollers.
 */
class PonZteCheck extends PonZte {

    public $rows = array();
    public $walks = array();

    /**
     * Loads a shipped or custom template without opening database or SNMP connections.
     *
     * @param string|array $template
     */
    public function __construct($template) {
        if (!is_array($template)) {
            $template = parse_ini_file(__DIR__ . '/../../config/snmptemplates/' . $template, true);
        }
        $this->currentSnmpTemplate = $template;
        $this->ponType = $this->currentSnmpTemplate['onu_reg']['TYPE'];
        $this->currentSnmpTemplate['signal'] += array('POLLTYPE' => 'default', 'SIGNALTYPE' => 'OLTRX');
        $this->olt = new PonZteCheckCache();
        $this->snmp = $this;
    }

    /**
     * Sets up the SNMP reply for one template column.
     *
     * @param string $section
     * @param string $option
     * @param array $values
     *
     * @return void
     */
    public function addRows($section, $option, $values) {
        $oid = rtrim($this->currentSnmpTemplate[$section][$option], '.');
        foreach ($values as $index => $value) {
            $key = $oid;
            if ($option == 'SIGINDEX' and $this->currentSnmpTemplate['signal']['POLLTYPE'] == 'default') {
                $key .= '.' . $index;
            }
            $this->rows[$key][] = $oid . '.' . $index . ' = ' . $value;
        }
    }

    /**
     * Returns the simulated response for an OID.
     *
     * @param string $address
     * @param string $community
     * @param string $oid
     * @param bool $cache
     *
     * @return string
     */
    public function walk($address, $community, $oid, $cache) {
        $this->walks[] = $oid;
        return (isset($this->rows[$oid]) ? implode("\n", $this->rows[$oid]) : '');
    }

    /**
     * Checks the interface resolver without FDB or card settings.
     *
     * @param array $onus
     *
     * @return void
     */
    public function interfacesOnly($onus) {
        unset($this->currentSnmpTemplate['misc']);
        $this->pollInterfaces($onus);
    }

    /**
     * Reads a simulated cache.
     *
     * @param string $method
     *
     * @return array
     */
    public function cache($method) {
        return ($this->olt->data[$method]);
    }
}

/**
 * Fails the command on the first unexpected cache entry or SNMP request.
 *
 * @param mixed $expected
 * @param mixed $actual
 *
 * @return void
 */
function checkPonZte($expected, $actual) {
    if ($expected !== $actual) {
        throw new Exception('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

$serial = 'Hex-STRING: 5A 54 45 47 00 00 00 01';
$mac = 'Hex-STRING: 00 11 22 33 44 55';
$ifName = PonZte::OID_IFNAME;
$ifDescr = PonZte::OID_IFDESCR;

// IF-MIB is authoritative. Use ifDescr for missing rows only.
$check = new PonZteCheck('ZTE_C600_GPON');
$check->rows[$ifName] = array(
    $ifName . '.285278465 = STRING: "gpon_olt-1/17/16"',
    $ifName . '.42 = STRING: "xgei_1/3/1"',
    $ifName . '.43 = STRING: "epon-olt_1/3/1"',
    $ifName . '.44 = STRING: "gpon-onu_1/3/1:1"',
    $ifName . '.45 = STRING: "vport-1/1/1.1:1"',
    $ifName . '.46.7 = STRING: "gpon_1/1/1"',
    'Timeout'
);
$check->rows[$ifDescr] = array(
    $ifDescr . '.285278465 = STRING: gpon-olt_1/1/1',
    $ifDescr . '.41 = STRING: "GPON-OLT_2/3/4"'
);
$check->interfacesOnly(array('285278465.1' => 'A', '285278465.2' => 'B', '41.5' => 'C',
    '42.1' => 'D', '43.1' => 'E', '44.1' => 'F', '45.2' => 'G', '46.7' => 'H'));
checkPonZte(array('A' => 'gpon-onu_1/17/16:1', 'B' => 'gpon-onu_1/17/16:2', 'C' => 'gpon-onu_2/3/4:5'), $check->cache('writeInterfaces'));
checkPonZte(array($ifName, $ifDescr), $check->walks);

// C610 reports all sixteen GPON ports in slot 3 through ifName only.
$check = new PonZteCheck('ZTE_C610_GPON');
$onus = array();
$expected = array();
for ($port = 1; $port <= 16; $port++) {
    $index = 285278976 + $port;
    $check->rows[$ifName][] = $ifName . '.' . $index . ' = STRING: "gpon_olt-1/3/' . $port . '"';
    $onus[$index . '.5'] = 'ONU' . $port;
    $expected['ONU' . $port] = 'gpon-onu_1/3/' . $port . ':5';
}
$check->interfacesOnly($onus);
checkPonZte($expected, $check->cache('writeInterfaces'));
checkPonZte(array($ifName), $check->walks);

// Synthetic Combo PON channels. Resolve physical paths and retain the raw ONU keys.
$check = new PonZteCheck('ZTE_C600_GPON');
$check->rows[$ifName] = array(
    $ifName . '.285278992 = STRING: "gpon_olt-1/3/16"',
    $ifName . '.1360087041 = STRING: "xgpon_olt-1/5/8"',
    $ifName . '.285280001 = STRING: "xgs-pon_olt-1/7/1"'
);
$check->addRows('signal', 'SNINDEX', array(
    '1360056321.255' => $serial,
    '1360087041.1' => 'Hex-STRING: 5A 54 45 47 00 00 00 02',
    '1360118017.2' => 'Hex-STRING: 5A 54 45 47 00 00 00 03'
));
$check->addRows('misc', 'FDBINDEX', array('200.1360056321.285147136.1.0.1.2.3.4.5' => 'Hex-STRING: 00 01 02 03 04 05'));
$check->pollGpon();
checkPonZte(array('ZTEG00000001' => 'gpon-onu_1/3/16:255', 'ZTEG00000002' => 'gpon-onu_1/5/8:1',
    'ZTEG00000003' => 'gpon-onu_1/7/1:2'), $check->cache('writeInterfaces'));
checkPonZte(array('1360056321.255' => 'ZTEG00000001', '1360087041.1' => 'ZTEG00000002',
    '1360118017.2' => 'ZTEG00000003'), $check->cache('writeOnuCache'));
checkPonZte(array('ZTEG00000001' => array(1 => array('mac' => '00:01:02:03:04:05', 'vlan' => '200'))), $check->cache('writeFdb'));
checkPonZte(false, in_array($ifDescr, $check->walks));

// ZTE-AN-TC-MIB physical and PON channel indexes. No IF-MIB available.
$check = new PonZteCheck('ZTE_C610_GPON');
$check->interfacesOnly(array('285278465.2' => 'A', '302190864.128' => 'B', '1362382849.7' => 'C',
    '285278465.' => 'D', '285278465.0' => 'E', '285278465.1.2' => 'F', 'bad' => 'G',
    '285278464.1' => 'H', '4294967296.1' => 'I', '285278465.805306369' => 'J',
    '536870912' => 'K', '805830912' => 'L'));
checkPonZte(array('A' => 'gpon-onu_1/1/1:2', 'B' => 'gpon-onu_3/17/16:128', 'C' => 'gpon-onu_3/17/16:7'), $check->cache('writeInterfaces'));

// Legacy zxGponMgmtPonOltId keeps all eight slot bits.
$check = new PonZteCheck('ZTE_C320_GPON');
$check->addRows('signal', 'SNINDEX', array('269553664.65' => $serial));
$check->addRows('misc', 'FDBINDEX', array('2434744576.200.0.1.2.3.4.5' => 'INTEGER: 1'));
$check->pollGpon();
checkPonZte(array('ZTEG00000001' => 'gpon-onu_0/17/16:65'), $check->cache('writeInterfaces'));
checkPonZte(array('gpon-onu_0/17/16:65' => 'ZTEG00000001'), $check->cache('writeOnuCache'));
checkPonZte(array('ZTEG00000001' => array(1 => array('mac' => '00:01:02:03:04:05', 'vlan' => '200'))), $check->cache('writeFdb'));

// C320: 268501248 means 1/2/2 in IF-MIB and 1/1/1 in the serial table.
// Both ports have ONU 1. Keep both serials and their forwarding entries.
$check = new PonZteCheck('ZTE_C320_GPON');
$check->rows[$ifName] = array($ifName . '.268435456 = STRING: "gpon_1/1/1"', $ifName . '.268501248 = STRING: "gpon_1/2/2"');
$check->addRows('signal', 'SNINDEX', array('268501248.1' => $serial, '268567040.1' => 'Hex-STRING: 5A 54 45 47 00 00 00 02'));
$check->addRows('misc', 'FDBINDEX', array('1073741824.200.0.1.2.3.4.5' => 'INTEGER: 1', '2685468672.201.0.1.2.3.4.6' => 'INTEGER: 1'));
$check->pollGpon();
checkPonZte(array('ZTEG00000001' => 'gpon-onu_1/1/1:1', 'ZTEG00000002' => 'gpon-onu_1/2/2:1'), $check->cache('writeInterfaces'));
checkPonZte(array('gpon-onu_1/1/1:1' => 'ZTEG00000001', 'gpon-onu_1/2/2:1' => 'ZTEG00000002'), $check->cache('writeOnuCache'));
checkPonZte(array(
    'ZTEG00000001' => array(1 => array('mac' => '00:01:02:03:04:05', 'vlan' => '200')),
    'ZTEG00000002' => array(2 => array('mac' => '00:01:02:03:04:06', 'vlan' => '201'))
), $check->cache('writeFdb'));
checkPonZte(false, in_array($ifDescr, $check->walks));

// A private template can use different OIDs for the same two index layouts.
$template = parse_ini_file(__DIR__ . '/../../config/snmptemplates/ZTE_C320_GPON_v2_ONURX', true);
$template['signal']['SNINDEX'] = '.1.3.6.1.4.1.99999.1';
$template['misc']['FDBINDEX'] = '.1.3.6.1.4.1.99999.2';
$check = new PonZteCheck($template);
$check->rows[$ifName] = array($ifName . '.285278977 = STRING: "gpon_1/3/1"');
$check->addRows('signal', 'SNINDEX', array('268632320.5' => $serial));
$check->addRows('misc', 'FDBINDEX', array('285278977.268763392.201.0.1.2.3.4.6' => 'INTEGER: active(1)'));
$check->pollGpon();
checkPonZte(array('ZTEG00000001' => 'gpon-onu_1/3/1:5'), $check->cache('writeInterfaces'));
checkPonZte(array('ZTEG00000001' => array(1 => array('mac' => '00:01:02:03:04:06', 'vlan' => '201'))), $check->cache('writeFdb'));

// An AN forwarding entry uses the IF-MIB side of the same numeric collision.
$check = new PonZteCheck('ZTE_C320_GPON_v2_ONURX');
$check->rows[$ifDescr] = array($ifDescr . '.268435456 = STRING: "gpon_1/1/1"', $ifDescr . '.268501248 = STRING: "gpon_1/2/2"');
$check->addRows('signal', 'SNINDEX', array('268501248.5' => $serial, '268567040.5' => 'Hex-STRING: 5A 54 45 47 00 00 00 02'));
$check->addRows('misc', 'FDBINDEX', array('268501248.268763392.201.0.1.2.3.4.6' => 'INTEGER: active(1)'));
$check->pollGpon();
checkPonZte(array('ZTEG00000002' => array(1 => array('mac' => '00:01:02:03:04:06', 'vlan' => '201'))), $check->cache('writeFdb'));

// Older templates omit both mode keys. Ignore an unidentified ifIndex.
$template = parse_ini_file(__DIR__ . '/../../config/snmptemplates/ZTE_C320_GPON_v2_ONURX', true);
unset($template['signal']['ONUINDEXMODE'], $template['misc']['FDBMODE']);
$check = new PonZteCheck($template);
$check->addRows('signal', 'SNINDEX', array('268501248.5' => $serial));
$check->addRows('misc', 'FDBINDEX', array(
    '268501248.268763392.200.0.1.2.3.4.5' => 'INTEGER: active(1)',
    '285278465.268763392.201.0.1.2.3.4.6' => 'INTEGER: active(1)'
));
$check->pollGpon();
checkPonZte(array('ZTEG00000001' => array(1 => array('mac' => '00:01:02:03:04:06', 'vlan' => '201'))), $check->cache('writeFdb'));

// A shelf-zero identifier cannot choose between two equally valid physical paths.
$check = new PonZteCheck('ZTE_C320_GPON');
$check->rows[$ifName] = array($ifName . '.268435456 = STRING: "gpon_1/1/1"', $ifName . '.268501248 = STRING: "gpon_2/1/1"');
$check->interfacesOnly(array('268501248.1' => 'A'));
checkPonZte(array('A' => 'gpon-onu_0/1/1:1'), $check->cache('writeInterfaces'));

// The full eleven-bit ONU field must not alias ONU 513 to ONU 1.
$check = new PonZteCheck('ZTE_C620_GPON');
$check->addRows('signal', 'SNINDEX', array('285278465.1' => $serial, '285278465.513' => 'Hex-STRING: 5A 54 45 47 00 00 00 02'));
$check->addRows('misc', 'FDBINDEX', array('200.285278465.302055680.1.0.1.2.3.4.5' => 'Hex-STRING: 00 01 02 03 04 05'));
$check->pollGpon();
checkPonZte(array('ZTEG00000002' => array(1 => array('mac' => '00:01:02:03:04:05', 'vlan' => '200'))), $check->cache('writeFdb'));

// Packed EPON ONU keys must use the slot and port in the name on both C320 and C300.
$check = new PonZteCheck('ZTE_320');
$check->rows[$ifName] = array($ifName . '.268435456 = STRING: "epon_1/1/1"', $ifName . '.268501248 = STRING: "epon_1/2/2"');
$check->interfacesOnly(array('2416967936' => 'A', '2418082048' => 'B'));
checkPonZte(array('A' => 'epon-onu_1/1/1:1', 'B' => 'epon-onu_1/2/2:1'), $check->cache('writeInterfaces'));
checkPonZte(array($ifName), $check->walks);

$check = new PonZteCheck('ZTE_300');
$check->rows[$ifName] = array(
    $ifName . '.269025280 = STRING: "epon_1/13/1"',
    $ifName . '.269091328 = STRING: "epon_1/14/3"',
    $ifName . '.269287680 = STRING: "epon_1/17/2"',
    $ifName . '.268828672 = STRING: "gpon_1/8/1"'
);
$check->interfacesOnly(array('2429550848' => 'A', '812777728' => 'B', '2433810688' => 'C'));
checkPonZte(array('A' => 'epon-onu_1/13/1:1', 'B' => 'epon-onu_1/14/3:1', 'C' => 'epon-onu_1/17/2:1'), $check->cache('writeInterfaces'));
checkPonZte(array($ifName), $check->walks);

// Legacy EPON ports 1..8 must not spill into the next slot.
$check = new PonZteCheck('ZTE_300');
$check->addRows('signal', 'MACINDEX', array('814694400' => $mac, '2434744576' => 'Hex-STRING: AA BB CC DD EE FF'));
$check->addRows('misc', 'FDBINDEX', array('2434744576.200.0.1.2.3.4.5' => 'INTEGER: 1'));
$check->pollEpon();
checkPonZte(array('00:11:22:33:44:55' => 'epon-onu_17/8:64', 'aa:bb:cc:dd:ee:ff' => 'epon-onu_0/17/16:65'), $check->cache('writeInterfaces'));
checkPonZte(array('aa:bb:cc:dd:ee:ff' => array(1 => array('mac' => '00:01:02:03:04:05', 'vlan' => '200'))), $check->cache('writeFdb'));

$anFdb = '.1.3.6.1.4.1.3902.1082.40.10.2.1.2.1.50.1';
checkPonZte(false, in_array($anFdb, $check->walks));

$oldFdb = '.1.3.6.1.4.1.3902.1015.6.1.3.1.5.1';
// C300/C320 V2.1.0 use different port numbers in IF-MIB and ZTE-AN-MAC-MIB.
foreach (array('ZTE_300' => array('2428502272', '268959744', '285281281', '1/12/1'),
    'ZTE_320' => array('2416967936', '268435456', '285278465', '1/1/1')) as $model => $port) {
    list($packed, $ifIndex, $anIndex, $path) = $port;
    $check = new PonZteCheck($model . '_v2');
    $check->rows[$ifName] = array($ifName . '.' . $ifIndex . ' = STRING: "epon_' . $path . '"',
        $ifName . '.268828672 = STRING: "gpon_1/8/1"');
    $check->addRows('signal', 'MACINDEX', array($packed => $mac));
    $check->addRows('misc', 'FDBINDEX', array(
        $anIndex . '.268501248.101.0.1.2.3.4.5' => 'INTEGER: 1',
        $anIndex . '.134283264.102.0.1.2.3.4.6' => 'INTEGER: active(1)',
        $anIndex . '.268566784.103.0.1.2.3.4.7' => 'INTEGER: 1',
        $anIndex . '.0.104.0.1.2.3.4.8' => 'INTEGER: 1',
        '285279234.0.105.0.1.2.3.4.9' => 'INTEGER: 1',
        '285280257.268501248.106.0.1.2.3.4.10' => 'INTEGER: 1',
        ($anIndex + 16777216) . '.268501248.107.0.1.2.3.4.11' => 'INTEGER: 1',
        $ifIndex . '.268501248.108.0.1.2.3.4.12' => 'INTEGER: 1'
    ));
    $check->pollEpon();
    $walks = array_count_values($check->walks);
    checkPonZte(1, $walks[$anFdb]);
    checkPonZte(false, isset($walks[$oldFdb]));
    checkPonZte(array('00:11:22:33:44:55' => array(
        1 => array('mac' => '00:01:02:03:04:05', 'vlan' => '101'),
        2 => array('mac' => '00:01:02:03:04:06', 'vlan' => '102'),
        3 => array('mac' => '00:01:02:03:04:0c', 'vlan' => '108')
    )), $check->cache('writeFdb'));

    // No second walk even when the selected table is empty.
    foreach (array($model => $oldFdb, $model . '_v2' => $anFdb) as $template => $expectedOid) {
        $check = new PonZteCheck($template);
        $check->addRows('signal', 'MACINDEX', array($packed => $mac));
        $check->pollEpon();
        checkPonZte(array($expectedOid), array_values(array_intersect($check->walks, array($oldFdb, $anFdb))));
        checkPonZte(array(), $check->cache('writeFdb'));
    }
}

// On a C320 an empty registration at 1/1/1:1 must not shift traffic onto ONU 2.
$check = new PonZteCheck('ZTE_320_v2');
$check->rows[$ifName] = array($ifName . '.268435456 = STRING: "epon_1/1/1"');
$check->addRows('signal', 'MACINDEX', array('2416967936' => 'Hex-STRING: 00 00 00 00 00 00', '2416968192' => $mac));
$check->addRows('misc', 'FDBINDEX', array(
    '285278465.268501248.200.0.1.2.3.4.5' => 'INTEGER: 1',
    '285278465.268566784.201.0.1.2.3.4.6' => 'INTEGER: 1'
));
$check->pollEpon();
checkPonZte(array('00:11:22:33:44:55' => array(1 => array('mac' => '00:01:02:03:04:06', 'vlan' => '201'))), $check->cache('writeFdb'));

// The packed index cannot choose between two shelves advertising the same slot/port.
$check->rows[$ifName][] = $ifName . '.268435712 = STRING: "epon_2/1/1"';
$check->pollEpon();
checkPonZte(array(), $check->cache('writeFdb'));

// ETGH and ETTO in the same chassis use different packed indexes.
// The active registration must win even when the stale one is polled last.
$check = new PonZteCheck('ZTE_300');
$check->addRows('misc', 'ALLCARDS', array('1.1.12' => 'STRING: "ETGH"', '1.1.14' => 'STRING: "ETTO"',
    '1.1.16' => 'STRING: "ETGH"', '1.1.17' => 'STRING: "ETGH"'));
$check->addRows('signal', 'MACINDEX', array(
    '2428698880' => $mac, '2433417728' => $mac, '812777728' => 'Hex-STRING: 02 00 00 00 00 01',
    '2434728192' => 'Hex-STRING: 02 00 00 00 00 02', '2434728448' => 'Hex-STRING: 00 00 00 00 00 00'
));
$check->addRows('signal', 'SIGINDEX', array('2428698880' => 'STRING: "-18.5"', '2433417728' => 'STRING: "N/A"'));
$signalOid = '.1.3.6.1.4.1.3902.1015.1010.1.1.1.29.1.5.';
$check->rows[$signalOid . '2434728192'] = array($signalOid . '2428698880 = STRING: "N/A"');
$check->pollEpon();
checkPonZte(array(
    '02:00:00:00:00:01' => 'epon-onu_1/14/3:1',
    '02:00:00:00:00:02' => 'epon-onu_1/17/16:1',
    '00:11:22:33:44:55' => 'epon-onu_1/12/4:1'
), $check->cache('writeInterfaces'));
checkPonZte(array('00:11:22:33:44:55' => '-18.5'), $check->cache('writeSignals'));
checkPonZte(4, count($check->cache('writeOnuCache')));

// IF-MIB overrides the card table. Do not pick a shelf when two racks share a slot.
$check = new PonZteCheck('ZTE_C320_GPON');
$check->rows[$ifName] = array($ifName . '.268501248 = STRING: "gpon-olt_2/1/1"');
$check->addRows('misc', 'ALLCARDS', array('1.1.1' => 'STRING: "GTGH"', '1.1.2' => 'STRING: "GTGH"', '2.2.2' => 'STRING: "GTGH"'));
$check->addRows('signal', 'SNINDEX', array('268501248.1' => $serial, '268566784.1' => 'Hex-STRING: 5A 54 45 47 00 00 00 02'));
$check->pollGpon();
checkPonZte(array('ZTEG00000001' => 'gpon-onu_2/1/1:1', 'ZTEG00000002' => 'gpon-onu_0/2/1:1'), $check->cache('writeInterfaces'));

// Do not guess the port for duplicate registrations with no unique signal.
$check = new PonZteCheck('ZTE_C620_EPON_ONURX');
$check->addRows('signal', 'MACINDEX', array(
    '285278465.1' => $mac, '285278466.2' => $mac, '285278465.3' => 'Hex-STRING: 02 00 00 00 00 02',
    '285278466.4' => 'Hex-STRING: 02 00 00 00 00 02'
));
$check->addRows('signal', 'SIGINDEX', array('285278465.1' => 'STRING: "N/A"', '285278466.2' => 'STRING: "N/A"',
    '285278465.3' => 'STRING: "-20"', '285278466.4' => 'STRING: "-21"'));
$check->pollEpon();
checkPonZte(array(), $check->cache('writeInterfaces'));
checkPonZte(4, count($check->cache('writeOnuCache')));

// A named ONU is already complete. A named OLT requires the packed ONU ID.
$check = new PonZteCheck('ZTE_320');
$check->rows[$ifName] = array($ifName . '.50 = STRING: "epon_onu-1/2/4:67"', $ifName . '.285278465 = STRING: "epon_1/1/1"');
$check->interfacesOnly(array('50' => 'A', '805830912' => 'B'));
checkPonZte(array('A' => 'epon-onu_1/2/4:67', 'B' => 'epon-onu_1/1/1:1'), $check->cache('writeInterfaces'));
checkPonZte(array($ifName), $check->walks);

// Earlier MAC indexes have different slot and ONU offsets.
$check = new PonZteCheck('ZTE_220');
$check->interfacesOnly(array('545783808' => 'A', '1216872704' => 'B', '2147483648' => 'C',
    '2416967936' => 'D', '2685337600' => 'E', '3221750016' => 'F', '805830913' => 'G'));
checkPonZte(array('A' => 'epon-onu_1/2/1:1', 'B' => 'epon-onu_1/1/1:1', 'C' => 'epon-onu_0/1/1:1',
    'D' => 'epon-onu_0/1/1:1', 'E' => 'epon-onu_0/1/16:1', 'F' => 'epon-onu_0/1/1:1'), $check->cache('writeInterfaces'));

// Check the shipped EPON templates against the two observed MPCP and ONU tables.
foreach (array('ZTE_300' => '2428502272', 'ZTE_C620_EPON_ONURX' => '285278466.1') as $model => $first) {
    $template = parse_ini_file(__DIR__ . '/../../config/snmptemplates/' . $model, true);
    $c300 = ($model == 'ZTE_300');
    $base = '.1.3.6.1.4.1.3902.';
    $rttOid = $base . ($c300 ? '1015.1010.1.2.1.1.10' : '1082.500.31.2.1.1.10');
    $admin = $base . ($c300 ? '1015.1010.1.7.4.1.' : '1082.500.30.4.1.');
    checkPonZte($rttOid, $template['signal']['DISTANCE']);
    checkPonZte('tq16', $template['signal']['DISTUNIT']);
    checkPonZte($admin . '17', $template['misc']['EPONSTATUS']);
    checkPonZte($admin . '27', $template['misc']['DEREGREASON']);
    checkPonZte($admin . '26', $template['misc']['LASTDEREGTIME']);
    $second = $c300 ? '812777728' : '285278466.11';
    $third = $c300 ? '2434728192' : '285278465.1';
    $fourth = $c300 ? '2428503040' : '285278467.5';
    $check = new PonZteCheck($template);
    $check->addRows('signal', 'MACINDEX', array(
        $first => $mac, $second => 'Hex-STRING: 02 00 00 00 00 02', $third => 'Hex-STRING: 02 00 00 00 00 03',
        $fourth => 'Hex-STRING: 02 00 00 00 00 04', '99999' => 'Hex-STRING: 00 00 00 00 00 00'
    ));
    $check->addRows('signal', 'SIGINDEX', array($first => 'STRING: "-21"', $second => 'STRING: "N/A"',
        $third => 'STRING: "N/A"', $fourth => 'STRING: "N/A"'));
    $check->addRows('signal', 'DISTANCE', array(
        $first => $c300 ? 'Gauge32: 3342' : 'Gauge32: 6203', $second => 'Unsigned32: 65535', $third => 'INTEGER: 0',
        $first . '.1' => 'INTEGER: 99', '99999' => 'INTEGER: 1111'
    ));
    $check->addRows('misc', 'EPONSTATUS', array($first => 'INTEGER: 3', $second => 'INTEGER: poweroff(1)', $third => 'INTEGER: 2'));
    $check->addRows('misc', 'DEREGREASON', array(
        $first => 'INTEGER: 0', $second => 'INTEGER: 22', $third => 'INTEGER: 21', $fourth => 'INTEGER: 0', '99999' => 'INTEGER: 23'
    ));
    $check->addRows('misc', 'LASTDEREGTIME', array(
        $first => 'STRING: "0000-00-00 00:00:00"', $second => 'STRING: "2025/02/28 12:34:56"',
        $third => 'STRING: "<invalid>"', $fourth => 'STRING: "2025-02-27 11:22:33"'
    ));
    $check->pollEpon();
    checkPonZte(array('00:11:22:33:44:55' => $c300 ? 5347 : 9925), $check->cache('writeDistances'));
    // A valid time and a known reason can occur independently. Code zero supplies no reason.
    checkPonZte(array('02:00:00:00:00:02' => 'Power off 2025-02-28 12:34:56', '02:00:00:00:00:03' => 'Wire down',
        '02:00:00:00:00:04' => '2025-02-27 11:22:33'), $check->cache('writeDeregs'));
    checkPonZte(array('00:11:22:33:44:55' => '-21', '02:00:00:00:00:02' => 'Offline',
        '02:00:00:00:00:03' => 'Offline', '02:00:00:00:00:04' => 'N/A'), $check->cache('writeSignals'));
    $walks = array_count_values($check->walks);
    checkPonZte(1, $walks[$template['signal']['DISTANCE']]);
    foreach (array('EPONSTATUS', 'DEREGREASON', 'LASTDEREGTIME') as $column) {
        checkPonZte(1, $walks[$template['misc'][$column]]);
    }

    // Some private templates supply actual metres. Never convert those as RTT.
    $template['signal']['DISTUNIT'] = 'm';
    $check = new PonZteCheck($template);
    $check->addRows('signal', 'MACINDEX', array($first => $mac, $second => $mac, $third => 'Hex-STRING: 02 00 00 00 00 03'));
    $check->addRows('signal', 'DISTANCE', array($first => 'INTEGER: 500', $second => 'INTEGER: 600', $third => 'INTEGER: 750'));
    $check->addRows('misc', 'DEREGREASON', array($first => 'INTEGER: 22', $third => 'No Such Instance currently exists at this OID'));
    $check->pollEpon();
    checkPonZte(array('02:00:00:00:00:03' => 750), $check->cache('writeDistances'));
    checkPonZte(array(), $check->cache('writeDeregs'));
}

// Use each shipped template, including the legacy OLT ID and both EPON index formats.
foreach (glob(__DIR__ . '/../../config/snmptemplates/ZTE_*') as $file) {
    $template = parse_ini_file($file, true);
    $gpon = ($template['onu_reg']['TYPE'] == 'GPON');
    $c6 = ($template['onu_reg']['VERSION'] == 'C6XX');
    $base = '.1.3.6.1.4.1.3902.';
    if ($gpon) {
        $base .= $c6 ? '1082.500.10.2.3.8.1.' : '1012.3.28.2.1.';
    } else {
        $base .= $c6 ? '1082.500.30.4.1.' : '1015.1010.1.7.4.1.';
    }
    $reason = $base . ($gpon ? '7' : '27');
    $time = $base . ($gpon ? '6' : '26');
    checkPonZte($reason, $template['misc']['DEREGREASON']);
    checkPonZte($time, $template['misc']['LASTDEREGTIME']);
    checkPonZte(($gpon and $c6) ? 'Hex-STRING:' : 'STRING:', $template['misc']['LASTDEREGTIMEVAL']);
    checkPonZte('1', $template['misc']['DEREGSHOWONLINE']);
    $check = new PonZteCheck($template);
    $index = $c6 ? '285278465.1' : ($gpon ? '268501248.1' : '2428502272');
    $check->addRows('signal', $gpon ? 'SNINDEX' : 'MACINDEX', array($index => $gpon ? $serial : $mac));
    $check->rows[$reason] = array(
        $reason . '.' . $index . ' = INTEGER: ' . ($gpon ? 'onuPowerOff(9)' : 'powerOff(22)'),
        $reason . '.' . $index . '.5 = INTEGER: 1',
        $reason . '.12345.1 = INTEGER: 2'
    );
    $timeValue = ($gpon and $c6) ? 'Hex-STRING: 07 EA 01 1F 10 0A 1E 00' : 'STRING: "2026/01/31 16:10:30"';
    $check->rows[$time] = array($time . '.' . $index . ' = ' . $timeValue);
    if ($gpon) {
        $check->pollGpon();
    } else {
        $check->pollEpon();
    }
    $id = $gpon ? 'ZTEG00000001' : '00:11:22:33:44:55';
    checkPonZte(array($id => 'Power off 2026-01-31 16:10:30'), $check->cache('writeDeregs'));
    $walks = array_count_values($check->walks);
    checkPonZte(1, $walks[$reason]);
    checkPonZte(1, $walks[$time]);
    if ($gpon and !$c6) {
        checkPonZte('Hex-STRING:', $template['misc']['LASTDEREGTIMEIFINDEXVAL']);
        checkPonZte(false, isset($walks[$template['misc']['DEREGREASONIFINDEX']]));
    }
}

// C320: 268501248 is OLT ID 1/1 but ifIndex 2/2. Never match by the number alone.
foreach (array('ZTE_C320_GPON', 'ZTE_C320_GPON_v2', 'ZTE_C320_GPON_v2_ONURX') as $model) {
    $check = new PonZteCheck($model);
    $check->addRows('signal', 'SNINDEX', array('268501248.1' => $serial,
        '268567040.1' => 'Hex-STRING: 5A 54 45 47 00 00 00 02'));
    $check->rows[$ifName] = array($ifName . '.268435456 = STRING: gpon_1/1/1',
        $ifName . '.268501248 = STRING: gpon_1/2/2');
    $check->addRows('misc', 'DEREGREASON', array('268501248.1' => 'No Such Instance currently exists at this OID'));
    $check->addRows('misc', 'LASTDEREGTIME', array('268501248.1' => 'STRING: "2024-12-30 23:59:59"'));
    $anState = '.1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.';
    $check->rows[$anState . '7'] = array($anState . '7.268501248.1 = INTEGER: 16', $anState . '7.268435456.1 = INTEGER: 12');
    $check->rows[$anState . '6'] = array($anState . '6.268501248.1 = Hex-STRING: 07 E9 02 1C 0C 22 38 00 2B 02 00');
    $check->pollGpon();
    checkPonZte(array('ZTEG00000001' => 'Reboot', 'ZTEG00000002' => 'Rogue Dying Gasp 2025-02-28 12:34:56'), $check->cache('writeDeregs'));

    // A partial native table wins for its own rows, even when AN has another cause.
    $check->addRows('misc', 'DEREGREASON', array('268501248.1' => 'INTEGER: 9', '268567040.1' => 'INTEGER: 65535'));
    $check->pollGpon();
    checkPonZte(array('ZTEG00000001' => 'Power off 2024-12-30 23:59:59',
        'ZTEG00000002' => 'Rogue Dying Gasp 2025-02-28 12:34:56'), $check->cache('writeDeregs'));
}

// C320 EPON and C6xx EPON use different indexes. Ignore empty MAC slots.
foreach (array('ZTE_320', 'ZTE_C620_EPON', 'ZTE_C620_EPON_ONURX') as $model) {
    $check = new PonZteCheck($model);
    $an = ($model != 'ZTE_320');
    $labels = array(0 => '', 1 => 'Unknown', 14 => 'ONU bugsell', 21 => 'Wire down', 22 => 'Power off',
        23 => 'Timestamp drift', 24 => 'Abnormal ONU RX power', 25 => 'Rogue Dying Gasp',
        26 => 'Excessive MPCP packets', 27 => 'Excessive OAM packets');
    $expected = array();
    foreach ($labels as $code => $label) {
        $index = $an ? '285278465.' . ($code + 1) : sprintf('%.0f', 2416967936 + $code * 256);
        $check->addRows('signal', 'MACINDEX', array($index => sprintf('Hex-STRING: 02 00 00 00 00 %02X', $code)));
        $check->addRows('misc', 'DEREGREASON', array($index => 'INTEGER: ' . $code));
        if ($code) {
            $expected[sprintf('02:00:00:00:00:%02x', $code)] = (!$an and $code > 23) ? 'Unknown (' . $code . ')' : $label;
        }
    }
    $empty = $an ? '285278465.40' : '2416977920';
    $check->addRows('signal', 'MACINDEX', array($empty => 'Hex-STRING: 00 00 00 00 00 00'));
    $check->addRows('misc', 'DEREGREASON', array($empty => 'INTEGER: 22'));
    $check->pollEpon();
    checkPonZte($expected, $check->cache('writeDeregs'));
}

// GPON reasons observed on C320, C600 and C610 and the C6xx V1.2.2 enumeration.
foreach (array('ZTE_C320_GPON', 'ZTE_C600_GPON', 'ZTE_C610_GPON') as $model) {
    $check = new PonZteCheck($model);
    $an = ($model != 'ZTE_C320_GPON');
    $port = $an ? '285278977.' : '268501248.';
    $labels = array(1 => 'Unknown', 2 => 'LOS', 3 => 'LOSi', 4 => 'LOFi', 5 => 'SFi', 6 => 'LOAi', 7 => 'LOAMi',
        8 => 'Authentication failed', 9 => 'Power off', 10 => 'Deactivated', 11 => 'Deactivation failed',
        12 => 'Reboot', 13 => 'Shutdown', 14 => 'Unauthorized', 15 => 'SN disabled', 16 => 'Rogue Dying Gasp',
        17 => 'Excessive PLOAM packets', 18 => 'Excessive OMCI packets', 19 => 'OLT troubleshooting',
        20 => 'ONU troubleshooting', 21 => 'Abnormal ONU RX power', 22 => 'Administratively disabled', 29 => 'Unknown (29)');
    $expected = array();
    foreach ($labels as $code => $label) {
        $check->addRows('signal', 'SNINDEX', array($port . $code => sprintf('Hex-STRING: 5A 54 45 47 00 00 00 %02X', $code)));
        $check->addRows('misc', 'DEREGREASON', array($port . $code => 'INTEGER: ' . $code));
        $expected[sprintf('ZTEG%08X', $code)] = (!$an and $code > 13) ? 'Unknown (' . $code . ')' : $label;
    }
    $check->pollGpon();
    checkPonZte($expected, $check->cache('writeDeregs'));
}

// Reconstructed eight-byte DateAndTime samples. A missing date must not hide
// a reported reason, and a missing reason must not hide a valid date.
foreach (array(
    'ZTE_C600_GPON' => array('285278465', '07 EA 0C 13 11 1B 36 00', '2026-12-19 17:27:54'),
    'ZTE_C610_GPON' => array('285278977', '07 EA 0C 13 0C 10 0A 00', '2026-12-19 12:16:10')
) as $model => $sample) {
    list($port, $hex, $date) = $sample;
    $check = new PonZteCheck($model);
    $check->addRows('signal', 'SNINDEX', array($port . '.1' => $serial,
        $port . '.2' => 'Hex-STRING: 5A 54 45 47 00 00 00 02', $port . '.3' => 'Hex-STRING: 5A 54 45 47 00 00 00 03'));
    $check->addRows('misc', 'LASTDEREGTIME', array($port . '.1' => 'Hex-STRING: ' . $hex,
        $port . '.2' => 'Hex-STRING: 00 00 00 00 00 00 00 00', $port . '.3' => 'Hex-STRING: ' . $hex));
    $check->addRows('misc', 'DEREGREASON', array($port . '.2' => 'INTEGER: 1', $port . '.1' => 'INTEGER: 9'));
    $check->pollGpon();
    checkPonZte(array('ZTEG00000001' => 'Power off ' . $date, 'ZTEG00000002' => 'Unknown',
        'ZTEG00000003' => $date), $check->cache('writeDeregs'));
}

// RFC 2579 local time, optional UTC offset, and invalid dates alongside a valid reason.
$check = new PonZteCheck('ZTE_C610_GPON');
$check->addRows('signal', 'SNINDEX', array('285278977.1' => $serial));
$check->addRows('misc', 'DEREGREASON', array('285278977.1' => 'INTEGER: rogueDyingGasp(16)'));
$timeOid = '.1.3.6.1.4.1.3902.1082.500.10.2.3.8.1.6';
foreach (array(
    '07 E8 02 1D 17 3B 3A 09' => '2024-02-29 23:59:58',
    '07 E8 02 1D 17 3B 3A 00 2D 03 1E' => '2024-02-29 23:59:58',
    '00 00 00 00 00 00 00 00' => '',
    '07 E9 02 1D 17 3B 3A 00' => '',
    '07 E8 02 1D 18 3B 3A 00' => '',
    '07 E8 02 1D 17 3B 3A 0A' => '',
    '07 E8 02 1D 17 3B 3A 00 00 02 00' => '',
    '07 E8 02 1D 17 3B 3A 00 2B 0E 00' => '',
    '07 E8 02 1D 17 3B 3A 00 2B' => '',
    '07 E8 02 1D 17 3B 3A ZZ' => ''
) as $hex => $date) {
    $check->rows[$timeOid] = array($timeOid . '.285278977.1 = Hex-STRING: ' . $hex);
    $check->pollGpon();
    checkPonZte(array('ZTEG00000001' => trim('Rogue Dying Gasp ' . $date)), $check->cache('writeDeregs'));
}

// The last reason is independent of the current signal. Invalid dates and unknown rows are ignored.
$check = new PonZteCheck('ZTE_C610_GPON');
$check->addRows('signal', 'SNINDEX', array('285278977.1' => $serial,
    '285278977.2' => 'Hex-STRING: 5A 54 45 47 00 00 00 02', '285278977.3' => 'Hex-STRING: 5A 54 45 47 00 00 00 03',
    '285278977.4' => 'Hex-STRING: 5A 54 45 47 00 00 00 04', '285278977.5' => 'Hex-STRING: 5A 54 45 47 00 00 00 04'));
$check->addRows('signal', 'SIGINDEX', array('285278977.1' => 'INTEGER: -21000', '285278977.2' => 'INTEGER: -80000'));
$check->addRows('misc', 'DEREGREASON', array('285278977.1' => 'INTEGER: 2', '285278977.2' => 'INTEGER: 8',
    '285278977.3' => 'INTEGER: 22', '285278977.4' => 'INTEGER: 9', '285278977.5' => 'INTEGER: 3'));
$check->addRows('misc', 'LASTDEREGTIME', array('285278977.1' => 'STRING: "2025-02-29 12:34:56"', '285278977.2' => '<invalid>'));
$check->pollGpon();
checkPonZte(array('ZTEG00000001' => 'LOS', 'ZTEG00000002' => 'Authentication failed',
    'ZTEG00000003' => 'Administratively disabled'), $check->cache('writeDeregs'));
checkPonZte(array('ZTEG00000001' => -21, 'ZTEG00000002' => 'Offline'), $check->cache('writeSignals'));
$check->rows = array();
$check->addRows('signal', 'SNINDEX', array('285278977.1' => $serial));
$check->addRows('misc', 'DEREGREASON', array('285278977.1' => 'No Such Object available on this agent at this OID'));
$check->pollGpon();
checkPonZte(array(), $check->cache('writeDeregs'));

// A serial can contain lowercase hex even without a signal response.
$check = new PonZteCheck('ZTE_C620_GPON');
$check->addRows('signal', 'SNINDEX', array('285278465.1' => 'Hex-STRING: 5A 54 45 47 00 00 ab cd'));
$check->addRows('misc', 'DEREGREASON', array('285278465.1' => 'INTEGER: loami(7)'));
$check->pollGpon();
checkPonZte(array('ZTEG0000ABCD' => 'LOAMi'), $check->cache('writeDeregs'));

// The ONU number in the second component may exceed 64. Preserve all learned MACs.
$check = new PonZteCheck('ZTE_C620_EPON');
$check->rows[$ifName] = array($ifName . '.285278724 = STRING: epon_olt-1/2/4');
$check->addRows('signal', 'MACINDEX', array('285278724.65' => $mac));
$check->addRows('misc', 'FDBINDEX', array(
    '101.285278724.272695552.1.0.1.2.3.4.5' => 'Hex-STRING: 00 01 02 03 04 05',
    '102.285278724.272695552.1.0.1.2.3.4.6' => 'Hex-STRING: 00 01 02 03 04 06',
    '103.285278724.272695552.1.66.67.68.69.70.71' => 'STRING: "BCDEFG"',
    '103.285278724.0' => $mac
));
$check->pollEpon();
checkPonZte(false, in_array($ifDescr, $check->walks));
checkPonZte(array('00:11:22:33:44:55' => 'epon-onu_1/2/4:65'), $check->cache('writeInterfaces'));
checkPonZte(array('285278724.65' => '00:11:22:33:44:55'), $check->cache('writeOnuCache'));
checkPonZte(array('00:11:22:33:44:55' => array(
    1 => array('mac' => '00:01:02:03:04:05', 'vlan' => '101'),
    2 => array('mac' => '00:01:02:03:04:06', 'vlan' => '102'),
    3 => array('mac' => '42:43:44:45:46:47', 'vlan' => '103')
)), $check->cache('writeFdb'));

// Check both sides of the old bit boundaries without an IF-MIB response.
$layouts = array(
    'ZTE_C620_GPON' => array(285278208, 256, 1, 'gpon-onu_1/'),
    'ZTE_C620_EPON' => array(285278208, 256, 1, 'epon-onu_1/'),
    'ZTE_C320_GPON' => array(268435456, 65536, 256, 'gpon-onu_0/'),
    'ZTE_300' => array(2415919104, 1048576, 65536, 'epon-onu_0/')
);
foreach ($layouts as $template => $layout) {
    list($base, $slotStep, $portStep, $prefix) = $layout;
    $check = new PonZteCheck($template);
    $onus = array();
    $expected = array();
    foreach (array(1, 7, 8, 9, 15, 16, 17, 20) as $slot) {
        for ($port = 1; $port <= 16; $port++) {
            foreach (array(1, 2, 63, 64, 65, 127, 128) as $onu) {
                $identifier = $slot . '/' . $port . ':' . $onu;
                $slotIndex = $base + $slot * $slotStep;
                if ($template == 'ZTE_300') {
                    $index = sprintf('%.0f', $slotIndex + ($port - 1) * $portStep + $onu * 256);
                } else {
                    $index = ($slotIndex + $port * $portStep) . '.' . $onu;
                }
                $onus[$index] = $identifier;
                $expected[$identifier] = $prefix . $identifier;
            }
        }
    }
    $check->interfacesOnly($onus);
    checkPonZte($expected, $check->cache('writeInterfaces'));
    checkPonZte(array($ifName, $ifDescr), $check->walks);
}

print('ZTE PON checks passed' . PHP_EOL);
