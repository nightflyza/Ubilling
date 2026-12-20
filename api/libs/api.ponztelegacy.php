<?php

/**
 * Original ZTE EPON and GPON collector
 */
class PonZteLegacy extends PonBase {

    const DESC_PONTYPE = 1;
    const DESC_SHELF = 2;
    const DESC_SLOT = 3;
    const DESC_OLT = 4;
    const DESC_ONU = 5;

    /**
     * Array for checking ports count for EPON cards
     *
     * @var array
     */
    protected $eponCards = array();

    /**
     * Array for checking ports count for GPON cards
     *
     * @var array
     */
    protected $gponCards = array();

    /**
     * Loads the card definitions used by the original ZTE port decoder.
     *
     * @param array $oltParameters
     * @param array $snmpTemplates
     */
    public function __construct($oltParameters, $snmpTemplates) {
        parent::__construct($oltParameters, $snmpTemplates);
        $this->eponCards = OnuRegister::allEponCards();
        $this->gponCards = OnuRegister::allGponCards();
    }

    /**
     * Normalizes EPON MAC addresses.
     *
     * @return void
     */
    protected function macIndexEponProcessing() {
        foreach ($this->macIndex as $devIndex => &$eachmac) {
            $eachmac = str_replace(' ', ':', $eachmac);
            $eachmac = strtolower($eachmac);
        }
    }

    /**
     * Decodes a packed interface index.
     *
     * @param string $binary
     * @param string $uuid optional ONU index
     *
     * @return array
     */
    protected function getDecodeType($binary, $uuid = '') {
        $match = array();
        $match2 = array();
        $dooC6XX = false;
        switch (strlen($binary)) {
            case 29:
                $dooC6XX = true;
                break;
            case 30:
                preg_match("/(\d{4})(\d{3})(\d{4})(\d{3})(\d{8})(\d{8})/", $binary, $match);
                break;
            case 31:
                preg_match("/(\d{4})(\d{4})(\d{4})(\d{3})(\d{8})(\d{8})/", $binary, $match);
                break;
            case 32:
                preg_match("/(\d{4})(\d{4})(\d{5})(\d{3})(\d{8})(\d{8})/", $binary, $match);
                break;
        }
        foreach ($match as &$each) {
            $each = bindec($each);
        }
        if (!empty($match)) {
            $match[self::DESC_OLT] += 1;
            switch ($match[self::DESC_PONTYPE]) {
                case 9:
                    preg_match("/(\d{4})(\d{4})(\d{4})(\d{4})(\d{8})(\d{8})/", $binary, $match2);
                    break;
                case 10:
                    preg_match("/(\d{4})(\d{4})(\d{4})(\d{4})(\d{8})(\d{8})/", $binary, $match2);
                    break;
            }
            if (isset($match2[self::DESC_PONTYPE])) {
                foreach ($match2 as &$each) {
                    $each = bindec($each);
                }
                $match2[self::DESC_OLT] += 1;
                $match = $match2;
            }
        }
        if ($dooC6XX) {
            // | InterfaceType (4 bits) | Rack (4 bits) | Shelf (8 bits) | Slot (8 bits) | Port (8 bits) |
            // ensure 32-bit binary (pad to left)
            $binary = str_pad($binary, 32, '0', STR_PAD_LEFT);
            preg_match("/(\d{4})(\d{4})(\d{8})(\d{8})(\d{8})/", $binary, $match);
            foreach ($match as &$each) {
                $each = bindec($each);
            }
            // delete Rack from array
            array_splice($match, 2, 1);
            $match[self::DESC_PONTYPE] = 3;
            // support "285278465.2" or separate args (285278465, 2)
            if ($uuid and is_string($uuid) and preg_match('/^(\d+)\.(\d+)$/', $uuid, $match2)) {
                $onu = $match2[2];
                $match[self::DESC_ONU] = (int) $onu;
            }
        }
        return ($match);
    }

    /**
     * Decodes a C6xx binary interface index.
     *
     * @param string $binary
     *
     * @return array
     */
    protected function getDecodeTypeC6XX($binary) {
        $match = array();
        switch (strlen($binary)) {
            case 29:
                preg_match("/(\d{4})(\d{9})(\d{8})(\d{8})/", $binary, $match);
                break;
        }
        foreach ($match as &$each) {
            $each = bindec($each);
        }
        return ($match);
    }

    /**
     * Converts binary string to human readable format like epon-olt_1/1/10:16
     *
     * @param array $match
     * @param bool $default
     *
     * @return string
     */
    protected function stdDecodeOutput($match, $default = true) {
        $typeName = array(
            1 => 'type_olt_virtualIfBER',
            3 => 'type-onu',
            8 => 'type-onu',
            9 => 'type-onu',
            10 => 'type-onu',
            12 => 'type-onu'
        );
        //rename interface to epon (or gpon if needed)
        foreach ($typeName as &$name) {
            if ($this->ponType == 'EPON') {
                $name = str_replace('type', 'epon', $name);
            } else {
                $name = str_replace('type', 'gpon', $name);
            }
        }

        if ($default) {
            return ($typeName[$match[self::DESC_PONTYPE]]
                . '_'
                . $match[self::DESC_SHELF]
                . '/'
                . $match[self::DESC_SLOT]
                . '/'
                . $match[self::DESC_OLT]
                . ':'
                . @$match[self::DESC_ONU]
            );
        } else {
            return ($typeName[$match[self::DESC_PONTYPE]]
                . '_'
                . $match[self::DESC_SHELF]
                . '/'
                . $match[self::DESC_SLOT]
                . '/'
                . $match[self::DESC_OLT]
            );
        }
    }

    /**
     * Converts a numeric index to a GPON interface name.
     *
     * @param int $dec
     *
     * @return string
     */
    protected function gponOltInterfaceDecode($dec) {
        $result = '';
        $match = array();
        $binary = decbin((int) $dec);
        if (strlen($binary) == 29) {
            preg_match("/(\d{4})(\d{6})(\d{3})(\d{8})(\d{8})/", $binary, $match);
            foreach ($match as &$each) {
                $each = bindec($each);
            }
            if ($match[self::DESC_ONU] == 0) {
                $result = ($this->ponType == 'EPON' ? 'epon-onu_' : 'gpon-onu_') . $match[self::DESC_SHELF] . '/' . $match[self::DESC_SLOT] . '/' . $match[self::DESC_OLT] . ':';
            } else {
                $result = ($this->ponType == 'EPON' ? 'epon-onu_' : 'gpon-onu_') . $match[self::DESC_SHELF + 1] . '/' . $match[self::DESC_SLOT + 1] . '/' . $match[self::DESC_OLT + 1] . ':';
            }
        }
        return ($result);
    }

    /**
     * Calculation ZTE epon interfaces indexes.
     *
     * @return void
     */
    protected function intIndexCalcEpon() {
        $cards = $this->cardsEponCalc();
        $onu_id_start = 805830912;
        foreach ($cards as $card) {
            $onu_id = $onu_id_start + (524288 * ($card - 1));
            for ($port = 1; $port <= 16; $port++) {
                $tmp_id = $onu_id;
                for ($onu_num = 1; $onu_num <= 64; $onu_num++) {
                    $this->intIndex[$tmp_id] = 'epon-onu_' . $card . "/" . $port . ':' . $onu_num;
                    $tmp_id += 256;
                }
                $onu_id += 65536;
            }
        }
    }

    /**
     * Check out which cards are installed
     *
     * @return array
     */
    protected function cardsEponCalc() {
        $cards = array();
        if (isset($this->currentSnmpTemplate['misc']['ALLCARDS'])) {
            $allCards = $this->snmpwalk($this->currentSnmpTemplate['misc']['ALLCARDS']);
            foreach ($allCards as $io => $value) {
                $split = explode("=", $value);
                if (isset($split[1])) {
                    $oid = $this->strRemoveOidWithDot($this->currentSnmpTemplate['misc']['ALLCARDS'], $split[0]);
                    $oidParts = explode(".", $oid);
                    $cardNumber = end($oidParts);
                    $card = trim(str_replace("STRING:", '', $split[1]));
                    $card = str_replace('"', '', $card);
                    if (isset($this->eponCards[$card])) {
                        $cards[] = $cardNumber;
                    }
                }
            }
        }

        if (empty($cards)) {
            if (isset($this->currentSnmpTemplate['misc']['CARDOFFSET'])) {
                $start = $this->currentSnmpTemplate['misc']['CARDOFFSET'];
            } else {
                $start = 1;
            }
            for ($card = $start; $card <= 20; $card++) {
                $cards[] = $card;
            }
        }
        return ($cards);
    }

    /**
     * Decodes the original ZTE interface index.
     *
     * @param int $uuid
     *
     * @return string
     */
    protected function interfaceDecode($uuid) {
        $binary = decbin((int) $uuid);
        $match = $this->getDecodeType($binary, $uuid);
        if (!empty($match) and isset($match[self::DESC_PONTYPE])) {
            switch ($match[self::DESC_PONTYPE]) {
                case 1:
                    return ($this->stdDecodeOutput($match, false));
                case 3:
                    return ($this->stdDecodeOutput($match));
                case 6:
                    return ($match[self::DESC_SHELF] . '/' . $match[self::DESC_SLOT] . '/');
                case 8:
                    $match[self::DESC_SLOT] += $this->currentSnmpTemplate['misc']['CARDOFFSET'];
                    $match[self::DESC_ONU] += 1;
                    return ($this->stdDecodeOutput($match));
                case 9:
                    // ZTE C300 EPON: slot number is encoded across shelf+slot fields
                    if (isset($this->currentSnmpTemplate['define']['DEVICE']) and $this->currentSnmpTemplate['define']['DEVICE'] == 'ZTE 300') {
                        $match[self::DESC_SLOT] += ($match[self::DESC_SHELF] * 16);
                        $match[self::DESC_SHELF] = 0;
                    }
                    return ($this->stdDecodeOutput($match));
                case 10:
                    $match[self::DESC_SLOT] += 1;
                    $match[self::DESC_ONU] += 1;
                    return ($this->stdDecodeOutput($match));
                case 12:
                    return ($this->stdDecodeOutput($match));
            }
        }
        return (false);
    }

    /**
     * Parses & stores in cache ZTE OLT ONU ID
     *
     * @return void
     */
    protected function onuidParseEpon() {
        $macTmp = array();

        foreach ($this->macIndex as $ioIndex => $eachMac) {
            $eachMac = strtolower($eachMac);
            $eachMac = str_replace(" ", ":", $eachMac);
            $macTmp[$ioIndex] = $eachMac;
        }
        $this->olt->writeOnuCache($macTmp);
    }

    /**
     * Parsing and validating input array. Getting hex from dec values.
     *
     * @param array $decParts
     *
     * @return array
     */
    protected function macPartParse($decParts) {
        $macPart = array();
        if (isset($decParts[1])) {
            for ($i = 2; $i <= 7; $i++) {
                $macPart[] = dechex($decParts[$i]);
            }
            foreach ($macPart as &$eachPart) {
                if (strlen($eachPart) < 2) {
                    $eachPart = '0' . $eachPart;
                }
            }
        }
        return ($macPart);
    }

    /**
     * Parses & stores in cache OLT ONU interfaces
     *
     * @return void
     */
    protected function fdbParseEpon() {
        $counter = 1;
        $fdbTmp = array();
        $macTmp = array();
        $result = array();
        //fdb index preprocessing
        if ((!empty($this->fdbIndex)) and (!empty($this->macIndex))) {
            foreach ($this->fdbIndex as $io => $eachfdb) {
                $line = explode('=', $eachfdb);
                $devOid = trim($line[0]);
                $decParts = explode('.', $devOid);
                if ($this->currentSnmpTemplate['onu_reg']['VERSION'] == 'C6XX') {
                    $fdbTmp += $this->fdbParseC6XX($line, $decParts, $counter);
                    $counter++;
                } else {
                    $devIndex = trim($decParts[0]);
                    $interfaceName = $this->interfaceDecode($devIndex);
                    if ($interfaceName) {
                        if (isset($decParts[1])) {
                            $fdbVlan = trim($decParts[1]);
                            $fdbMac = implode(':', $this->macPartParse($decParts));
                            $fdbTmp[$interfaceName][$counter]['mac'] = $fdbMac;
                            $fdbTmp[$interfaceName][$counter]['vlan'] = $fdbVlan;
                            $counter++;
                        }
                    }
                }
            }
            //mac index preprocessing
            foreach ($this->macIndex as $devIndex => $eachMac) {
                if ($this->interfaceDecode($devIndex)) {
                    $macTmp[$this->interfaceDecode($devIndex)] = $eachMac;
                }
            }

            $realData = array_intersect_key($macTmp, $fdbTmp);

            //storing results
            foreach ($realData as $devId => $eachMac) {
                $result[$macTmp[$devId]] = $fdbTmp[$devId];
            }
        }
        $this->olt->writeFdb($result);
    }

    /**
     * Parses & stores in cache ZTE OLT ONU interfaces
     *
     * @return void
     */
    protected function interfaceParseEpon() {
        $result = array();

        foreach ($this->macIndex as $ioIndex => $eachMac) {
            if (isset($this->intIndex[$ioIndex])) {
                $eachMac = strtolower($eachMac);
                $eachMac = str_replace(" ", ":", $eachMac);
                $interface = $this->intIndex[$ioIndex];
                $result[$eachMac] = $interface;
            } elseif ($this->interfaceDecode($ioIndex)) {
                $eachMac = strtolower($eachMac);
                $eachMac = str_replace(" ", ":", $eachMac);
                $result[$eachMac] = $this->interfaceDecode($ioIndex);
            }
        }
        $this->olt->writeInterfaces($result);
    }

    /**
     * Performs signal preprocessing for sig/mac index arrays and stores it into cache for ZTE OLT
     *
     * @return void
     */
    protected function signalParseEpon() {
        $result = array();
        if ((!empty($this->sigIndex)) and (!empty($this->macIndex))) {
            $this->signalIndexProcessing();
            $this->macIndexEponProcessing();
            $realData = array_intersect_key($this->macIndex, $this->sigIndex);

            foreach ($realData as $devId => $io) {
                $result[$this->macIndex[$devId]] = $this->sigIndex[$devId];
                $tmpSig = $this->sigIndex[$devId];
                if ($this->sigIndex[$devId] == 'Offline') {
                    $tmpSig = -9000;
                }

                $this->olt->writeSignalHistory($this->macIndex[$devId], $tmpSig);
            }
        }
        $this->olt->writeSignals($result);
    }

    /**
     * Parses FDB, VLAN, Interface for ZTE C6XX series
     *
     * @param array $line
     * @param array $decParts
     * @param int $counter
     *
     * @return array
     */
    protected function fdbParseC6XX(array $line, $decParts, $counter = 1) {
        $result = array();
        if (!empty($line) and !empty($decParts)) {
            if (isset($decParts[2]) and trim($decParts[2]) != 0) {
                $vportIndex = trim($decParts[1]);
                $devIndex = trim($decParts[2]);
                $interfaceVport = $this->gponOltInterfaceDecode($vportIndex);
                $interfaceVportDecode = $this->getDecodeTypeC6XX(decbin((int) $devIndex));
                $interfaceName = $interfaceVport . $interfaceVportDecode[2];

                if ($interfaceName) {
                    if (isset($decParts[0])) {
                        $fdbVlan = trim($decParts[0]);
                        $fdbMac = trim(str_replace('Hex-STRING:', '', $line[1]));
                        $fdbMac = strtolower(str_replace(' ', ':', $fdbMac));
                        $result[$interfaceName][$counter]['mac'] = $fdbMac;
                        $result[$interfaceName][$counter]['vlan'] = $fdbVlan;
                    }
                }
            }
        }
        return ($result);
    }

    /**
     * Parses & stores in cache OLT ONU interfaces
     *
     * @return void
     */
    protected function fdbParseGpon() {
        $counter = 1;
        $fdbTmp = array();
        $snTmp = array();
        $result = array();
        //fdb index preprocessing
        if ((!empty($this->fdbIndex)) and (!empty($this->snIndex))) {
            foreach ($this->fdbIndex as $io => $eachfdb) {
                $line = explode('=', $eachfdb);
                $devOid = trim($line[0]);
                $decParts = explode('.', $devOid);
                if ($this->currentSnmpTemplate['onu_reg']['VERSION'] == 'C6XX') {
                    $fdbTmp += $this->fdbParseC6XX($line, $decParts, $counter);
                    $counter++;
                } else {
                    $devIndex = trim($decParts[0]);
                    $interfaceName = $this->interfaceDecode($devIndex);
                    if ($interfaceName) {
                        if (isset($decParts[1])) {
                            $fdbVlan = trim($decParts[1]);
                            $fdbMac = implode(':', $this->macPartParse($decParts));
                            $fdbTmp[$interfaceName][$counter]['mac'] = $fdbMac;
                            $fdbTmp[$interfaceName][$counter]['vlan'] = $fdbVlan;
                            $counter++;
                        }
                    }
                }
            }
            //mac index preprocessing
            foreach ($this->snIndex as $devIndex => $eachSn) {
                $devIndexParts = explode(".", $devIndex);
                $onuNumber = $devIndexParts[1];
                $interfaceName = $this->gponOltInterfaceDecode($devIndexParts[0]) . $onuNumber;
                if ($interfaceName) {
                    $snTmp[$interfaceName] = $eachSn;
                }
            }

            $realData = array_intersect_key($snTmp, $fdbTmp);

            //storing results
            foreach ($realData as $devId => $eachSn) {
                $result[$snTmp[$devId]] = $fdbTmp[$devId];
            }
        }
        $this->olt->writeFdb($result);
    }

    /**
     * Parses & stores in cache ZTE OLT ONU interfaces
     *
     * @return void
     */
    protected function interfaceParseGpon() {
        $result = array();

        //storing results

        foreach ($this->snIndex as $ioIndex => $eachSn) {
            $ioIndexSplit = explode(".", $ioIndex);
            $result[$eachSn] = $this->gponOltInterfaceDecode($ioIndexSplit[0]) . $ioIndexSplit[1];
        }
        $this->olt->writeInterfaces($result);
    }

    /**
     * Parses & stores in cache ZTE OLT ONU ID
     *
     * @return void
     */
    protected function onuidParseGpon() {
        $snTmp = array();
        if ($this->currentSnmpTemplate['onu_reg']['VERSION'] == 'C6XX') {
            $snTmp = $this->snIndex;
        } else {
            foreach ($this->snIndex as $ioIndex => $eachSn) {
                $snTmp[$this->interfaceDecode($ioIndex)] = $eachSn;
            }
        }
        $this->olt->writeOnuCache($snTmp);
    }

    /**
     * Preserve the original empty uptime entry for unsupported OIDs.
     *
     * @return void
     */
    protected function uptimeParse() {
        $uptimeIndexOid = $this->currentSnmpTemplate['system']['UPTIME'];
        $uptimeRaw = $this->snmp->walk($this->oltFullAddress, $this->oltCommunity, $uptimeIndexOid, PONizer::SNMPCACHE);
        if (!empty($this->oltid) and !empty($uptimeRaw)) {
            $uptimeRaw = explode(')', $uptimeRaw);
            $uptimeRaw = isset($uptimeRaw[1]) ? trim($uptimeRaw[1]) : '';
            $this->olt->writeUptime($uptimeRaw);
        }
    }

    /**
     * Polling EPON device
     *
     * @return void
     */
    public function pollEpon() {
        $this->macIndexCalc();
        $this->sigIndexCalc($this->macIndex);

        $this->signalParseEpon();

        if (isset($this->currentSnmpTemplate['misc'])) {
            if (isset($this->currentSnmpTemplate['misc']['CARDOFFSET'])) {
                $this->intIndexCalcEpon();
                $this->fdbCalc();
                $this->fdbParseEpon();
                $this->interfaceParseEpon();
                $this->onuidParseEpon();
            }
        }

        $this->pollSystem();
    }

    /**
     * Polling GPON device
     *
     * @return void
     */
    public function pollGpon() {
        $this->pollGponSignals();

        if (isset($this->currentSnmpTemplate['misc'])) {
            if (isset($this->currentSnmpTemplate['misc']['CARDOFFSET'])) {
                $this->fdbCalc();
                $this->fdbParseGpon();
                $this->interfaceParseGpon();
                $this->onuidParseGpon();
            }
        }

        $this->pollSystem();
    }
}
