<?php

/**
 * Shared SNMP polling and cache handling for GPON and EPON collectors.
 */
abstract class PonBase {

    /**
     * Contains current HAL instance OLT parameters
     *
     * @var array
     */
    protected $oltParameters = array();

    /**
     * SNMP helper
     *
     * @var object
     */
    protected $snmp;

    /**
     * OLT cache writer
     *
     * @var object
     */
    protected $olt = '';

    /**
     * Current OLT switch id
     *
     * @var int
     */
    protected $oltid = 0;

    /**
     * Current OLT IP
     *
     * @var string
     */
    protected $oltIp = '';

    /**
     * Current OLT IP with SNMP port
     *
     * @var string
     */
    protected $oltFullAddress = '';

    /**
     * Current OLT snmp community
     *
     * @var string
     */
    protected $oltCommunity = '';

    /**
     * Take only needed SNMP template for current OLT.
     *
     * @var array
     */
    protected $currentSnmpTemplate;

    /**
     * Contains all ONUs MAC addresses.
     *
     * @var array
     */
    protected $macIndex = array();

    /**
     * Contains all signals
     *
     * @var array
     */
    protected $sigIndex = array();

    /**
     * Contains all interface names => ONU ID
     *
     * @var array
     */
    protected $intIndex = array();

    /**
     * Contains FDB
     *
     * @var array
     */
    protected $fdbIndex = array();

    /**
     * Contains type EPON or GPON.
     *
     * @var string
     */
    public $ponType = '';

    /**
     * Contains all serial numbers => index
     *
     * @var array
     */
    protected $snIndex = array();

    /**
     * Contains distances for ONTs
     *
     * @var array
     */
    protected $distanceIndex = array();

    /**
     * Initializes the collector for the selected OLT and SNMP template.
     *
     * @param array $oltParameters
     * @param array $snmpTemplates
     */
    public function __construct($oltParameters, $snmpTemplates) {
        $this->oltParameters = $oltParameters;

        $this->oltid = $oltParameters['ID'];
        $this->oltIp = $oltParameters['IP'];
        $this->oltFullAddress = $this->oltIp . ':' . PONizer::SNMPPORT;
        $this->oltCommunity = $oltParameters['COMMUNITY'];
        $this->ponType = $oltParameters['TYPE'];

        $this->initSNMP();
        $this->initOltAttractor();
        $this->currentSnmpTemplate = $snmpTemplates[$oltParameters['MODELID']];
        if (!isset($this->currentSnmpTemplate['signal']['POLLTYPE'])) {
            $this->currentSnmpTemplate['signal']['POLLTYPE'] = 'default';
        }
        if (!isset($this->currentSnmpTemplate['signal']['SIGNALTYPE'])) {
            $this->currentSnmpTemplate['signal']['SIGNALTYPE'] = 'OLTRX';
        }
    }

    /**
     * Creates single instance of SNMPHelper object
     *
     * @return void
     */
    protected function initSNMP() {
        $this->snmp = new SNMPHelper();
    }

    /**
     * Inits current OLT data abstraction layer for further usage
     */
    protected function initOltAttractor() {
        $this->olt = new OLTAttractor($this->oltParameters['ID']);
    }

    /**
     * Returns the SNMP walk as individual rows.
     *
     * @param string $oid
     *
     * @return array
     */
    protected function snmpwalk($oid) {
        $data = $this->snmp->walk($this->oltFullAddress, $this->oltCommunity, $oid, PONizer::SNMPCACHE);
        return (explodeRows(trim($data)));
    }

    /**
     * Converts hex to string value
     *
     * @param string $hex
     * @return string
     */
    protected function hexToString($hex) {
        return (pack('H*', $hex));
    }

    /**
     * Remove oid + dot from string
     *
     * @param string $oid
     * @param string $str
     *
     * @return string
     */
    protected function strRemoveOidWithDot($oid, $str) {
        return (trim(str_replace($oid . ".", '', $str)));
    }

    /**
     * Wrapper around str_replace to make code more pretty
     *
     * @param string $search
     * @param string $str
     *
     * @return string
     */
    protected function strRemove($search, $str) {
        return (trim(str_replace($search, '', $str)));
    }

    /**
     * Normalizes signal levels for both EPON and GPON
     *
     * @return void
     */
    protected function signalIndexProcessing() {
        foreach ($this->sigIndex as $devIndex => &$eachsig) {
            if ($eachsig == $this->currentSnmpTemplate['signal']['DOWNVALUE']) {
                $eachsig = 'Offline';
            }
            if (isset($this->currentSnmpTemplate['signal']['DOWNVALUE2'])) {
                if ($eachsig == $this->currentSnmpTemplate['signal']['DOWNVALUE2']) {
                    $eachsig = 'Offline';
                }
            }
            if (isset($this->currentSnmpTemplate['signal']['DOWNVALUE3'])) {
                if ($eachsig == $this->currentSnmpTemplate['signal']['DOWNVALUE3']) {
                    $eachsig = 'Offline';
                }
            }
            if ($eachsig != 'Offline') {
                $eachsig = str_replace('"', '', $eachsig);
                if ($this->currentSnmpTemplate['signal']['OFFSETMODE'] == 'div') {
                    if ($this->currentSnmpTemplate['signal']['OFFSET']) {
                        $div = $this->currentSnmpTemplate['signal']['OFFSET'];
                        if ($this->currentSnmpTemplate['signal']['SIGNALTYPE'] == 'ONURX') {
                            $div = $this->currentSnmpTemplate['signal']['ONURXOFFSET'];
                            $exploDevIndex = explode('.', $devIndex);
                            $devIndex = $exploDevIndex[0] . "." . $exploDevIndex[1];
                            $this->sigIndex[$devIndex] = $eachsig / $div;
                        }
                        $eachsig = $eachsig / $div;
                    }
                }
            }
        }
    }

    /**
     * Serial number indexes preprocessing.
     *
     * @return void
     */
    protected function serialIndexGponProcessing() {
        foreach ($this->snIndex as $devIndex => &$eachSn) {
            $eachSn = str_replace(' ', ':', $eachSn);
            $eachSn = strtoupper($eachSn);
        }
    }

    /**
     * Getting raw snmp interface index => mac onu
     *
     * @return array
     */
    protected function macIndexRawCalc() {
        $macIndex = array();
        $macIndexTmp = $this->snmpwalk($this->currentSnmpTemplate['signal']['MACINDEX']);
        foreach ($macIndexTmp as $io => $value) {
            $value = $this->strRemoveOidWithDot($this->currentSnmpTemplate['signal']['MACINDEX'], $value);
            $value = $this->strRemove($this->currentSnmpTemplate['signal']['MACVALUE'], $value);
            $macIndex[$io] = $value;
        }
        return ($macIndex);
    }

    /**
     * Prettyfying result of macIndexRawCalc
     *
     * @return void
     */
    protected function macIndexCalc() {
        $macIndexRaw = $this->macIndexRawCalc();
        if (!empty($macIndexRaw)) {
            foreach ($macIndexRaw as $rawIo => $rawEach) {
                $explodeIndex = explode('=', $rawEach);
                if (isset($explodeIndex[1])) {
                    $naturalIndex = trim($explodeIndex[0]);
                    $naturalMac = trim($explodeIndex[1]);
                    $this->macIndex[$naturalIndex] = $naturalMac;
                }
            }
        }
    }

    /**
     * Reads signal values individually or as a complete table.
     * A walk of a missing instance can return the next ONU instead.
     *
     * @param array $data
     * @param bool $matchIndex require the requested ONU for individual walks
     *
     * @return void
     */
    protected function sigIndexCalc($data, $matchIndex = false) {
        $this->sigIndex = array();
        if (!empty($data)) {
            $signal = $this->currentSnmpTemplate['signal'];
            $oid = ($signal['SIGNALTYPE'] == 'ONURX') ? $signal['ONURXINDEX'] : $signal['SIGINDEX'];
            if ($signal['POLLTYPE'] == 'default') {
                foreach ($data as $ioIndex => $eachVal) {
                    $rows = $this->snmpwalk($oid . $ioIndex);
                    if (isset($rows[0])) {
                        $this->parseSignalRow($rows[0], $oid, $matchIndex ? (string) $ioIndex : false);
                    }
                }
            }
            if ($signal['POLLTYPE'] == 'fast') {
                $rows = $this->snmpwalk(substr($oid, 0, -1));
                foreach ($rows as $eachRow) {
                    $this->parseSignalRow($eachRow, $oid);
                }
            }
        }
    }

    /**
     * Stores a single signal row using the ONU index from the SNMP reply.
     *
     * @param string $row
     * @param string $oid
     * @param string|false $expectedIndex
     *
     * @return void
     */
    protected function parseSignalRow($row, $oid, $expectedIndex = false) {
        $signal = $this->currentSnmpTemplate['signal'];
        $row = $this->strRemove($signal['SIGVALUE'], $row);
        $parts = explode('=', $this->strRemove($oid, $row));
        if (isset($parts[1])) {
            $index = trim($parts[0]);
            $value = trim($parts[1]);
            if ($signal['SIGNALTYPE'] == 'ONURX') {
                $indexParts = explode('.', $index);
                if (!isset($indexParts[1])) {
                    return;
                }
                $index = $indexParts[0] . '.' . $indexParts[1];
                if ($value != 65535) {
                    if ($value <= 30000) {
                        $value = $value * 0.002 - 30;
                    } else {
                        $value = ($value - 65535) * 0.002 - 30;
                    }
                }
            }
            if ($expectedIndex === false or $expectedIndex === $index) {
                $this->sigIndex[$index] = $value;
            }
        }
    }

    /**
     * Reads the forwarding table.
     *
     * @return void
     */
    protected function fdbCalc() {
        $this->fdbIndex = $this->snmpwalk($this->currentSnmpTemplate['misc']['FDBINDEX']);
        foreach ($this->fdbIndex as $id => &$value) {
            $value = $this->strRemoveOidWithDot($this->currentSnmpTemplate['misc']['FDBINDEX'], $value);
        }
    }

    /**
     * Reads serial numbers indexed by ONU.
     *
     * @return void
     */
    protected function snIndexProcess() {
        $oid = $this->currentSnmpTemplate['signal']['SNINDEX'];
        $forceHex = false;
        if (isset($this->currentSnmpTemplate['signal']['SNFORCEHEXMODE']) and $this->currentSnmpTemplate['signal']['SNFORCEHEXMODE']) {
            $forceHex = true;
            $this->snmp->setWalkOptions(' -Ox');
        }
        if (isset($this->currentSnmpTemplate['signal']['SNINDEXFIX']) and $this->currentSnmpTemplate['signal']['SNINDEXFIX']) {
            $data = $this->snmp->walk($this->oltFullAddress, $this->oltCommunity, $oid, PONizer::SNMPCACHE);
            // try to split multiline STRING values into one row
            $this->snIndex = preg_split('/\r?\n(?=' . preg_quote($oid, '/') . ')/', trim($data));
        } else {
            $this->snIndex = $this->snmpwalk($oid); // broken for multiline STRING values
        }
        if ($forceHex) {
            $this->snmp->setWalkOptions('');
        }
        foreach ($this->snIndex as $io => &$value) {
            $value = $this->strRemove($this->currentSnmpTemplate['signal']['SNVALUE'], $value);
            $value = $this->strRemoveOidWithDot($oid, $value);
            $value = trim($value);
        }
    }

    /**
     * Reads distances indexed by ONU.
     *
     * @return void
     */
    protected function distanceIndexProcess() {
        if ($this->currentSnmpTemplate['signal']['POLLTYPE'] == 'default') {
            foreach ($this->snIndex as $ioIndex => $eachSn) {
                $tmpDist = $this->snmpwalk($this->currentSnmpTemplate['signal']['DISTANCE'] . '.' . $ioIndex);
                $distIndex = $this->strRemoveOidWithDot($this->currentSnmpTemplate['signal']['DISTANCE'], $tmpDist[0]);
                $distIndex = $this->strRemove($this->currentSnmpTemplate['signal']['DISTVALUE'], $distIndex);
                $explodeDist = explode('=', $distIndex);
                $naturalIndex = trim($explodeDist[0]);
                if (isset($explodeDist[1])) {
                    $naturalDist = trim($explodeDist[1]);
                    $this->distanceIndex[$naturalIndex] = $naturalDist;
                }
            }
        }
        if ($this->currentSnmpTemplate['signal']['POLLTYPE'] == 'fast') {
            $tmpDist = $this->snmpwalk($this->currentSnmpTemplate['signal']['DISTANCE']);
            foreach ($tmpDist as $eachDist) {
                $distIndex = $this->strRemoveOidWithDot($this->currentSnmpTemplate['signal']['DISTANCE'], $eachDist);
                $distIndex = $this->strRemove($this->currentSnmpTemplate['signal']['DISTVALUE'], $distIndex);
                $explodeDist = explode('=', $distIndex);
                $naturalIndex = trim($explodeDist[0]);
                if (isset($explodeDist[1])) {
                    $naturalDist = trim($explodeDist[1]);
                    $this->distanceIndex[$naturalIndex] = $naturalDist;
                }
            }
        }
    }

    /**
     * Performs signal preprocessing for sig/sn index arrays and stores it into cache for GPON devices
     *
     * @return void
     */
    protected function signalParseGpon() {

        $result = array();

        //signal index preprocessing
        if ((!empty($this->sigIndex)) and (!empty($this->snIndex))) {
            $this->signalIndexProcessing();
            $this->serialIndexGponProcessing();
            $realData = array_intersect_key($this->snIndex, $this->sigIndex);

            //storing results
            foreach ($realData as $devId => $eachSn) {
                $result[$this->snIndex[$devId]] = $this->sigIndex[$devId];
                $tmpSig = $this->sigIndex[$devId];
                if ($tmpSig == 'Offline') {
                    $tmpSig = -9000;
                }
                //signal history filling
                $this->olt->writeSignalHistory($this->snIndex[$devId], $tmpSig);
            }
        }
        $this->olt->writeSignals($result);
    }

    /**
     * Parses distances for GPON devices
     *
     * @return void
     */
    protected function distanceParseGpon() {
        $result = array();

        //distance index preprocessing
        if (!empty($this->distanceIndex) and !empty($this->snIndex)) {
            $realData = array_intersect_key($this->snIndex, $this->distanceIndex);
            foreach ($realData as $io => $eachsn) {
                $result[$this->snIndex[$io]] = $this->distanceIndex[$io];
            }
        }
        $this->olt->writeDistances($result);
    }

    /**
     * Parses serial numbers.
     *
     * @return void
     */
    protected function serialNumberParse() {
        $result = array();
        foreach ($this->snIndex as $rawIo => $rawEach) {
            $split = explode("=", $rawEach);
            if (isset($split[1])) {
                $naturalIndex = trim($split[0]);
                $rawSn = trim($split[1]);
                $tmpSn = explode(" ", $rawSn);
                $check = trim($tmpSn[0]);
                if ($check == 'STRING:') {
                    $naturalSn = $this->serialNumberBinaryParse($this->snmpWalkStringDecode($rawSn));
                } else {
                    $naturalSn = $this->serialNumberHexParse($tmpSn);
                }

                $result[$naturalIndex] = $naturalSn;
            }
        }
        unset($this->snIndex);
        $this->snIndex = $result;
    }

    /**
     * Decodes snmpwalk STRING: "..." into raw octet bytes.
     * Keeps spaces and unescapes \", \\, \n, \r, \t. Real newlines from SNINDEXFIX stay as-is.
     *
     * @param string $rawSn value after "=", e.g. STRING: "HWTCP-e\""
     *
     * @return string
     */
    protected function snmpWalkStringDecode($rawSn) {
        $result = '';
        $payload = trim($rawSn);
        if (strpos($payload, 'STRING:') === 0) {
            $payload = trim(substr($payload, 7));
        }
        if (strlen($payload) >= 2 and $payload[0] == '"') {
            $decoded = '';
            $len = strlen($payload);
            $i = 1;
            while ($i < $len) {
                $ch = $payload[$i];
                if ($ch == '\\' and ($i + 1) < $len) {
                    $next = $payload[$i + 1];
                    switch ($next) {
                        case 'n':
                            $decoded .= "\n";
                            break;
                        case 'r':
                            $decoded .= "\r";
                            break;
                        case 't':
                            $decoded .= "\t";
                            break;
                        default:
                            // \", \\ or unknown escape - take next char literally
                            $decoded .= $next;
                            break;
                    }
                    $i += 2;
                } else {
                    if ($ch == '"') {
                        break;
                    } else {
                        $decoded .= $ch;
                        $i++;
                    }
                }
            }
            $result = $decoded;
        } else {
            $result = trim($payload, '"');
        }
        return ($result);
    }

    /**
     * Parsing serial number in binary format and converting it to needed format.
     *
     * @param string $rawSn
     *
     * @return string
     */
    protected function serialNumberBinaryParse($rawSn) {
        $parts = array();
        $hexSn = bin2hex($rawSn);
        if (strlen($hexSn) == 20) {
            $parts[0] = $this->serialNumberPartsTranslate($hexSn[2] . $hexSn[3]);
            $parts[1] = $this->serialNumberPartsTranslate($hexSn[4] . $hexSn[5]);
            $parts[2] = $this->serialNumberPartsTranslate($hexSn[6] . $hexSn[7]);
            $parts[3] = $this->serialNumberPartsTranslate($hexSn[8] . $hexSn[9]);
            $parts[4] = '';
            for ($i = 10; $i <= 17; $i++) {
                $parts[4] .= $hexSn[$i];
            }
        } else {
            $parts[0] = $this->serialNumberPartsTranslate($hexSn[0] . $hexSn[1]);
            $parts[1] = $this->serialNumberPartsTranslate($hexSn[2] . $hexSn[3]);
            $parts[2] = $this->serialNumberPartsTranslate($hexSn[4] . $hexSn[5]);
            $parts[3] = $this->serialNumberPartsTranslate($hexSn[6] . $hexSn[7]);
            $parts[4] = '';
            for ($i = 8; $i <= 15; $i++) {
                $parts[4] .= $hexSn[$i];
            }
        }
        $result = implode("", $parts);
        return ($result);
    }

    /**
     * Parsing serial number in hex format and converting it to needed format.
     *
     * @param array $rawSn
     *
     * @return string
     */
    protected function serialNumberHexParse($rawSn) {
        $parts[0] = $this->serialNumberPartsTranslate($rawSn[0]);
        $parts[1] = $this->serialNumberPartsTranslate($rawSn[1]);
        $parts[2] = $this->serialNumberPartsTranslate($rawSn[2]);
        $parts[3] = $this->serialNumberPartsTranslate($rawSn[3]);
        $parts[4] = $rawSn[4] . $rawSn[5] . $rawSn[6] . $rawSn[7];
        $result = implode("", $parts);
        return ($result);
    }

    /**
     * Check mode to convert serial number string vs raw.
     *
     * @param string $part
     *
     * @return string
     */
    protected function serialNumberPartsTranslate($part) {
        if ($this->currentSnmpTemplate['signal']['SNMODE'] == 'STRING') {
            return ($this->hexToString($part));
        }
        if ($this->currentSnmpTemplate['signal']['SNMODE'] == 'PURE') {
            return ($part);
        }
    }

    /**
     * Parses temperature data and saves it into the temperature cache
     *
     * @return void
     */
    protected function temperatureParse() {
        $temperatureIndexOid = $this->currentSnmpTemplate['system']['TEMPERATURE'];
        $tempRaw = $this->snmp->walk($this->oltFullAddress, $this->oltCommunity, $temperatureIndexOid, PONizer::SNMPCACHE);
        if (!empty($this->oltid) and !empty($tempRaw)) {
            $tempRaw = explode(':', $tempRaw);
            $tempRaw = $tempRaw[1];
            $tempRaw = trim($tempRaw);
            $this->olt->writeTemperature($tempRaw);
        }
    }

    /**
     * Polls GPON serial numbers, signal levels and optional distances.
     *
     * @return void
     */
    protected function pollGponSignals() {
        $this->snIndexProcess();
        $this->serialNumberParse();
        $this->sigIndexCalc($this->snIndex);
        $this->signalParseGpon();

        if (isset($this->currentSnmpTemplate['signal']['DISTANCE'])) {
            $this->distanceIndexProcess();
            $this->distanceParseGpon();
        }
    }

    /**
     * Parses uptime data and saves it into the uptime cache
     *
     * @return void
     */
    protected function uptimeParse() {
        $uptimeIndexOid = $this->currentSnmpTemplate['system']['UPTIME'];
        $uptimeRaw = $this->snmp->walk($this->oltFullAddress, $this->oltCommunity, $uptimeIndexOid, PONizer::SNMPCACHE);
        if (!empty($this->oltid) and !empty($uptimeRaw)) {
            $uptimeRaw = explode(')', $uptimeRaw, 2);
            if (isset($uptimeRaw[1])) {
                $this->olt->writeUptime(trim($uptimeRaw[1]));
            }
        }
    }

    /**
     * Polls optional OLT health data for both EPON and GPON.
     *
     * @return void
     */
    protected function pollSystem() {
        if (isset($this->currentSnmpTemplate['system']['UPTIME'])) {
            $this->uptimeParse();
        }
        if (isset($this->currentSnmpTemplate['system']['TEMPERATURE'])) {
            $this->temperatureParse();
        }
    }
}
