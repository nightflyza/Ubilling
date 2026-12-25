<?php

/**
 * Basic Ubilling configs abstraction class
 */
class UbillingConfig {

    /**
     * Contains alter.ini config as key=>value
     *
     * @var array
     */
    protected $alterCfg = array();

    /**
     * Contains billing.ini config as key=>value
     *
     * @var array
     */
    protected $billingCfg = array();

    /**
     * Contains photostorage.ini config as key=>value
     *
     * @var array
     */
    protected $photoCfg = array();

    /**
     * Contains ymaps.ini config as key=>value
     *
     * @var array
     */
    protected $ymapsCfg = array();

    public function __construct() {
        $this->loadAlter();
        $this->loadBilling();
    }

    /**
     * Preloads system wide alter.ini to private alterCfg prop
     * 
     * @return void
     */
    protected function loadAlter() {
        $this->alterCfg = parse_ini_file(CONFIG_PATH . 'alter.ini');
    }

    /**
     * Getter of private alterCfg property. Contains system alter.ini config as key=>value
     * 
     * @return array
     */
    public function getAlter() {
        return ($this->alterCfg);
    }

    /**
     * Parameter getter for alterCfg config keys
     * 
     * Returns from alter config keys or FALSE if parameter not defined
     * May return $retValIfParamEmptyOrNotExists value, instead of searched $param
     * if searched $param is FALSE (but NOT NULL) or not defined
     *
     * @param mixed $param
     * @param mixed $retValIfParamEmptyOrNotExists
     *
     * @return mixed
     */
    public function getAlterParam($param = false, $retValIfParamEmptyOrNotExists = null) {
        $alterParam = ($param and isset($this->alterCfg[$param])) ? $this->alterCfg[$param] : false;

        if ($alterParam === false and ! is_null($retValIfParamEmptyOrNotExists)) {
            $alterParam = $retValIfParamEmptyOrNotExists;
        }

        return ($alterParam);
    }

    /**
     * Preloads system wide billing.ini to private billingCfg property
     * 
     * @return void
     */
    protected function loadBilling() {
        $this->billingCfg = parse_ini_file(CONFIG_PATH . 'billing.ini');
    }

    /**
     * Getter of private billingCfg property. Contains system billing.ini config as key=>value
     * 
     * @return array
     */
    public function getBilling() {
        return ($this->billingCfg);
    }

    /**
     * Preloads system wide ymaps.ini to private ymapsCfg property
     * 
     * @return void
     */
    protected function loadYmaps() {
        $this->ymapsCfg = parse_ini_file(CONFIG_PATH . 'ymaps.ini');
    }

    /**
     * Getter of private ymapsCfg property. Contains system ymaps.ini config as key=>value
     * 
     * @return array
     */
    public function getYmaps() {
        if (empty($this->ymapsCfg)) {
            $this->loadYmaps();
        }
        return ($this->ymapsCfg);
    }

    /**
     * loads system photostorage.ini to private photoCfg prop
     * 
     * @return void
     */
    protected function loadPhoto() {
        $this->photoCfg = parse_ini_file(CONFIG_PATH . 'photostorage.ini');
    }

    /**
     * getter of private photoCfg prop
     * 
     * @return array
     */
    public function getPhoto() {
        if (empty($this->photoCfg)) {
            $this->loadPhoto();
        }
        return ($this->photoCfg);
    }

}
