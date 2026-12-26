<?php

/**
 * OLT ZTE-GPON hardware abstraction layer
 */
class PONZteGpon extends PONZteHal {

    /**
     * @var string
     */
    public $ponType = 'GPON';

    /**
     * @return void
     */
    public function collect() {
        $this->pollGpon();
    }

    /**
     * Also supports templates with an explicit COLLECTORMETHOD.
     *
     * @return void
     */
    public function pollGpon() {
        $this->collector->pollGpon();
    }
}
