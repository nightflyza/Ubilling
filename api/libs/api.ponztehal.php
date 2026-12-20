<?php

/**
 * ZTE HAL entry point for both current and pre-HAL SNMP templates.
 * Only the selected collector is autoloaded.
 */
abstract class PONZteHal {

    /**
     * @var PonZteLegacy|PonZte
     */
    protected $collector;

    /**
     * @param array $oltParameters
     * @param array $snmpTemplates
     */
    public function __construct($oltParameters, $snmpTemplates) {
        global $ubillingConfig;
        $oltParameters['TYPE'] = $this->ponType;
        if ((string) $ubillingConfig->getAlterParam('ZTEPON_ENABLE_NEW_CLASS_VERSION', 0) === '1') {
            $this->collector = new PonZte($oltParameters, $snmpTemplates);
        } else {
            $this->collector = new PonZteLegacy($oltParameters, $snmpTemplates);
        }
    }
}
