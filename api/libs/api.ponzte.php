<?php

/**
 * Optional ZTE PON collector with IF-MIB port discovery.
 *
 * [signal] ONUINDEXMODE describes SNINDEX or MACINDEX keys.
 * Use ifindex for ifIndex.onu, olt for OLT-ID.onu or packed for one EPON key.
 * [misc] FDBMODE describes FDBINDEX keys independently of the ONU table.
 * ZTE-AN-MAC-MIB uses vlan_first or port_first. Older tables use packed.
 */
class PonZte extends PonBase {

    // IF-MIB (RFC 2863)
    const OID_IFNAME = '.1.3.6.1.2.1.31.1.1.1.1';
    const OID_IFDESCR = '.1.3.6.1.2.1.2.2.1.2';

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
     * @var PonZteProfile|null
     */
    protected $profile = null;

    /**
     * Leave both dependencies untouched unless this OLT is selected.
     *
     * @param array $oltParameters
     * @param array $snmpTemplates
     */
    public function __construct($oltParameters, $snmpTemplates) {
        parent::__construct($oltParameters, $snmpTemplates);
        $mode = PONZteHal::getProfileMode($this->oltid);
        if ($mode) {
            $this->profile = new PonZteProfile($this->oltid, $mode, $this->currentSnmpTemplate);
            $this->snmp = new PonZteProfileProxy($this->snmp, $this->profile);
            $this->olt = new PonZteProfileProxy($this->olt, $this->profile);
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
        if (empty($this->currentSnmpTemplate['misc']['ALLCARDS']) or $this->getOnuIndexMode() == 'ifindex') {
            return;
        }
        $oid = rtrim($this->currentSnmpTemplate['misc']['ALLCARDS'], '.');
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
        $type = ($this->ponType == 'EPON') ? '(?:10g)?epon' : '(?:xgs?-?|g)pon';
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
     * Returns the key format of the SNINDEX or MACINDEX table.
     * Older templates only specify the OLT family and PON type.
     *
     * @return string
     */
    protected function getOnuIndexMode() {
        if (!empty($this->currentSnmpTemplate['signal']['ONUINDEXMODE'])) {
            return ($this->currentSnmpTemplate['signal']['ONUINDEXMODE']);
        }
        if (isset($this->currentSnmpTemplate['onu_reg']['VERSION']) and $this->currentSnmpTemplate['onu_reg']['VERSION'] == 'C6XX') {
            return ('ifindex');
        }
        return ($this->ponType == 'EPON' ? 'packed' : 'olt');
    }

    /**
     * Checks for the legacy GPON OLT ID followed by the ONU number.
     *
     * @return bool
     */
    protected function isLegacyGpon() {
        return ($this->ponType == 'GPON' and $this->getOnuIndexMode() == 'olt');
    }

    /**
     * Converts a ZTE-AN-TC-MIB PON channel (type 5) to its physical port (type 1).
     * The original channel index stays in the ONU cache and forwarding table.
     *
     * @param int $index
     *
     * @return int
     */
    protected function channelPortIndex($index) {
        $rack = ($index >> 24) & 15;
        $shelf = ($index >> 20) & 15;
        $slot = ($index >> 14) & 63;
        $port = ($index >> 8) & 63;
        return (0x10000000 | ($rack << 24) | ($shelf << 16) | ($slot << 8) | $port);
    }

    /**
     * Decodes the port part of an ifIndex.onuId pair.
     * ZXGPON-SERVICE-MIB uses a different OLT ID with a reserved low byte.
     *
     * @param int $index
     *
     * @return string|false
     */
    protected function physicalPortDecode($index) {
        $type = $index >> 28;
        if ($type != 1) {
            return (false);
        }
        if ($this->isLegacyGpon()) {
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
                    if (in_array($device, array('ZTE 300', 'ZTE 300 EPON v2')) or isset($this->snIndex[$oltIndex . '.' . $onu])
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
            if ($this->ponType == 'EPON' and $this->getOnuIndexMode() == 'packed') {
                return ($this->packedOnuDecode($base, $namesOnly));
            }
            return (false);
        }

        // The second component is an ONU ID, never a byte of ifIndex.
        if ($this->isLegacyGpon()) {
            $path = isset($this->legacyPorts[$base]) ? $this->legacyPorts[$base] : false;
        } else {
            // Combo boards may only advertise the parent port in IF-MIB.
            if (!isset($this->intIndex[$base]) and ($base >> 28) == 5) {
                $base = $this->channelPortIndex($base);
            }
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
     * Maps a ZTE-AN ifIndex to the port index used by the serial number table.
     * C320 IF-MIB and ZXGPON-SERVICE-MIB can reuse the same number for different ports.
     *
     * @param string $portIndex
     *
     * @return int|string|false
     */
    protected function onuPortIndex($portIndex) {
        if (!$this->isLegacyGpon()) {
            return ($portIndex);
        }
        if (isset($this->intIndex[$portIndex])) {
            $path = $this->intIndex[$portIndex];
            $index = $this->legacyPortIndex($path);
            if (!empty($this->legacyPorts[$index]) and $this->legacyPorts[$index] === $path) {
                return ($index);
            }
        } elseif (($portIndex >> 16) == 0x1101) {
            // First AN rack and shelf without IF-MIB.
            $index = 0x10000000 | (($portIndex & 65535) << 8);
            $path = '1/' . (($portIndex >> 8) & 255) . '/' . ($portIndex & 255);
            if (!isset($this->legacyPorts[$index]) or $this->legacyPorts[$index] === $path) {
                return ($index);
            }
        }
        return (false);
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
            $portIndex = $this->onuPortIndex($portIndex);
            if ($portIndex !== false) {
                return ($portIndex . '.' . $onu);
            }
        }
        return (false);
    }

    /**
     * C3xx EPON V2 uses a different ifIndex in the AN table. Add the AN
     * number for each unique physical PON path before matching ONU IDs.
     * Keep explicit IF-MIB names and skip ambiguous slots across shelves.
     *
     * @return void
     */
    protected function indexEponFdbPorts() {
        foreach ($this->legacyPorts as $path) {
            if (!$path or !preg_match('~^(?:([0-9]{1,2})/)?([0-9]{1,3})/([0-9]{1,3})/([0-9]{1,3})$~D', $path, $parts)) {
                continue;
            }
            // C300/C320 omit rack 1 in names such as epon_1/12/1.
            $rack = ($parts[1] === '') ? 1 : (int) $parts[1];
            if ($rack > 15 or $parts[2] > 255 or $parts[3] > 255 or $parts[4] > 255) {
                continue;
            }
            $index = 0x10000000 | ($rack << 24) | ($parts[2] << 16) | ($parts[3] << 8) | $parts[4];
            if (!isset($this->intIndex[$index])) {
                $this->intIndex[$index] = $path;
            }
        }
    }

    /**
     * Matches forwarding entries to the same ONU indexes used for interfaces.
     *
     * @param array $onus
     * @param array $byInterface
     * @param string $oid
     * @param string $mode
     *
     * @return array
     */
    protected function fdbParse($onus, $byInterface, $oid, $mode) {
        $result = array();
        $counter = 1;
        $oid = rtrim($oid, '.');
        $prefix = ltrim($oid, '.') . '.';
        foreach ($this->snmpwalk($oid) as $eachRow) {
            $line = explode('=', $eachRow, 2);
            $key = ltrim(trim($line[0]), '.');
            if (strpos($key, $prefix) !== 0) {
                continue;
            }
            $key = substr($key, strlen($prefix));
            if (!isset($line[1]) or !preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,10})+$/D', $key)) {
                continue;
            }
            $parts = explode('.', $key);
            $size = count($parts);
            // Older templates omit FDBMODE. Their table keys have different lengths.
            if (($mode == 'vlan_first' or $mode == 'auto') and ($size == 10 or $size == 3 or $size == 4)) {
                // zxAnMacFwdVlanMacEntry: VLAN, ifIndex, subIfIndex, status, MAC
                $index = $this->fdbOnuIndex($parts[1], $parts[2]);
                $vlan = $parts[0];
                if ($size == 10) {
                    // Printable MACs can be returned as STRING instead of Hex-STRING.
                    $mac = $this->macPartParse($parts);
                } else {
                    $mac = trim(str_replace('Hex-STRING:', '', $line[1]));
                    $mac = strtolower(preg_replace('/\s+/', ':', $mac));
                }
            } elseif (($mode == 'port_first' or $mode == 'auto') and $size == 9) {
                // zxAnMacFwdEntry: the template already includes dynamic(1).
                $index = $this->fdbOnuIndex($parts[0], $parts[1]);
                $vlan = $parts[2];
                $mac = $this->macPartParse($parts);
            } elseif (($mode == 'packed' or $mode == 'auto') and $size == 8) {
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
            } else {
                if (strpos($index, '.') === false) {
                    $interface = $this->packedOnuDecode($index);
                } elseif ($this->getOnuIndexMode() == 'packed') {
                    // AN uses ifIndex.onu, while MACINDEX packs the ONU in one number.
                    // Require a known PON port so uplinks cannot match by bit layout.
                    $interface = $this->interfaceDecode($index, true);
                } else {
                    continue;
                }
                if (!$interface or empty($byInterface[$interface])) {
                    continue;
                }
                $identifier = $byInterface[$interface];
            }
            $result[$identifier][$counter]['mac'] = $mac;
            $result[$identifier][$counter]['vlan'] = $vlan;
            $counter++;
        }
        if ($this->profile) {
            $this->profile->matchedOid($oid, $counter - 1);
        }
        return ($result);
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
                // Do not assign learned MACs to an ambiguous ONU path.
                $byInterface[$interface] = isset($byInterface[$interface]) ? false : $identifier;
            }
        }
        $this->olt->writeInterfaces($interfaces);

        // Preserve all registered EPON indexes even if a MAC has no unique port.
        if ($this->ponType == 'EPON') {
            $this->olt->writeOnuCache($this->macIndex);
        } elseif ($this->getOnuIndexMode() == 'ifindex') {
            $this->olt->writeOnuCache($onus);
        } else {
            $this->olt->writeOnuCache($byInterface);
        }

        if (!empty($this->currentSnmpTemplate['misc']['FDBINDEX'])) {
            $misc = $this->currentSnmpTemplate['misc'];
            $mode = isset($misc['FDBMODE']) ? $misc['FDBMODE'] : 'auto';
            if ($mode != 'packed' and $this->getOnuIndexMode() == 'packed') {
                $this->indexEponFdbPorts();
            }
            $this->olt->writeFdb($this->fdbParse($onus, $byInterface, $misc['FDBINDEX'], $mode));
        }
    }

    /**
     * Legacy OLTs return a DisplayString. ZTE-AN-GPON-SERVICE-MIB uses
     * SNMPv2-TC DateAndTime (RFC 2579). Keep the OLT's local wall time
     * to second precision, just as for the text column.
     *
     * @param string $value
     * @param string $format
     *
     * @return string
     */
    protected function parseDeregTime($value, $format) {
        $hex = (stripos($value, 'Hex-STRING:') === 0 or $format == 'Hex-STRING:');
        $value = trim(preg_replace('/^(?:Hex-)?STRING:\s*/i', '', $value), '" ');
        if (preg_match('~^(\d{4})[-/](\d\d)[-/](\d\d) ([01]\d|2[0-3]):[0-5]\d:[0-5]\d$~D', $value, $date)
            and checkdate($date[2], $date[3], $date[1])) {
            return (str_replace('/', '-', $value));
        }
        if (!$hex or !preg_match('/^[0-9a-f]{2}(?:\s+[0-9a-f]{2})+$/iD', $value)) {
            return ('');
        }
        $bytes = array_map('hexdec', preg_split('/\s+/', $value));
        $length = count($bytes);
        if ($length != 8 and $length != 11) {
            return ('');
        }
        $year = ($bytes[0] << 8) + $bytes[1];
        if ($year > 9999 or !checkdate($bytes[2], $bytes[3], $year)
            or $bytes[4] > 23 or $bytes[5] > 59 or $bytes[6] > 60 or $bytes[7] > 9) {
            return ('');
        }
        // Optional UTC offset consists of a sign, hours and minutes.
        if ($length == 11 and (!in_array($bytes[8], array(ord('+'), ord('-'))) or $bytes[9] > 13 or $bytes[10] > 59)) {
            return ('');
        }
        return (sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $bytes[2], $bytes[3], $bytes[4], $bytes[5], $bytes[6]));
    }

    /**
     * Reads one optional SNMP column per OLT. Accept only exact
     * ONU keys from this poll, including the full ifIndex.onuId on C6xx.
     *
     * @param string $section
     * @param string $option
     * @param array $onus
     *
     * @return array
     */
    protected function readOnuColumn($section, $option, $onus) {
        $result = array();
        if (empty($onus) or empty($this->currentSnmpTemplate[$section][$option])) {
            return ($result);
        }
        $oid = rtrim($this->currentSnmpTemplate[$section][$option], '.');
        $pattern = '/^\.?' . preg_quote(ltrim($oid, '.'), '/') . '\.(\d+(?:\.\d+)?)\s*=\s*(.+)$/D';
        $ifIndex = ($option == 'DEREGREASONIFINDEX' or $option == 'LASTDEREGTIMEIFINDEX');
        $timeColumn = ($option == 'LASTDEREGTIME' or $option == 'LASTDEREGTIMEIFINDEX');
        $format = isset($this->currentSnmpTemplate[$section][$option . 'VAL']) ? $this->currentSnmpTemplate[$section][$option . 'VAL'] : '';
        foreach ($this->snmpwalk($oid) as $eachRow) {
            if (!preg_match($pattern, trim($eachRow), $match)) {
                continue;
            }
            $index = $match[1];
            if ($ifIndex) {
                $parts = explode('.', $index);
                $port = $this->onuPortIndex($parts[0]);
                if ($port === false or !isset($parts[1])) {
                    continue;
                }
                $index = $port . '.' . $parts[1];
            }
            if (!isset($onus[$index])) {
                continue;
            }
            if ($timeColumn) {
                $time = $this->parseDeregTime($match[2], $format);
                if ($time != '') {
                    $result[$index] = $time;
                }
                continue;
            }
            $value = trim(preg_replace('/^(?:INTEGER|Gauge32|Unsigned32|STRING):\s*/i', '', $match[2]), '" ');
            if (preg_match('/^(?:[A-Za-z][A-Za-z0-9_-]*\((\d{1,5})\)|(\d{1,5}))$/D', $value, $number)) {
                $value = (int) (isset($number[2]) ? $number[2] : $number[1]);
                if ($value < 65535) {
                    $result[$index] = $value;
                }
            }
        }
        if ($this->profile) {
            $this->profile->matchedOid($oid, count($result));
        }
        return ($result);
    }

    /**
     * Stores EPON distances in metres. The template must specify the units.
     * dot3MpcpRoundTripTime uses 16 ns quanta and saturates at 65535.
     *
     * @param array $onus
     *
     * @return void
     */
    protected function pollEponDistances($onus) {
        $signal = $this->currentSnmpTemplate['signal'];
        if (empty($signal['DISTANCE']) or empty($signal['DISTUNIT'])) {
            return;
        }
        if ($signal['DISTUNIT'] != 'm' and $signal['DISTUNIT'] != 'tq16') {
            return;
        }
        $distances = array();
        foreach ($this->readOnuColumn('signal', 'DISTANCE', $onus) as $index => $value) {
            if (!$value) {
                continue;
            }
            if ($signal['DISTUNIT'] == 'tq16') {
                // Approximate one-way length at 200,000,000 m/s in fibre.
                $value = (int) round($value * 1.6);
            }
            $distances[$onus[$index]] = $value;
        }
        $this->olt->writeDistances($distances);
    }

    /**
     * Current EPON state can qualify an unavailable reading, never a measured signal.
     *
     * @param array $onus
     *
     * @return void
     */
    protected function pollEponStatus($onus) {
        foreach ($this->readOnuColumn('misc', 'EPONSTATUS', $onus) as $index => $state) {
            // onuMgmtOnlineStatus: poweroff(1), offline(2), online(3).
            if (($state == 1 or $state == 2) and (!isset($this->sigIndex[$index]) or !is_numeric($this->sigIndex[$index]))) {
                $this->sigIndex[$index] = 'Offline';
            }
        }
    }

    /**
     * LastOfflineReason and the current ONU phase have different enumerations.
     * Keep the Ubilling labels for link and power failures.
     *
     * @param int $code
     * @param bool $anTable
     *
     * @return string
     */
    protected function deregReason($code, $anTable = false) {
        if (!$code) {
            return ('');
        }
        if ($this->ponType == 'GPON') {
            // zxAnGponSrvOnuLastOfflineReason and the extended C3xx state table.
            static $gpon = array(
                1 => 'Unknown', 2 => 'LOS', 3 => 'LOSi', 4 => 'LOFi', 5 => 'SFi', 6 => 'LOAi', 7 => 'LOAMi',
                8 => 'Authentication failed', 9 => 'Power off', 10 => 'Deactivated', 11 => 'Deactivation failed',
                12 => 'Reboot', 13 => 'Shutdown'
            );
            static $anGpon = array(
                // ZTE-AN-GPON-SERVICE-MIB, C6xx V1.2.2
                14 => 'Unauthorized', 15 => 'SN disabled', 16 => 'Rogue Dying Gasp',
                17 => 'Excessive PLOAM packets', 18 => 'Excessive OMCI packets', 19 => 'OLT troubleshooting',
                20 => 'ONU troubleshooting', 21 => 'Abnormal ONU RX power',
                // Additional values in later revisions of the same object.
                22 => 'Administratively disabled', 23 => 'Factory reset', 24 => 'ONU hard reset',
                25 => 'ONU soft reset', 26 => 'OLT PON MAC reset', 27 => 'Authentication information changed',
                28 => 'Invalid license'
            );
            $labels = ($anTable and isset($anGpon[$code])) ? $anGpon : $gpon;
        } else {
            // ZTE-AN-EPON-SERVICE-PRIVATE-MIB::zxAnEponOnuLastOfflineReason
            static $epon = array(1 => 'Unknown', 14 => 'ONU bugsell', 21 => 'Wire down', 22 => 'Power off', 23 => 'Timestamp drift');
            static $anEpon = array(
                24 => 'Abnormal ONU RX power', 25 => 'Rogue Dying Gasp',
                26 => 'Excessive MPCP packets', 27 => 'Excessive OAM packets'
            );
            $labels = ($anTable and isset($anEpon[$code])) ? $anEpon : $epon;
        }
        return (isset($labels[$code]) ? $labels[$code] : 'Unknown (' . $code . ')');
    }

    /**
     * Cache the last event per MAC or serial, independently of the current signal.
     * Some C320 releases lack all or part of the native reason column.
     * Always take the reason and time of an event from the same table.
     *
     * @param array $onus
     *
     * @return void
     */
    protected function pollDereg($onus) {
        $misc = isset($this->currentSnmpTemplate['misc']) ? $this->currentSnmpTemplate['misc'] : array();
        if (empty($misc['DEREGREASON']) and empty($misc['LASTDEREGTIME']) and empty($misc['DEREGREASONIFINDEX'])) {
            return;
        }
        $reasons = $this->readOnuColumn('misc', 'DEREGREASON', $onus);
        $times = $this->readOnuColumn('misc', 'LASTDEREGTIME', $onus);
        $anTable = ($this->getOnuIndexMode() == 'ifindex');
        $alternate = array();
        if (!empty($misc['DEREGREASONIFINDEX'])) {
            $missing = array_filter($reasons) ? array_diff_key($onus, $reasons) : $onus;
            $alternate = array_filter($this->readOnuColumn('misc', 'DEREGREASONIFINDEX', $missing));
            if ($alternate) {
                $reasons = $alternate + $reasons;
                $times = array_diff_key($times, $alternate);
                $times += $this->readOnuColumn('misc', 'LASTDEREGTIMEIFINDEX', $alternate);
            }
        }
        $result = array();
        if ($this->ponType == 'GPON') {
            // Serial numbers must also match when the signal walk returned no rows.
            $onus = array_map('strtoupper', $onus);
        }
        $counts = array_count_values($onus);
        foreach ($onus as $index => $identifier) {
            if (empty($identifier) or $counts[$identifier] != 1) {
                continue;
            }
            $event = '';
            if (isset($reasons[$index])) {
                $event = $this->deregReason($reasons[$index], ($anTable or isset($alternate[$index])));
            }
            if (isset($times[$index])) {
                $event = trim($event . ' ' . $times[$index]);
            }
            if ($event != '') {
                $result[$identifier] = $event;
            }
        }
        $this->olt->writeDeregs($result);
    }

    /**
     * Stores one signal per resolved EPON ONU.
     *
     * @param array $onus
     *
     * @return void
     */
    protected function writeEponSignals($onus) {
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
     * Polling EPON device
     *
     * @return void
     */
    public function pollEpon() {
        if ($this->profile) {
            $this->profile->start();
        }
        $this->macIndex = array();
        $this->macIndexCalc();
        $this->macIndexEponProcessing();
        $this->sigIndexCalc($this->macIndex, true);
        $this->signalIndexProcessing();
        $onus = $this->resolveEponMacs();
        $this->pollEponStatus($onus);
        $this->pollDereg($onus);
        $this->pollEponDistances($onus);
        $this->writeEponSignals($onus);
        $this->pollInterfaces($onus);

        $this->pollSystem();
        if ($this->profile) {
            $this->profile->finish();
        }
    }

    /**
     * Polling GPON device
     *
     * @return void
     */
    public function pollGpon() {
        if ($this->profile) {
            $this->profile->start();
        }
        $this->pollGponSignals();

        $this->pollInterfaces($this->snIndex);
        $this->pollDereg($this->snIndex);

        $this->pollSystem();
        if ($this->profile) {
            $this->profile->finish();
        }
    }
}
