<?php

/**
 * OLT ZTE-EPON hardware abstraction layer
 */
class PONZteEpon extends PONZteHal {

    /**
     * @var string
     */
    public $ponType = 'EPON';

    /**
     * @return void
     */
    public function collect() {
        $this->pollEpon();
    }

    /**
     * Also supports templates with an explicit COLLECTORMETHOD.
     *
     * @return void
     */
    public function pollEpon() {
        $this->collector->pollEpon();
    }
}
