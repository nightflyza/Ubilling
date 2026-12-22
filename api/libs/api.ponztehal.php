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
     * Return the optional profile level for this OLT. An empty list allows
     * all new ZTE collectors. Invalid levels never enable profiling.
     *
     * @param int $oltId
     * @return int
     */
    public static function getProfileMode($oltId) {
        global $ubillingConfig;
        $mode = (string) $ubillingConfig->getAlterParam('ZTEPON_PROFILING', 0);
        if (!in_array($mode, array('1', '2'), true) or !self::isNewCollectorEnabled() or $oltId <= 0) {
            return (0);
        }
        $ids = trim($ubillingConfig->getAlterParam('ZTEPON_PROFILING_OLTS', ''));
        if ($ids !== '' and !in_array((string) $oltId, array_map('trim', explode(',', $ids)), true)) {
            return (0);
        }
        return ((int) $mode);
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
            // A V2 EPON template can still be selected after a rollback.
            $modelId = $oltParameters['MODELID'];
            if (isset($snmpTemplates[$modelId]['legacy']['FDBINDEX'], $snmpTemplates[$modelId]['legacy']['DEVICE'])) {
                $legacy = $snmpTemplates[$modelId]['legacy'];
                $snmpTemplates[$modelId]['misc']['FDBINDEX'] = $legacy['FDBINDEX'];
                $snmpTemplates[$modelId]['define']['DEVICE'] = $legacy['DEVICE'];
            }
            $this->collector = new PonZteLegacy($oltParameters, $snmpTemplates);
        }
    }
}
