<?php

/**
 * Run with php docs/clitools/ponzteprofilecheck.php
 * Reuse the offline HAL fixtures and put all profile files in a private temp directory.
 */
if (PHP_SAPI != 'cli') {
    die();
}

require_once(__DIR__ . '/ponhalcheck.php');
if (class_exists('PonZteProfile', false)) {
    throw new Exception('Profiling was loaded without an option');
}

class PonProfileCheckConfig extends PonHalCheckConfig {

    public function __construct($version, $mode, $ids = '') {
        parent::__construct($version);
        $this->alterCfg['ZTEPON_PROFILING'] = $mode;
        $this->alterCfg['ZTEPON_PROFILING_OLTS'] = $ids;
        $this->alterCfg['SWITCHES_AUTH_ENABLED'] = 0;
    }
}

class PonProfileCheck extends PonHalCheck {

    public function enabled($oltId) {
        return ($this->hasZteProfile($oltId));
    }
}

function wf_TableCell($value) {
    return ('<td>' . $value . '</td>');
}

function wf_TableRow($cells, $class) {
    return ('<tr>' . $cells . '</tr>');
}

function wf_TableBody($rows) {
    return ('<table>' . $rows . '</table>');
}

function wf_Link($url, $label) {
    return ('<a href="' . $url . '">' . $label . '</a>');
}

function wf_BackLink($url) {
    return ($url);
}

function wf_img($url) {
    return ($url);
}

class PonProfileCheckSystem {

    public function checkForRight($right) {
        return (false);
    }
}

$system = new PonProfileCheckSystem();

function checkProfile($ok, $message) {
    if (!$ok) {
        throw new Exception($message);
    }
}

$ubillingConfig = new PonProfileCheckConfig('1', '2', ' 12, 1 ');
foreach (array('Huawei-MA-Gpon', 'Huawei-MA58xx-Gpon', 'Eltex-LTP', 'ZTE_300', 'ZTE_C620_GPON') as $model) {
    $template = rcms_parse_ini_file('config/snmptemplates/' . $model, true);
    $poller = new PonProfileCheck($template);
    checkProfile($poller->enabled(1) === (strpos($model, 'ZTE_') === 0), 'Wrong vendor ' . $model);
    checkProfile(!$poller->enabled(12), 'Unknown OLT');
}
foreach (array(array('0', '2', ''), array('1', '0', ''), array('1', 'invalid', ''), array('1', '2', '10,11')) as $args) {
    $ubillingConfig = new PonProfileCheckConfig($args[0], $args[1], $args[2]);
    checkProfile(!PONZteHal::getProfileMode(1), 'Expected profiling to be disabled');
}

$template = rcms_parse_ini_file('config/snmptemplates/ZTE_300', true);
unset($template['misc'], $template['signal']['DISTANCE'], $template['system']);
$mac = $template['signal']['MACINDEX'];
$sig = $template['signal']['SIGINDEX'];
$name = PonZte::OID_IFNAME;
$index = '2428502272';
SNMPHelper::$rows = array(
    $mac => $mac . '.' . $index . ' = Hex-STRING: 00 11 22 33 44 55',
    $sig . $index => $sig . $index . ' = STRING: "-17.5"',
    $name => $name . '.268959744 = STRING: "epon_1/12/1"'
);

require_once('api/libs/api.ponzteprofile.php');
$root = getcwd();
$tmp = sys_get_temp_dir() . '/ponzte-' . uniqid();
checkProfile(mkdir($tmp, 0700) and chdir($tmp), 'Cannot create test directory');
mkdir(dirname(PonZteProfile::PATH), 0700, true);
$file = PonZteProfile::PATH . '1';
foreach (array(0, 1, 2) as $mode) {
    $ubillingConfig = new PonProfileCheckConfig('1', $mode);
    $poller = new PonProfileCheck($template);
    SNMPHelper::$walks = OLTAttractor::$writes = array();
    $poller->pollOltSignal(1, true);
    if (!$mode) {
        checkProfile(!file_exists($file), 'Disabled profile wrote a file');
        $original = OLTAttractor::$writes;
        continue;
    }
    checkProfile(SNMPHelper::$walks === array_keys(SNMPHelper::$rows) and OLTAttractor::$writes === $original, 'Changed poll');
    $runs = PonZteProfile::read(1);
    checkProfile(count($runs) == $mode and $runs[0]['mode'] == $mode, 'Missing run');
    checkProfile($runs[0]['stats']['SIGINDEX']['matched'] == 1 and $runs[0]['stats']['writeSignalHistory']['count'] == 1, 'Counts');
    checkProfile(count($runs[0]['slow']) == ($mode == 2 ? 3 : 0), 'Wrong detail level');
    $_GET = array('oltstats' => 'true', 'pollstats' => 'true', 'zteprofile' => '1');
    $html = $poller->renderOltStats();
    checkProfile(strpos($html, 'SIGINDEX') !== false and (strpos($html, $index) !== false) === ($mode == 2), 'Profile view');
    checkProfile(strpos(file_get_contents($file), '00:11:22') === false, 'MAC in profile');
}

// Check deterministic percentiles, incomplete responses and the history limit.
$template['signal']['POLLTYPE'] = 'default';
$template['signal']['SIGNALTYPE'] = 'OLTRX';
$profile = new PonZteProfile(1, 2, $template);
for ($i = 0; $i <= PonZteProfile::HISTORY; $i++) {
    $profile->start();
    for ($j = 1; $j <= 100; $j++) {
        $profile->recordWalk($sig . $j, $sig . $j . ' = STRING: "private"', $j);
    }
    $profile->recordWalk($mac, '', 1);
    $profile->recordWalk($mac, 'Timeout: private', 1);
    $profile->recordWalk($mac, $mac . '.1 = No Such Instance', 1);
    $profile->recordWalk($sig . '101', $sig . '102 = STRING: "private"', 101);
    $profile->finish();
}
$runs = PonZteProfile::read(1);
$stats = $runs[0]['stats'];
checkProfile(count($runs) == 10 and count($runs[0]['slow']) == 10 and $runs[0]['slow'][0]['index'] === '101', 'Limits');
checkProfile($stats['SIGINDEX']['p95'] == 96 and $stats['SIGINDEX']['p99'] == 100 and $stats['SIGINDEX']['unexpected'] == 1, 'Distribution');
checkProfile($runs[0]['unexpected'][0]['index'] === '101', 'Unexpected OID index');
checkProfile($stats['MACINDEX']['rows'] == 0 and $stats['MACINDEX']['empty'] == 1 and $stats['MACINDEX']['timeout'] == 1, 'Empty and timeout');
checkProfile(strpos(file_get_contents($file), 'private') === false, 'Raw response in profile');
file_put_contents($file, '{');
checkProfile(PonZteProfile::read(1) === array(), 'Broken JSON');
unlink($file);
rmdir(dirname($file));
rmdir('exports/pondata');
rmdir('exports');
chdir($root);
rmdir($tmp);
echo 'ZTE profile checks passed' . PHP_EOL;
