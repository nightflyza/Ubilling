<?php

/**
 * OLT Huawei hardware abstraction layer
 */
class PONHuaweiGpon extends PonBase {

    /**
     * @param array $oltParameters
     * @param array $snmpTemplates
     */
    public function __construct($oltParameters, $snmpTemplates) {
        $oltParameters['TYPE'] = 'GPON';
        parent::__construct($oltParameters, $snmpTemplates);
    }

    /**
     * @return void
     */
    public function collect() {
        $this->huaweiPollGpon();
    }

    /**
     * Parses & stores in cache Huawei ONU interfaces
     *
     * @return void
     */
    protected function interfaceParseHuaweiGpon() {
        $result = array();
        $interfaces = array();

        $oid = $this->currentSnmpTemplate['misc']['INTERFACENAME'];
        foreach ($this->snmpwalk($oid) as $eachRow) {
            $parts = explode('=', $eachRow, 2);
            if (isset($parts[1])) {
                $index = $this->strRemoveOidWithDot($oid, $parts[0]);
                $interfaces[$index] = $this->strRemove('STRING:', $parts[1]);
            }
        }

        foreach ($this->snIndex as $ioIndex => $eachSn) {
            $parts = explode('.', $ioIndex);
            if (isset($parts[1]) and isset($interfaces[$parts[0]])) {
                $result[$eachSn] = $interfaces[$parts[0]] . ':' . $parts[1];
            }
        }
        $this->olt->writeInterfaces($result);
    }

    /**
     * Polling Huawei GPON device
     *
     * @return void
     */
    public function huaweiPollGpon() {
        $this->pollGponSignals();

        if (isset($this->currentSnmpTemplate['misc']['INTERFACENAME'])) {
            $this->interfaceParseHuaweiGpon();
        }
    }
}
