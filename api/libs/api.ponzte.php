<?php

/**
 * ZTE-like PON devices management
 */
class PonZte {

    const OID_IFNAME = '.1.3.6.1.2.1.31.1.1.1.1';
    const OID_IFDESCR = '.1.3.6.1.2.1.2.2.1.2';

    /**
     * Contains current HAL instance OLT parameters
     *
     * @var array
     */
    protected $oltParameters = array();

    /**
     * Contains snmp helper object
     * 
     * @var object
     */
    protected $snmp;

    /**
     * Contains OLTData
     *
     * @var object
     */
    protected $olt = '';

    /**
     * Contains all OLTs snmp tmplates
     * 
     * @var array
     */
    protected $snmpTemplates = array();

    /**
     * Contains all OLTs devices with proper snmp config
     * 
     * @var array
     */
    protected $allOltSnmp = array();

    /**
     * Contains all olt models
     * 
     * @var array
     */
    protected $allOltModels = array();

    /**
     * Contains all OLTs devices
     * 
     * @var array
     */
    protected $allOltDevices = array();

    /**
     * Current OLT switch id
     * 
     * @var int
     */
    protected $oltid = 0;

    /**
     * Current OLT IP with SNMP port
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
     * Contains PON paths from IF-MIB by interface index
     * 
     * @var array
     */
    protected $intIndex = array();

    /**
     * Unique physical paths by shelf-zero OLT ID for legacy ONU tables
     *
     * @var array
     */
    protected $legacyPorts = array();

    /**
     * Shelf numbers by slot from the legacy ZTE card table
     *
     * @var array
     */
    protected $cardShelves = array();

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
     * Creates new PON poller/parser proto
     * 
     * @param array $oltParameters
     * @param array $snmpTemplates
     */
    public function __construct($oltParameters, $snmpTemplates) {
        $this->oltParameters = $oltParameters;

        //unpacking OLT settings
        $oltModelId = $this->oltParameters['MODELID'];
        $oltid = $this->oltParameters['ID'];
        $oltIp = $this->oltParameters['IP'];
        $oltCommunity = $this->oltParameters['COMMUNITY'];
        $oltNoFDBQ = $this->oltParameters['NOFDB'];
        $ponType = $this->oltParameters['TYPE'];

        //setting some object properties
        $this->oltid = $oltid;
        $this->oltCommunity = $oltCommunity;
        $this->oltIp = $oltIp;
        $this->oltFullAddress = $oltIp . ':' . PONizer::SNMPPORT;
        $this->ponType = $ponType;

        $this->initSNMP();
        $this->initOltAttractor();
        $this->loadOltDevices();
        $this->loadOltModels();
        $this->snmpTemplates = $snmpTemplates;
        $this->currentSnmpTemplate = $this->snmpTemplates[$oltModelId];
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
     * Loads all available snmp models data into private data property
     * 
     * @return void
     */
    protected function loadOltModels() {
        $rawModels = zb_SwitchModelsGetAll();
        if (!empty($rawModels)) {
            foreach ($rawModels as $io => $each) {
                $this->allOltModels[$each['id']]['modelname'] = $each['modelname'];
                $this->allOltModels[$each['id']]['snmptemplate'] = $each['snmptemplate'];
                $this->allOltModels[$each['id']]['ports'] = $each['ports'];
            }
        }
    }

    /**
     * Loads all available devices set as OLT
     * 
     * @return void
     */
    protected function loadOltDevices() {
        $query = "SELECT `id`,`ip`,`location`,`snmp`,`modelid` from `switches` WHERE `desc` LIKE '%OLT%';";
        $raw = simple_queryall($query);
        if (!empty($raw)) {
            foreach ($raw as $io => $each) {
                $this->allOltDevices[$each['id']] = $each['ip'] . ' - ' . $each['location'];
                if (!empty($each['snmp'])) {
                    $this->allOltSnmp[$each['id']]['community'] = $each['snmp'];
                    $this->allOltSnmp[$each['id']]['modelid'] = $each['modelid'];
                    $this->allOltSnmp[$each['id']]['ip'] = $each['ip'];
                }
            }
        }
    }

    //wrappers

    /**
     * Wrapper around $this->snmp->walk method and explodeRows function to get less string length.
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
        return pack('H*', $hex);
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

    //processing functions

    /**
     * Epon signals preprocessing
     * 
     * @return array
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
     * Normalizes EPON MAC addresses and removes empty registration slots.
     *
     * @return void
     */
    protected function macIndexEponProcessing() {
        foreach ($this->macIndex as $devIndex => $eachMac) {
            $mac = strtolower(preg_replace('/\s+/', ':', trim($eachMac)));
            if ($mac == '' or $mac == '00:00:00:00:00:00' or $mac == 'ff:ff:ff:ff:ff:ff') {
                unset($this->macIndex[$devIndex]);
            } else {
                $this->macIndex[$devIndex] = $mac;
            }
        }
    }

    /**
     * An ONU moved to a different port may still have its old registration.
     * Only resolve duplicate MACs with exactly one measured signal.
     *
     * @return array
     */
    protected function resolveEponMacs() {
        $result = array();
        $counts = array_count_values($this->macIndex);
        $measured = array();
        foreach ($this->macIndex as $index => $mac) {
            if ($counts[$mac] == 1) {
                $result[$index] = $mac;
            } elseif (isset($this->sigIndex[$index]) and is_numeric($this->sigIndex[$index])) {
                $measured[$mac][] = $index;
            }
        }
        foreach ($measured as $mac => $indexes) {
            if (count($indexes) == 1) {
                $result[$indexes[0]] = $mac;
            }
        }
        return ($result);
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
     * Builds a legacy OLT ID from the slot and port in a physical IF-MIB name.
     * On C3xx the same number can identify different ports in IF-MIB and 3902.1012.
     *
     * @param string $path
     *
     * @return int|false
     */
    protected function legacyPortIndex($path) {
        if (strpos($path, ':') !== false) {
            return (false);
        }
        $parts = explode('/', $path);
        $port = (int) array_pop($parts);
        $slot = (int) array_pop($parts);
        if ($slot > 0 and $slot <= 255 and $port > 0 and $port <= 255) {
            return (0x10000000 | ($slot << 16) | ($port << 8));
        }
        return (false);
    }

    /**
     * Reads rack.shelf.slot when a legacy PON index omits the shelf.
     * A slot present in multiple chassis is not enough to identify a port.
     *
     * @return void
     */
    protected function loadCardShelves() {
        if (empty($this->currentSnmpTemplate['misc']['ALLCARDS'])) {
            return;
        }
        $oid = rtrim($this->currentSnmpTemplate['misc']['ALLCARDS'], '.');
        if (strpos($oid, '3902.1015.2.1.1.3.1.4') === false) {
            return;
        }
        $pattern = '/^\.?' . preg_quote(ltrim($oid, '.'), '/') . '\.(\d+)\.(\d+)\.(\d+)\s*=\s*(?:STRING:\s*)?"?[A-Z0-9_-]+"?$/iD';
        $locations = array();
        foreach ($this->snmpwalk($oid) as $eachRow) {
            if (preg_match($pattern, trim($eachRow), $match)) {
                $locations[$match[3]][$match[1] . '.' . $match[2]] = (int) $match[2];
            }
        }
        foreach ($locations as $slot => $shelves) {
            if (count($shelves) == 1) {
                $this->cardShelves[$slot] = reset($shelves);
            }
        }
    }

    /**
     * Reads one IF-MIB column without replacing previously resolved names.
     *
     * @param string $oid
     *
     * @return void
     */
    protected function readInterfaceNames($oid) {
        $prefix = ltrim($oid, '.') . '.';
        $rows = $this->snmpwalk($oid);
        foreach ($rows as $eachRow) {
            $parts = explode('=', $eachRow, 2);
            $key = ltrim(trim($parts[0]), '.');
            if (!isset($parts[1]) or strpos($key, $prefix) !== 0) {
                continue;
            }
            $index = substr($key, strlen($prefix));
            if (isset($this->intIndex[$index]) or !preg_match('/^[1-9][0-9]{0,9}$/D', $index)) {
                continue;
            }
            $name = trim(preg_replace('/^STRING:\s*/i', '', trim($parts[1])), '" ');
            $path = $this->parseInterfaceName($name);
            if ($path === false) {
                continue;
            }
            $this->intIndex[$index] = $path;
            $legacyIndex = $this->legacyPortIndex($path);
            if ($legacyIndex === false) {
                continue;
            }
            if (!isset($this->legacyPorts[$legacyIndex])) {
                $this->legacyPorts[$legacyIndex] = $path;
            } elseif ($this->legacyPorts[$legacyIndex] !== $path) {
                // The ONU key alone cannot distinguish two shelves.
                $this->legacyPorts[$legacyIndex] = false;
            }
        }
    }

    /**
     * Loads PON paths from IF-MIB. Some releases only provide ifDescr.
     *
     * @param array $onus
     *
     * @return void
     */
    protected function loadInterfaceNames($onus) {
        $this->intIndex = array();
        $this->legacyPorts = array();
        $this->cardShelves = array();
        if (empty($onus)) {
            return;
        }

        $nameOid = self::OID_IFNAME;
        if (!empty($this->currentSnmpTemplate['misc']['INTERFACENAME'])) {
            $nameOid = $this->currentSnmpTemplate['misc']['INTERFACENAME'];
        } elseif (!empty($this->currentSnmpTemplate['onu_reg']['INTERFACENAME'])) {
            $nameOid = $this->currentSnmpTemplate['onu_reg']['INTERFACENAME'];
        }

        $nameOid = '.' . trim($nameOid, '.');
        $oids = array_unique(array($nameOid, self::OID_IFNAME, self::OID_IFDESCR));
        foreach ($oids as $oid) {
            $this->readInterfaceNames($oid);

            // Do not walk another column when the current one covers all ONUs.
            $complete = true;
            foreach ($onus as $index => $eachOnu) {
                if (!$this->interfaceDecode($index, true)) {
                    $complete = false;
                    break;
                }
            }
            if ($complete) {
                return;
            }
        }
        $this->loadCardShelves();
    }

    /**
     * Accepts ZTE names such as gpon_1/3/1, gpon-olt_1/3/1 and epon_onu-1/2/4:65.
     * Keep OLT paths separate from ONU paths and ignore unrelated interfaces.
     *
     * @param string $name
     *
     * @return string|false
     */
    protected function parseInterfaceName($name) {
        $type = ($this->ponType == 'EPON') ? '(?:10g)?epon' : '(?:xgs?|g)pon';
        $pattern = '~^(?:' . $type . '|xpon)(?:[-_](olt|onu))?[-_ ]?((?:[0-9]+/){1,3}[1-9][0-9]*)(:[1-9][0-9]*)?$~iD';
        if (preg_match($pattern, $name, $match)) {
            $role = strtolower($match[1]);
            if (isset($match[3]) and $role != 'olt') {
                return ($match[2] . $match[3]);
            }
            if (!isset($match[3]) and $role != 'onu') {
                return ($match[2]);
            }
        }
        return (false);
    }

    /**
     * Checks which MIB supplies the ONU identifiers on this OLT.
     *
     * @return bool
     */
    protected function isLegacyGpon() {
        return ($this->ponType == 'GPON' and strpos($this->currentSnmpTemplate['signal']['SNINDEX'], '3902.1012.') !== false);
    }

    /**
     * Decodes the port part of an ifIndex.onuId pair.
     * ZTE-AN-TC-MIB describes physical ports (1) and PON channels (5).
     * ZXGPON-SERVICE-MIB uses a different OLT ID with a reserved low byte.
     *
     * @param int $index
     *
     * @return string|false
     */
    protected function physicalPortDecode($index) {
        $type = $index >> 28;
        $legacy = $this->isLegacyGpon();
        if ($type == 1) {
            if ($legacy) {
                // zxGponMgmtPonOltId (3902.1012): type, shelf, slot, port, zero
                if (($index & 255) != 0) {
                    return (false);
                }
                $shelf = ($index >> 24) & 15;
                $slot = ($index >> 16) & 255;
                $port = ($index >> 8) & 255;
                if (!$shelf and isset($this->cardShelves[$slot])) {
                    $shelf = $this->cardShelves[$slot];
                }
            } else {
                // ifIndex (3902.1082): type, rack, shelf, slot, port
                $shelf = ($index >> 16) & 255;
                $slot = ($index >> 8) & 255;
                $port = $index & 255;
            }
        } elseif ($type == 5 and !$legacy) {
            // A channel also identifies its parent physical PON port.
            $shelf = ($index >> 20) & 15;
            $slot = ($index >> 14) & 63;
            $port = ($index >> 8) & 63;
        } else {
            return (false);
        }

        if ($slot and $port) {
            return ($shelf . '/' . $slot . '/' . $port);
        }
        return (false);
    }

    /**
     * Decodes a single packed ONU index from legacy ZTE EPON and FDB tables.
     * The two 16-bit halves also fit on 32-bit PHP for unsigned SNMP indexes.
     *
     * @param string $index
     * @param bool $namesOnly
     *
     * @return string|false
     */
    protected function packedOnuDecode($index, $namesOnly = false) {
        if (isset($this->intIndex[$index])) {
            $path = $this->intIndex[$index];
            if (strpos($path, ':') !== false) {
                return (strtolower($this->ponType) . '-onu_' . $path);
            }
            return (false);
        }
        if ($index > 4294967295) {
            return (false);
        }
        $high = (int) floor($index / 65536);
        $low = (int) fmod($index, 65536);
        $type = $high >> 12;
        $shelf = ($high >> 8) & 15;
        $slot = ($high >> 3) & 31;
        $port = ($high & 7) + 1;
        $onu = $low >> 8;

        // Legacy 30- and 31-bit keys use a shorter shelf and a four-bit slot.
        // Keep the ETGO (0x3) layout separate so slot 16 is not a shelf bit.
        if ($type == 2) {
            $type = $high >> 10;
            $shelf = ($high >> 7) & 7;
            $slot = ($high >> 3) & 15;
        } elseif ($type >= 4 and $type <= 6) {
            $type = $high >> 11;
            $shelf = ($high >> 7) & 15;
            $slot = ($high >> 3) & 15;
        }

        switch ($type) {
            case 3:
                // ETGO: five slot bits, three zero-based port bits.
                if (($low & 255) != 0) {
                    return (false);
                }
                break;
            case 12:
                // Older packed indexes with a three-bit port number.
                break;
            case 8:
                $offset = isset($this->currentSnmpTemplate['misc']['CARDOFFSET']) ? (int) $this->currentSnmpTemplate['misc']['CARDOFFSET'] : 1;
                $slot += $offset;
                $onu++;
                break;
            case 9:
            case 10:
                if ($high >= 0x8000) {
                    $slot = ($high >> 4) & 15;
                    $port = ($high & 15) + 1;
                }
                if ($type == 10) {
                    $slot++;
                    $onu++;
                } elseif ($high >= 0x8000) {
                    // On the C300 the slot extends into the shelf field.
                    $wideSlot = ($high >> 4) & 255;
                    $oltIndex = 0x10000000 | ($wideSlot << 16) | ($port << 8);
                    $device = isset($this->currentSnmpTemplate['define']['DEVICE']) ? $this->currentSnmpTemplate['define']['DEVICE'] : '';
                    if ($device == 'ZTE 300' or isset($this->snIndex[$oltIndex . '.' . $onu])
                        or !empty($this->legacyPorts[$oltIndex]) or isset($this->cardShelves[$wideSlot])) {
                        $slot = $wideSlot;
                        $shelf = 0;
                    }
                }
                break;
            default:
                return (false);
        }

        if (!$slot or !$onu) {
            return (false);
        }

        // The legacy GPON serial table and the FDB use different indexes.
        $portIndex = (1 << 28) | ($shelf << 24) | ($slot << 16) | ($port << 8);
        if (!empty($this->legacyPorts[$portIndex])) {
            $path = $this->legacyPorts[$portIndex];
        } elseif ($namesOnly) {
            return (false);
        } elseif (!$shelf and isset($this->cardShelves[$slot])) {
            $path = $this->cardShelves[$slot] . '/' . $slot . '/' . $port;
        } elseif ($type == 3 and !$shelf and $this->ponType == 'EPON') {
            // Preserve the two-part port names used by the old EPON collector.
            $path = $slot . '/' . $port;
        } else {
            $path = $shelf . '/' . $slot . '/' . $port;
        }
        return (strtolower($this->ponType) . '-onu_' . $path . ':' . $onu);
    }

    /**
     * Resolves an ONU index to a single Ubilling interface name.
     *
     * @param string $index
     * @param bool $namesOnly
     *
     * @return string|false
     */
    protected function interfaceDecode($index, $namesOnly = false) {
        if (!preg_match('/^([1-9][0-9]{0,9})(?:\.([1-9][0-9]{0,3}))?$/D', $index, $parts) or $parts[1] > 4294967295) {
            return (false);
        }
        $base = $parts[1];
        if (!isset($parts[2])) {
            // Only the old EPON MAC table uses a single packed index.
            if ($this->ponType == 'EPON' and strpos($this->currentSnmpTemplate['signal']['MACINDEX'], '3902.1015.') !== false) {
                return ($this->packedOnuDecode($base, $namesOnly));
            }
            return (false);
        }

        // The second component is an ONU ID, never a byte of ifIndex.
        if ($this->isLegacyGpon()) {
            $path = isset($this->legacyPorts[$base]) ? $this->legacyPorts[$base] : false;
        } else {
            $path = isset($this->intIndex[$base]) ? $this->intIndex[$base] : false;
        }
        if ($path === false and !$namesOnly) {
            $path = $this->physicalPortDecode((int) $base);
        }
        if (!$path or strpos($path, ':') !== false or $parts[2] > 2047) {
            return (false);
        }
        return (strtolower($this->ponType) . '-onu_' . $path . ':' . $parts[2]);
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
        $this->macIndex = array();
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
     * Getting signals => snmp interface id.
     * 
     * @param array $data
     * 
     * @return array
     */
    protected function sigIndexCalc($data) {
        $sigIndexTmp = array();
        if ($this->currentSnmpTemplate['signal']['SIGNALTYPE'] == 'ONURX') {
            $oid = $this->currentSnmpTemplate['signal']['ONURXINDEX'];
        } else {
            $oid = $this->currentSnmpTemplate['signal']['SIGINDEX'];
        }
        if (!empty($data)) {
            if ($this->currentSnmpTemplate['signal']['POLLTYPE'] == 'default') {
                foreach ($data as $ioIndex => $eachVal) {
                    $tmpSig = $this->snmpwalk($oid . $ioIndex);
                    $sigIndex = $this->strRemove($this->currentSnmpTemplate['signal']['SIGVALUE'], $tmpSig[0]);
                    $sigIndex = $this->strRemove($oid, $sigIndex);
                    $explodeSig = explode('=', $sigIndex);
                    $naturalIndex = trim($explodeSig[0]);
                    if (isset($explodeSig[1])) {
                        $naturalSig = trim($explodeSig[1]);
                        $trueIndex = $naturalIndex;
                        if ($this->currentSnmpTemplate['signal']['SIGNALTYPE'] == 'ONURX') {
                            $splitIndex = explode(".", $naturalIndex);
                            $trueIndex = $splitIndex[0] . "." . $splitIndex[1];
                            if ($naturalSig != 65535) {
                                if ($naturalSig <= 30000) {
                                    $naturalSig = $naturalSig * 0.002 - 30;
                                }
                                if ($naturalSig > 30000) {
                                    $naturalSig = ($naturalSig - 65535) * 0.002 - 30;
                                }
                            }
                        }
                        // A walk on a missing EPON instance may return another port's subtree.
                        if ($this->ponType != 'EPON' or (string) $ioIndex === $trueIndex) {
                            $sigIndexTmp[$trueIndex] = $naturalSig;
                        }
                    }
                }
            }
            if ($this->currentSnmpTemplate['signal']['POLLTYPE'] == 'fast') {
                $oid = substr($oid, 0, -1);
                $tmpSig = $this->snmpwalk($oid);
                foreach ($tmpSig as $eachSig) {
                    $sigIndex = $this->strRemove($this->currentSnmpTemplate['signal']['SIGVALUE'], $eachSig);
                    $sigIndex = $this->strRemoveOidWithDot($oid, $sigIndex);
                    $explodeSig = explode('=', $sigIndex);
                    $naturalIndex = trim($explodeSig[0]);
                    if (isset($explodeSig[1])) {
                        $naturalSig = trim($explodeSig[1]);
                        $trueIndex = $naturalIndex;
                        if ($this->currentSnmpTemplate['signal']['SIGNALTYPE'] == 'ONURX') {
                            $splitIndex = explode(".", $naturalIndex);
                            $trueIndex = $splitIndex[0] . "." . $splitIndex[1];
                            if ($naturalSig != 65535) {
                                if ($naturalSig <= 30000) {
                                    $naturalSig = $naturalSig * 0.002 - 30;
                                }
                                if ($naturalSig > 30000) {
                                    $naturalSig = ($naturalSig - 65535) * 0.002 - 30;
                                }
                            }
                        }
                        $sigIndexTmp[$trueIndex] = $naturalSig;
                    }
                }
            }
        }
        unset($this->sigIndex);
        $this->sigIndex = $sigIndexTmp;
    }

    /**
     * Getting FDB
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
     * Preprocessing serial index array with removing unneded substrings.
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
     * Preproccess distances indexes.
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

    //parser functions

    /**
     * Returns a MAC address from the last six decimal OID components.
     *
     * @param array $parts
     *
     * @return string|false
     */
    protected function macPartParse($parts) {
        $octets = array_slice($parts, -6);
        foreach ($octets as $key => $value) {
            if ($value > 255) {
                return (false);
            }
            $octets[$key] = sprintf('%02x', $value);
        }
        return (implode(':', $octets));
    }

    /**
     * Returns the ONU key from a ZTE-AN-MAC-MIB forwarding entry.
     *
     * @param string $portIndex
     * @param string $subIndex
     *
     * @return string|false
     */
    protected function fdbOnuIndex($portIndex, $subIndex) {
        // ZTE-AN-TC-MIB, ZxAnSubIfIndex: type (5), ONU (11), service (16).
        $type = $subIndex >> 27;
        $onu = ($subIndex >> 16) & 2047;
        if ($type >= 1 and $type <= 5 and $onu) {
            // C320 v2 can use the AN forwarding table with legacy serial numbers.
            if ($this->isLegacyGpon()) {
                if (isset($this->intIndex[$portIndex])) {
                    $path = $this->intIndex[$portIndex];
                    $portIndex = $this->legacyPortIndex($path);
                    if (empty($this->legacyPorts[$portIndex]) or $this->legacyPorts[$portIndex] !== $path) {
                        return (false);
                    }
                } elseif (($portIndex >> 16) == 0x1101) {
                    // First AN rack and shelf without IF-MIB.
                    $portIndex = 0x10000000 | (($portIndex & 65535) << 8);
                } else {
                    // An unknown ifIndex may coincide with an unrelated OLT ID.
                    return (false);
                }
            }
            return ($portIndex . '.' . $onu);
        }
        return (false);
    }

    /**
     * Matches forwarding entries to the same ONU indexes used for interfaces.
     *
     * @param array $onus
     * @param array $byInterface
     *
     * @return void
     */
    protected function fdbParse($onus, $byInterface) {
        $result = array();
        $counter = 1;
        $oid = $this->currentSnmpTemplate['misc']['FDBINDEX'];
        $vlanFirst = (strpos($oid, '3902.1082.40.10.2.1.5.') !== false);
        $portFirst = (strpos($oid, '3902.1082.40.10.2.1.2.') !== false);
        foreach ($this->fdbIndex as $eachRow) {
            $line = explode('=', $eachRow, 2);
            $key = trim($line[0]);
            if (!isset($line[1]) or !preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,10})+$/D', $key)) {
                continue;
            }
            $parts = explode('.', $key);
            if ($vlanFirst and isset($parts[2])) {
                // zxAnMacFwdVlanMacEntry: VLAN, ifIndex, subIfIndex, status, MAC
                $index = $this->fdbOnuIndex($parts[1], $parts[2]);
                $vlan = $parts[0];
                if (count($parts) == 10) {
                    // Printable MACs can be returned as STRING instead of Hex-STRING.
                    $mac = $this->macPartParse($parts);
                } else {
                    $mac = trim(str_replace('Hex-STRING:', '', $line[1]));
                    $mac = strtolower(preg_replace('/\s+/', ':', $mac));
                }
            } elseif ($portFirst and count($parts) == 9) {
                // zxAnMacFwdEntry: the template already includes dynamic(1).
                $index = $this->fdbOnuIndex($parts[0], $parts[1]);
                $vlan = $parts[2];
                $mac = $this->macPartParse($parts);
            } elseif (count($parts) == 8) {
                // Legacy rows contain a packed ONU index, VLAN and six MAC octets.
                $index = $parts[0];
                $vlan = $parts[1];
                $mac = $this->macPartParse($parts);
            } else {
                continue;
            }

            if (!$index or $vlan > 4095 or !preg_match('/^[0-9a-f]{2}(:[0-9a-f]{2}){5}$/D', $mac)) {
                continue;
            }
            if (isset($onus[$index])) {
                $identifier = $onus[$index];
            } elseif (strpos($index, '.') === false) {
                $interface = $this->packedOnuDecode($index);
                if (!$interface or !isset($byInterface[$interface])) {
                    continue;
                }
                $identifier = $byInterface[$interface];
            } else {
                continue;
            }
            $result[$identifier][$counter]['mac'] = $mac;
            $result[$identifier][$counter]['vlan'] = $vlan;
            $counter++;
        }
        $this->olt->writeFdb($result);
    }

    /**
     * Stores ZTE interface names, ONU identifiers and forwarding entries.
     *
     * @param array $onus
     *
     * @return void
     */
    protected function pollInterfaces($onus) {
        $interfaces = array();
        $byInterface = array();
        $this->loadInterfaceNames($onus);
        foreach ($onus as $index => $identifier) {
            $interface = $this->interfaceDecode($index);
            if ($interface) {
                $interfaces[$identifier] = $interface;
                $byInterface[$interface] = $identifier;
            }
        }
        $this->olt->writeInterfaces($interfaces);

        // Preserve all registered EPON indexes even if a MAC has no unique port.
        if ($this->ponType == 'EPON') {
            $this->olt->writeOnuCache($this->macIndex);
        } elseif (isset($this->currentSnmpTemplate['onu_reg']['VERSION']) and $this->currentSnmpTemplate['onu_reg']['VERSION'] == 'C6XX') {
            $this->olt->writeOnuCache($onus);
        } else {
            $this->olt->writeOnuCache($byInterface);
        }

        if (!empty($this->currentSnmpTemplate['misc']['FDBINDEX'])) {
            $this->fdbCalc();
            $this->fdbParse($onus, $byInterface);
        }
    }

    /**
     * Stores one signal per resolved EPON ONU.
     *
     * @param array $onus
     *
     * @return void
     */
    protected function signalParseEpon($onus) {
        $result = array();
        foreach ($onus as $index => $mac) {
            if (isset($this->sigIndex[$index])) {
                $signal = $this->sigIndex[$index];
                $result[$mac] = $signal;
                $this->olt->writeSignalHistory($mac, ($signal == 'Offline') ? -9000 : $signal);
            }
        }
        $this->olt->writeSignals($result);
    }

    /**
     * Performs signal preprocessing for sig/sn index arrays and stores it into cache for ZTE OLT
     *
     * @return void
     */
    protected function signalParseGpon() {

        $result = array();
        $curDate = curdatetime();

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
     * Parsing distance for ZTE/Huawei GPON 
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
     * Parses & stores in cache ZTE OLT ONU interfaces
     *
     * @return void
     */
    protected function interfaceParseHuaweiGpon() {
        $result = array();
        $interfaces = array();

        $data = $this->snmpwalk($this->currentSnmpTemplate['misc']['INTERFACENAME']);
        if (!empty($data)) {
            foreach ($data as $io => $value) {
                $split = explode("=", $value);
                $eachOid = trim($this->strRemoveOidWithDot($this->currentSnmpTemplate['misc']['INTERFACENAME'], $split[0]));
                $interfaces[$eachOid] = trim(str_replace('STRING:', '', $split[1]));
            }
        }

        //storing results

        foreach ($this->snIndex as $ioIndex => $eachSn) {
            $ioIndexSplit = explode(".", $ioIndex);
            if (isset($interfaces[$ioIndexSplit[0]])) {
                $result[$eachSn] = $interfaces[$ioIndexSplit[0]] . ':' . $ioIndexSplit[1];
            }
        }
        $this->olt->writeInterfaces($result);
    }

    /**
     * Parses & stores in cache ZTE OLT ONU ID
     *
     * @return void
     */
    protected function onuidParseHuaweiGpon() {
        $snTmp = array();

        foreach ($this->snIndex as $ioIndex => $eachSn) {
            $snTmp[$this->interfaceDecode($ioIndex)] = $eachSn;
        }

        $this->olt->writeOnuCache($snTmp);
    }

    /**
     * Parsing serial numbers;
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
     * Parsing serial number in binary format and coverting it to needed format.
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
     * Parsing serial number in hex format and coverting it to needed format.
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
     * Parses uptime data and saves it into uptime cache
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
     * Parses temperature data and saves it into uptime cache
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

    //Main section

    /**
     * Polling EPON device
     * 
     * @return void
     */
    public function pollEpon() {
        $this->macIndexCalc();
        $this->macIndexEponProcessing();
        $this->sigIndexCalc($this->macIndex);
        $this->signalIndexProcessing();
        $onus = $this->resolveEponMacs();
        $this->signalParseEpon($onus);
        $this->pollInterfaces($onus);

        //getting others system data from OLT
        if (isset($this->currentSnmpTemplate['system'])) {
            //OLT uptime
            if (isset($this->currentSnmpTemplate['system']['UPTIME'])) {
                $this->uptimeParse();
            }
            //OLT temperature
            if (isset($this->currentSnmpTemplate['system']['TEMPERATURE'])) {
                $this->temperatureParse();
            }
        }
    }

    /**
     * Polling GPON device
     * 
     * @return void
     */
    public function pollGpon() {
        $this->snIndexProcess();
        $this->serialNumberParse();
        $this->sigIndexCalc($this->snIndex);
        $this->signalParseGpon();

        if (isset($this->currentSnmpTemplate['signal']['DISTANCE'])) {
            $this->distanceIndexProcess();
            $this->distanceParseGpon();
        }

        $this->pollInterfaces($this->snIndex);

        //getting others system data from OLT
        if (isset($this->currentSnmpTemplate['system'])) {
            //OLT uptime
            if (isset($this->currentSnmpTemplate['system']['UPTIME'])) {
                $this->uptimeParse();
            }
            //OLT temperature
            if (isset($this->currentSnmpTemplate['system']['TEMPERATURE'])) {
                $this->temperatureParse();
            }
        }
    }

    /**
     * Polling Huawei GPON device
     * 
     * @return void
     */
    public function huaweiPollGpon() {
        $this->snIndexProcess();
        $this->serialNumberParse();
        $this->sigIndexCalc($this->snIndex);
        $this->signalParseGpon();

        if (isset($this->currentSnmpTemplate['signal']['DISTANCE'])) {
            $this->distanceIndexProcess();
            $this->distanceParseGpon();
        }

        if (isset($this->currentSnmpTemplate['misc']['INTERFACENAME'])) {
            $this->interfaceParseHuaweiGpon();
            //$this->onuidParseHuaweiGpon();
        }
    }
}
