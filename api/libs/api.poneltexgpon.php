<?php

/**
 * OLT Eltex hardware abstraction layer
 */
class PONEltexGpon extends PonBase {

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
        $this->pollGpon();
    }

    /**
     * Polls the serial and signal tables supported by Eltex LTP.
     *
     * @return void
     */
    public function pollGpon() {
        $this->pollGponSignals();
        $this->pollSystem();
    }
}
