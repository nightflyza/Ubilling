<?php

/**
 * OLT C-Data FD1608S-B1 (GPON) hardware abstraction layer
 */
class PONCdata16 extends PONProto {

    /**
     * C-Data FD1608S-B1 devices polling
     *
     * @return void
     */
    public function collect() {
        $oltModelId = $this->oltParameters['MODELID'];
        $oltid = $this->oltParameters['ID'];
        $oltIp = $this->oltParameters['IP'];
        $oltCommunity = $this->oltParameters['COMMUNITY'];
        $oltNoFDBQ = $this->oltParameters['NOFDB'];
        $oltIPPORT = $oltIp . ':' . self::SNMPPORT;
        $signalPollType = (empty($this->snmpTemplates[$oltModelId]['signal']['SIGNAL_POLL_TYPE'])
                          ? 'bulk' : $this->snmpTemplates[$oltModelId]['signal']['SIGNAL_POLL_TYPE']);
        $ponPrefixAdd = (empty($this->snmpTemplates[$oltModelId]['misc']['INTERFACEADDPONPREFIX'])
                        ? '' : $this->snmpTemplates[$oltModelId]['misc']['INTERFACEADDPONPREFIX']);
        $this->onuSerialCaseMode = (isset($this->snmpTemplates[$oltModelId]['onu']['SERIAL_CASE_MODE'])
                        ? $this->snmpTemplates[$oltModelId]['onu']['SERIAL_CASE_MODE'] : 0);

        $macIndex = array();
        $sigIndex = array();
        $distIndex = array();
        $ifaceIndex = array();
        $lastDeregIndex = array();

        // getting MAC / serial index
        $macIndex = $this->walkCleared($oltIPPORT, $oltCommunity,
                                       $this->snmpTemplates[$oltModelId]['signal']['MACINDEX'],
                                       '',
                                       '', self::SNMPCACHE);
        $macIndex = $this->macIndexNormalizeCdata16($macIndex);

        $macIndexProcessed = $this->macParseCdata16($macIndex);

        if ($signalPollType == 'bulk') {
            // FD1608S-B1 SIGINDEX suffix is plastic.0.0 - keep full key, parser uses plastic only
            $sigIndex = $this->walkCleared($oltIPPORT, $oltCommunity,
                                           $this->snmpTemplates[$oltModelId]['signal']['SIGINDEX'],
                                           '',
                                           '', self::SNMPCACHE);
        } else {
            if ($signalPollType == 'single') {
                if (!empty($macIndexProcessed)) {
                    foreach ($macIndexProcessed as $eachDevIdx => $eachMAC) {
                        $tmpSNMPRaw = $this->walkCleared($oltIPPORT, $oltCommunity,
                                                         $this->snmpTemplates[$oltModelId]['signal']['SIGINDEX'] . '.' . $eachDevIdx,
                                                         '',
                                                         '', self::SNMPCACHE);

                        if (!empty($tmpSNMPRaw[0]) and !ispos($tmpSNMPRaw[0], 'No Such Instance currently exists at this OID')) {
                            $sigIndex[] = $eachDevIdx . $tmpSNMPRaw[0];
                        }
                    }
                }
            }
        }

        $this->signalParseCdata16($oltid, $sigIndex, $macIndexProcessed, $this->snmpTemplates[$oltModelId]['signal']);

        if (isset($this->snmpTemplates[$oltModelId]['misc'])) {
            if (isset($this->snmpTemplates[$oltModelId]['misc']['DISTINDEX'])) {
                if (!empty($this->snmpTemplates[$oltModelId]['misc']['DISTINDEX'])) {
                    $distIndex = $this->walkCleared($oltIPPORT, $oltCommunity,
                                                    $this->snmpTemplates[$oltModelId]['misc']['DISTINDEX'],
                                                    '',
                                                    '', self::SNMPCACHE);

                    if (isset($this->snmpTemplates[$oltModelId]['misc']['INTERFACEINDEX'])
                        and !empty($this->snmpTemplates[$oltModelId]['misc']['INTERFACEINDEX'])) {
                        $ifaceIndex = $this->walkCleared($oltIPPORT, $oltCommunity,
                                                         $this->snmpTemplates[$oltModelId]['misc']['INTERFACEINDEX'],
                                                         '',
                                                         '"', self::SNMPCACHE);
                    }

                    $this->distanceParse($oltid, $distIndex, $macIndex);
                    $this->interfaceParseCdata16($oltid, $ifaceIndex, $macIndexProcessed, $ponPrefixAdd);
                }
            }

            if (isset($this->snmpTemplates[$oltModelId]['misc']['DEREGREASON'])) {
                if (!empty($this->snmpTemplates[$oltModelId]['misc']['DEREGREASON'])) {
                    $lastDeregIndex = $this->walkCleared($oltIPPORT, $oltCommunity,
                                                         $this->snmpTemplates[$oltModelId]['misc']['DEREGREASON'],
                                                         '',
                                                         '"', self::SNMPCACHE);
                    $deregLegacyRender = (!empty($this->snmpTemplates[$oltModelId]['misc']['DEREGREASON_LEGACY_RENDER'])) ? true : false;
                    $this->lastDeregParseCdata16($oltid, $lastDeregIndex, $macIndexProcessed, $deregLegacyRender);
                }
            }
        }

        if (!$oltNoFDBQ) {
            if (isset($this->snmpTemplates[$oltModelId]['misc']['FDBMACINDEX'])
                and !empty($this->snmpTemplates[$oltModelId]['misc']['FDBMACINDEX'])) {
                $fdbMACIndex = $this->walkCleared($oltIPPORT, $oltCommunity,
                                                  $this->snmpTemplates[$oltModelId]['misc']['FDBMACINDEX'],
                                                  '',
                                                  '', self::SNMPCACHE);
                $this->fdbParseCdata16($fdbMACIndex, $macIndexProcessed);
            }
        }

        if (isset($this->snmpTemplates[$oltModelId]['misc']['UNIOPERSTATUS'])
            and !empty($this->snmpTemplates[$oltModelId]['misc']['UNIOPERSTATUS'])) {
            $uniOperStatusIndex = $this->walkCleared($oltIPPORT, $oltCommunity,
                                                     $this->snmpTemplates[$oltModelId]['misc']['UNIOPERSTATUS'],
                                                     '',
                                                     array($this->snmpTemplates[$oltModelId]['misc']['UNIOPERSTATUSVALUE'], '"'),
                                                     self::SNMPCACHE);

            $this->uniParseCdata16($uniOperStatusIndex, $macIndexProcessed);
        }

        // system uptime / temperature
        if (isset($this->snmpTemplates[$oltModelId]['system'])) {
            if (isset($this->snmpTemplates[$oltModelId]['system']['UPTIME'])) {
                $uptimeIndexOid = $this->snmpTemplates[$oltModelId]['system']['UPTIME'];
                $oltSystemUptimeRaw = $this->snmp->walk($oltIp . ':' . self::SNMPPORT, $oltCommunity, $uptimeIndexOid, self::SNMPCACHE);
                $this->uptimeParse($oltid, $oltSystemUptimeRaw);
            }

            if (isset($this->snmpTemplates[$oltModelId]['system']['TEMPERATURE'])) {
                $temperatureIndexOid = $this->snmpTemplates[$oltModelId]['system']['TEMPERATURE'];
                $oltTemperatureRaw = $this->snmp->walk($oltIp . ':' . self::SNMPPORT, $oltCommunity, $temperatureIndexOid, self::SNMPCACHE);
                $this->temperatureParse($oltid, $oltTemperatureRaw);
            }
        }
    }

    /**
     * Rewrites MACINDEX rows so printable SNMP STRING serials become colon-hex.
     * Needed both for macParse and for parent distanceParse(), which reads raw MAC rows.
     *
     * @param array $macIndex
     *
     * @return array
     */
    protected function macIndexNormalizeCdata16($macIndex) {
        $result = array();

        if (!empty($macIndex)) {
            foreach ($macIndex as $io => $eachmac) {
                $line = explode('=', $eachmac);

                if (empty($line[0]) or empty($line[1])) {
                    $result[] = $eachmac;
                } else {
                    $tmpONUDevIdx = trim($line[0]);
                    $tmpONUMAC = $this->normalizeOnuSerialCdata16(trim($line[1]));
                    $result[] = $tmpONUDevIdx . ' = ' . $tmpONUMAC;
                }
            }
        }

        return ($result);
    }

    /**
     * Converts FD1608S-B1 MACINDEX value to colon-hex serial.
     * net-snmp prints fully printable 8-byte serials as STRING: "HWTCu9{ ".
     *
     * @param string $rawSerial
     *
     * @return string
     */
    protected function normalizeOnuSerialCdata16($rawSerial) {
        $result = '';
        $rawSerial = trim($rawSerial);
        $isQuoted = (strlen($rawSerial) >= 2 and $rawSerial[0] == '"');
        $isStringType = (strpos($rawSerial, 'STRING:') === 0);
        $looksHex = preg_match('/^[0-9A-Fa-f]{2}([ :][0-9A-Fa-f]{2})+$/', $rawSerial);

        if ($isQuoted or $isStringType or !$looksHex) {
            $decoded = $this->snmpWalkStringDecodeCdata16($rawSerial);
            $result = $this->serialBytesToColonHexCdata16($decoded);
        } else {
            $result = str_replace(' ', ':', $rawSerial);
        }

        return ($result);
    }

    /**
     * Decodes snmpwalk STRING: "..." into raw octet bytes.
     * Same idea as PonZte::snmpWalkStringDecode: keep spaces, unescape \", \\, \n, \r, \t.
     *
     * @param string $rawSn value after "=", e.g. "HWTCu9{ " or STRING: "HWTCc_.4"
     *
     * @return string
     */
    protected function snmpWalkStringDecodeCdata16($rawSn) {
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
     * Converts raw serial bytes to Ubilling colon-hex form.
     *
     * @param string $rawBytes
     *
     * @return string
     */
    protected function serialBytesToColonHexCdata16($rawBytes) {
        $result = '';

        if ($rawBytes !== '') {
            $hex = strtoupper(bin2hex($rawBytes));
            $parts = array();
            $len = strlen($hex);
            $i = 0;

            while ($i < $len) {
                $parts[] = substr($hex, $i, 2);
                $i += 2;
            }

            $result = implode(':', $parts);
        }

        return ($result);
    }

    /**
     * Processes OLT serials and returns them in array: plasticIndex=>serial
     *
     * @param array $macIndex
     *
     * @return array
     */
    protected function macParseCdata16($macIndex) {
        $result = array();

        if (!empty($macIndex)) {
            foreach ($macIndex as $io => $eachmac) {
                $line = explode('=', $eachmac);

                if (empty($line[0]) or empty($line[1])) {
                    continue;
                }

                $tmpONUDevIdx = trim($line[0]);
                $tmpONUMAC = $this->normalizeOnuSerialCdata16(trim($line[1]));
                $tmpONUMAC = str_replace(' ', ':', $tmpONUMAC);

                if ($this->onuSerialCaseMode == 1) {
                    $tmpONUMAC = strtolower($tmpONUMAC);
                } else {
                    if ($this->onuSerialCaseMode == 2) {
                        $tmpONUMAC = strtoupper($tmpONUMAC);
                    }
                }

                if (!empty($tmpONUDevIdx) and !empty($tmpONUMAC)) {
                    $result[$tmpONUDevIdx] = $tmpONUMAC;
                }
            }
        }

        return ($result);
    }

    /**
     * Performs signal preprocessing for sig/mac index arrays and stores it into cache.
     * SIGINDEX keys on FD1608S-B1 look like plastic.0.0 - use plastic only.
     * Offline ONUs have no optical row, so missing signal is stored as Offline.
     *
     * @param int   $oltid
     * @param array $sigIndex
     * @param array $macIndexProcessed
     * @param array $snmpTemplate
     *
     * @return void
     */
    protected function signalParseCdata16($oltid, $sigIndex, $macIndexProcessed, $snmpTemplate) {
        $oltid = vf($oltid, 3);
        $sigTmp = array();
        $result = array();

        if (!empty($sigIndex)) {
            foreach ($sigIndex as $io => $eachsig) {
                $line = explode('=', $eachsig);

                if (isset($line[1])) {
                    $signalRaw = trim($line[1]);
                    $devIndex = trim($line[0]);
                    $devIndexParts = explode('.', $devIndex);
                    $devIndex = trim($devIndexParts[0]);

                    if ($signalRaw == $snmpTemplate['DOWNVALUE']) {
                        $signalRaw = 'Offline';
                    } else {
                        if ($snmpTemplate['OFFSETMODE'] == 'div') {
                            if ($snmpTemplate['OFFSET']) {
                                if (is_numeric($signalRaw)) {
                                    $signalRaw = $signalRaw / $snmpTemplate['OFFSET'];
                                } else {
                                    $signalRaw = 'Fail';
                                }
                            }
                        }
                    }
                    $sigTmp[$devIndex] = $signalRaw;
                }
            }
        }

        if (!empty($macIndexProcessed)) {
            foreach ($macIndexProcessed as $devId => $eachMac) {
                if (isset($sigTmp[$devId])) {
                    $signal = $sigTmp[$devId];
                } else {
                    $signal = 'Offline';
                }

                $result[$eachMac] = $signal;

                if ($signal == 'Offline') {
                    $signal = $this->onuOfflineSignalLevel;
                }

                $this->olt->writeSignalHistory($eachMac, $signal);
            }

            $this->olt->writeSignals($result);

            $macIndexFlipped = array_flip($macIndexProcessed);
            $this->olt->writeMacIndex($macIndexFlipped);
        }
    }

    /**
     * Builds ONU interface names from device index.
     * FD1608S-B1 plastic looks like 0x48|ponByte|onu, ponByte = 0,16,32...
     * Example: 4718593 -> gpon 0/0/1:1
     *
     * @param int    $oltid
     * @param array  $ifaceIndex ifDescr rows, optional PON port names
     * @param array  $macIndexProcessed plastic=>serial
     * @param string $ponPrefixAdd
     *
     * @return void
     */
    protected function interfaceParseCdata16($oltid, $ifaceIndex, $macIndexProcessed, $ponPrefixAdd = '') {
        $oltid = vf($oltid, 3);
        $ponPortNames = array();
        $result = array();

        if (!empty($ifaceIndex)) {
            foreach ($ifaceIndex as $io => $eachIface) {
                $line = explode('=', $eachIface);

                if (isset($line[1])) {
                    $ifaceRaw = trim(trim($line[1]), '"');

                    if (preg_match('/^gpon\s+\d+\/\d+\/(\d+)$/i', $ifaceRaw, $ifaceMatch)) {
                        $ponPortNames[(int) $ifaceMatch[1]] = $ifaceRaw;
                    }
                }
            }
        }

        if (!empty($macIndexProcessed)) {
            foreach ($macIndexProcessed as $devId => $eachMac) {
                $ifaceName = __('On ho');

                if (is_numeric($devId)) {
                    $devIdInt = (int) $devId;
                    $ponByte = ($devIdInt >> 8) & 0xFF;
                    $onuNum = $devIdInt & 0xFF;

                    if (($ponByte % 16) == 0 and $onuNum > 0) {
                        $ponPort = ((int) ($ponByte / 16)) + 1;

                        if (isset($ponPortNames[$ponPort])) {
                            $ifaceName = $ponPortNames[$ponPort] . ':' . $onuNum;
                        } else {
                            $ifaceName = $ponPrefixAdd . $ponPort . ':' . $onuNum;
                        }
                    }
                }

                $result[$eachMac] = $ifaceName;
            }

            $this->olt->writeInterfaces($result);
        }
    }

    /**
     * Parses & stores ONU last dereg reasons by plastic index with coloring
     *
     * @param int   $oltid
     * @param array $deregIndex
     * @param array $macIndexProcessed
     * @param bool  $deregLegacyRender render native reasons as legacy Ubilling labels
     *
     * @return void
     */
    protected function lastDeregParseCdata16($oltid, $deregIndex, $macIndexProcessed, $deregLegacyRender = false) {
        $oltid = vf($oltid, 3);
        $deregTmp = array();
        $result = array();

        $deregColorsMap = array(
            'dying-gasp' => '"#6500FF"',
            'dying gasp' => '"#6500FF"',
            'power off' => '"#6500FF"',
            'power-off' => '"#6500FF"',
            'los' => '"#F80000"',
            'losi' => '"#F80000"',
            'pon-los' => '"#F80000"',
            'wire down' => '"#F80000"',
            'lofi' => '"#F80000"',
            'loai' => '"#F80000"',
            'loami' => '"#F80000"',
            'deactivation' => '"#FF4400"',
            'disable' => '"#FF4400"',
            'admin down' => '"#FF4400"',
            'admin-down' => '"#FF4400"',
            'reboot' => '"#000000"',
            'omcc-down' => '"#000000"',
            'lcdg' => '"#000000"',
            'normal' => '"#00B20E"',
            'no reason' => '"#000000"'
        );

        $deregLegacyRenderMap = array(
            'dying-gasp' => 'Power off',
            'dying gasp' => 'Power off',
            'power-off' => 'Power off',
            'power off' => 'Power off',
            'los' => 'Wire down',
            'losi' => 'Wire down',
            'pon-los' => 'Wire down',
            'wire down' => 'Wire down',
            '--' => 'No Reason',
            '-' => 'No Reason'
        );

        if ((!empty($deregIndex)) and (!empty($macIndexProcessed))) {
            foreach ($deregIndex as $io => $eachdereg) {
                $line = explode('=', $eachdereg);

                if (isset($line[1])) {
                    $lastDeregRaw = trim(trim($line[1]), '"');
                    $devIndex = trim($line[0]);
                    $deregKey = strtolower($lastDeregRaw);
                    $txtColor = '"#000000"';
                    $deregText = $lastDeregRaw;

                    if ($deregLegacyRender) {
                        if (isset($deregLegacyRenderMap[$deregKey])) {
                            $deregText = $deregLegacyRenderMap[$deregKey];
                            $deregKey = strtolower($deregText);
                        }
                    }

                    if (isset($deregColorsMap[$deregKey])) {
                        $txtColor = $deregColorsMap[$deregKey];
                    }

                    if ($deregText === '') {
                        $deregText = __('On ho');
                    }

                    $deregTmp[$devIndex] = wf_tag('font', false, '', 'color=' . $txtColor) .
                            $deregText .
                            wf_tag('font', true);
                }
            }

            foreach ($macIndexProcessed as $devId => $eachMac) {
                if (isset($deregTmp[$devId])) {
                    $result[$eachMac] = $deregTmp[$devId];
                } else {
                    $result[$eachMac] = __('On ho');
                }
            }

            $this->olt->writeDeregs($result);
        }
    }

    /**
     * Parses & stores ONU FDB cache (MACs behind ONU)
     *
     * @param array $fdbMACIndex
     * @param array $macIndexProcessed
     *
     * @return void
     */
    protected function fdbParseCdata16($fdbMACIndex, $macIndexProcessed) {
        $onuMACIndex = $macIndexProcessed;
        $i = 0;
        $fdbCahce = array();

        if (!empty($onuMACIndex) and !empty($fdbMACIndex)) {
            foreach ($fdbMACIndex as $eachIdx => $eachFDBLine) {
                $i++;

                if (empty($eachFDBLine) or !ispos($eachFDBLine, '=')) {
                    continue;
                }

                $line = explode('=', $eachFDBLine);
                $onuPlasticIdx = trim($line[1]);

                if (isset($onuMACIndex[$onuPlasticIdx])) {
                    $fdbMACVLAN = trim($line[0]);
                    $fdbMACVLANParts = explode('.', $fdbMACVLAN);

                    // FD1608S-B1 FDB index looks like type.mac0..mac5.vlan
                    if (count($fdbMACVLANParts) == 8) {
                        array_shift($fdbMACVLANParts);
                        $fdbMACVLAN = implode('.', $fdbMACVLANParts);
                    }

                    $fdbVLAN = substr($fdbMACVLAN, strripos($fdbMACVLAN, '.') + 1);
                    $fdbMAC = convertMACDec2Hex(substr($fdbMACVLAN, 0, strripos($fdbMACVLAN, '.')));

                    $fdbCahce[$onuMACIndex[$onuPlasticIdx]][$i] = array('mac' => $fdbMAC, 'vlan' => $fdbVLAN);
                }
            }
        }

        $this->olt->writeFdb($fdbCahce);
    }

    /**
     * Performs UNI port oper status preprocessing and stores it into cache
     *
     * @param array $uniOperStatusIndex
     * @param array $macIndexProcessed
     *
     * @return void
     */
    protected function uniParseCdata16($uniOperStatusIndex, $macIndexProcessed) {
        $uniStats = array();
        $result = array();

        if (!empty($macIndexProcessed) and !empty($uniOperStatusIndex)) {
            foreach ($uniOperStatusIndex as $io => $eachRow) {
                $line = explode('=', $eachRow);

                if (empty($line[0]) or empty($line[1])) {
                    continue;
                }

                // plastic.0.ethPort
                $tmpDevIdxEtherIdx = trim($line[0]);
                $tmpDevIdxEtherIdxLen = strlen($tmpDevIdxEtherIdx);

                $tmpEtherIdx = strrchr($tmpDevIdxEtherIdx, '.');
                $tmpEtherIdxLen = strlen($tmpEtherIdx);
                $tmpEtherIdx = 'eth' . trim($tmpEtherIdx, '.');

                $tmpONUDevIdx = substr($tmpDevIdxEtherIdx, 0, $tmpDevIdxEtherIdxLen - $tmpEtherIdxLen - 2);
                // FD1608S-B1: 1 - up, 2 - down (UI expects 1/0)
                $tmpUniStatus = trim(trim($line[1]), '"');
                $tmpUniStatus = ($tmpUniStatus == 1) ? 1 : 0;

                if (!isset($uniStats[$tmpONUDevIdx])) {
                    $uniStats[$tmpONUDevIdx] = array();
                }

                $uniStats[$tmpONUDevIdx][$tmpEtherIdx] = $tmpUniStatus;
            }

            foreach ($macIndexProcessed as $devId => $eachMac) {
                if (isset($uniStats[$devId])) {
                    $result[$eachMac] = $uniStats[$devId];
                }
            }

            $this->olt->writeUniOperStats($result);
        }
    }
}
