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
     * Polling and display must use the same collector selection.
     *
     * @return bool
     */
    public static function isNewCollectorEnabled() {
        global $ubillingConfig;
        return ((string) $ubillingConfig->getAlterParam('ZTEPON_ENABLE_NEW_CLASS_VERSION', 0) === '1');
    }

    /**
     * @param array $oltParameters
     * @param array $snmpTemplates
     */
    public function __construct($oltParameters, $snmpTemplates) {
        $oltParameters['TYPE'] = $this->ponType;
        if (self::isNewCollectorEnabled()) {
            $this->collector = new PonZte($oltParameters, $snmpTemplates);
        } else {
            $this->collector = new PonZteLegacy($oltParameters, $snmpTemplates);
        }
    }
}
