<?php

/**
 * Cache information module controller
 */
class CacheInfo {

    /**
     * System messages helper instance placeholder
     *
     * @var object
     */
    protected $messages = '';

    /**
     * Contains alter.ini config as key=>value
     *
     * @var array
     */
    protected $altCfg = array();

    /**
     * Some predefined URLs and routes
     */
    const URL_ME = '?module=cacheinfo';
    const URL_BACK = '?module=report_sysload';
    const ROUTE_INFO = 'ajaxcacheinfo';
    const ROUTE_DATA = 'ajaxcachedata';
    const ROUTE_VIEW = 'datacachekeyview';
    const ROUTE_CLEAR = 'ajaxcacheclear';
    const ROUTE_MEMCACHED = 'ajaxmemcachedstats';
    const ROUTE_REDIS = 'ajaxredisstats';
    const ROUTE_DELETE = 'deletecachekey';

    public function __construct() {
        $this->initMessages();
        $this->loadAlter();
    }

    /**
     * Inits system messages helper
     * 
     * @return void
     */
    protected function initMessages() {
        $this->messages = new UbillingMessageHelper();
    }

    /**
     * Loads alter.ini config for further usage
     * 
     * @global object $ubillingConfig
     * 
     * @return void
     */
    protected function loadAlter() {
        global $ubillingConfig;
        $this->altCfg = $ubillingConfig->getAlter();
    }

    /**
     * Renders module back-link controls
     * 
     * @return string
     */
    public function renderControls() {
        $result = '';
        $backUrl = self::URL_BACK;
        if (ubRouting::get('back') == 'tb') {
            $backUrl = '?module=taskbar';
        }
        $result .= wf_BackLink($backUrl);
        return ($result);
    }

    /**
     * Renders list of cache keys
     * 
     * @param bool $withData
     * 
     * @return string
     */
    public function renderKeysList($withData = false) {
        $cache = new UbillingCache();
        $data = ($withData) ? $cache->getAllcache(true) : $cache->getAllcache();
        $result = '';
        if (!empty($data)) {
            $cells = wf_TableCell(__('ID'));
            $cells .= wf_TableCell(__('Key'));

            if ($withData) {
                $cells .= wf_TableCell(__('Entries'));
                $cells .= wf_TableCell(__('Data'));
            }
            $rows = wf_TableRow($cells, 'row1');

            foreach ($data as $id => $key) {
                $cells = wf_TableCell($id);
                if ($withData) {
                    $cells .= wf_TableCell($key['key'], '', '', 'sorttable_customkey="' . $id . '"');
                    if (is_array($key['value'])) { // needed to prevent e_warnings on PHP 7.3
                        $dataCount = sizeof($key['value']);
                    } else {
                        $dataCount = strlen($key['value']);
                    }
                    $readableData = print_r($key['value'], true);
                    $dataSize = stg_convert_size(strlen($readableData));
                    $cells .= wf_TableCell($dataCount . ' ~ ' . $dataSize);
                    $keyActions = '';

                    $viewContainerId = 'aj_viewcachekey' . $key['key'];
                    $viewUrl = self::URL_ME . '&' . self::ROUTE_VIEW . '=' . $key['key'];
                    $viewAjLink = wf_AjaxLink($viewUrl, wf_img_sized('skins/icon_search_small.gif', '', '10') . ' ' . __('Cache data'), $viewContainerId, false, 'ubButton');
                    $viewControls = $viewAjLink;
                    $ajDeleteContainerId = 'aj_deletecachekey' . $key['key'];
                    $deleteUrl = self::URL_ME . '&' . self::ROUTE_DELETE . '=' . $key['key'];
                    $deleteControls = wf_AjaxLink($deleteUrl, wf_img_sized('skins/icon_del.gif', '', '10') . ' ' . __('Delete'), $ajDeleteContainerId, false, 'ubButton');
                    $keyActions .= wf_AjaxContainer($ajDeleteContainerId, '', $deleteControls . $viewControls);
                    $keyActions .= wf_AjaxContainerSpan($viewContainerId, '');

                    $cells .= wf_TableCell($keyActions);
                } else {
                    $cells .= wf_TableCell($key, '', '', 'sorttable_customkey = "' . $id . '"');
                }
                $rows .= wf_TableRow($cells, 'row3');
            }
            $result .= $rows;
        }
        return ($result);
    }

    /**
     * Clears all cache keys and returns result message
     * 
     * @return string
     */
    public function clearAll() {
        $result = '';
        $cache = new UbillingCache();
        $cache->deleteAllcache();
        $data = $cache->getAllcache();
        if (empty($data)) {
            $result .= $this->messages->getStyledMessage(__('Cache cleared'), 'success');
        }
        return ($result);
    }

    /**
     * Renders cache key data as auto-open modal dialog
     * 
     * @param string $dataKey
     * 
     * @return string
     */
    public function renderKeyView($dataKey) {
        $result = '';
        $cache = new UbillingCache();
        $allCache = $cache->getAllcache(true);
        if (!empty($allCache)) {
            foreach ($allCache as $io => $each) {
                if ($each['key'] == $dataKey) {
                    $readableData = print_r($each['value'], true);
                    $value = wf_tag('pre') . htmlspecialchars($readableData) . wf_tag('pre', true);
                    $result .= wf_modalOpened(__('Cache information') . ': ' . $dataKey, $value, '800', '600');
                }
            }
        }
        return ($result);
    }

    /**
     * Deletes some entry key data from cache
     * 
     * @param string $key
     * 
     * @return string
     */
    public function destroyKey($key) {
        $result = '';
        if (!empty($key)) {
            $cache = new UbillingCache();
            $key = str_replace($cache::CACHE_PREFIX, '', $key);
            $cache->delete($key);
            $result .= $this->messages->getStyledMessage(__('Deleted'), 'warning');
        }
        return ($result);
    }

    /**
     * Returns memcached usage stats
     * 
     * @return string
     */
    public function renderMemcachedStats() {
        $result = '';
        $memcachedHost = 'localhost';
        $memcachedPort = 11211;
        $cacheEfficiency = '';

        if (isset($this->altCfg['MEMCACHED_SERVER'])) {
            $memcachedHost = $this->altCfg['MEMCACHED_SERVER'];
        }
        if (isset($this->altCfg['MEMCACHED_PORT'])) {
            $memcachedPort = $this->altCfg['MEMCACHED_PORT'];
        }
        $memcached = new Memcached();
        $memcached->addServer($memcachedHost, $memcachedPort);
        $rawStats = $memcached->getStats();

        $cells = wf_TableCell(__('Parameter'));
        $cells .= wf_TableCell(__('Value'));
        $rows = wf_TableRow($cells, 'row1');

        if (!empty($rawStats)) {
            if (isset($rawStats[$memcachedHost . ':' . $memcachedPort])) {
                foreach ($rawStats[$memcachedHost . ':' . $memcachedPort] as $io => $each) {
                    $cells = wf_TableCell($io);
                    $cells .= wf_TableCell($each);
                    $rows .= wf_TableRow($cells, 'row3');
                }

                //cache efficiency calc
                if ((isset($rawStats[$memcachedHost . ':' . $memcachedPort]['get_hits'])) and (isset($rawStats[$memcachedHost . ':' . $memcachedPort]['get_misses']))) {
                    $cacheHits = $rawStats[$memcachedHost . ':' . $memcachedPort]['get_hits'];
                    $cacheMisses = $rawStats[$memcachedHost . ':' . $memcachedPort]['get_misses'];
                    $cacheTotal = $cacheHits + $cacheMisses;
                    $cacheEfficiency = $this->messages->getStyledMessage(__('Cache efficiency') . ': ' . zb_PercentValue($cacheTotal, $cacheHits) . '%', 'success');
                }
            }
        }

        $result .= wf_TableBody($rows, '100%', 0, '');
        $result .= $cacheEfficiency;
        return ($result);
    }

    /**
     * Returns redis usage stats
     * 
     * @return string
     */
    public function renderRedisStats() {
        $result = '';
        $cacheEfficiency = '';
        $redisHost = 'localhost';
        $redisdPort = 6379;
        if (isset($this->altCfg['REDIS_SERVER'])) {
            $redisHost = $this->altCfg['REDIS_SERVER'];
        }
        if (isset($this->altCfg['REDIS_PORT'])) {
            $redisdPort = $this->altCfg['REDIS_PORT'];
        }
        $redis = new Redis();
        $redis->connect($redisHost, $redisdPort);
        $rawStats = $redis->info();
        $cells = wf_TableCell(__('Parameter'));
        $cells .= wf_TableCell(__('Value'));
        $rows = wf_TableRow($cells, 'row1');
        if (!empty($rawStats)) {
            foreach ($rawStats as $param => $value) {
                $cells = wf_TableCell($param);
                $cells .= wf_TableCell($value);
                $rows .= wf_TableRow($cells, 'row3');
            }

            //cache efficiency calc
            if ((isset($rawStats['keyspace_hits'])) and (isset($rawStats['keyspace_misses']))) {
                $cacheHits = $rawStats['keyspace_hits'];
                $cacheMisses = $rawStats['keyspace_misses'];
                $cacheTotal = $cacheHits + $cacheMisses;
                $cacheEfficiency = $this->messages->getStyledMessage(__('Cache efficiency') . ': ' . zb_PercentValue($cacheTotal, $cacheHits) . '%', 'success');
            }
        }
        $result .= wf_TableBody($rows, '100%', 0, '');
        $result .= $cacheEfficiency;
        return ($result);
    }

    /**
     * Renders full cache information page content
     * 
     * @return string
     */
    public function render() {
        $result = '';
        $result .= $this->renderControls() . ' ';
        $result .= wf_AjaxLoader();
        $result .= wf_AjaxLink(self::URL_ME . '&' . self::ROUTE_INFO . '=true', wf_img('skins/icon_cache.png') . ' ' . __('Cache information'), 'cachconteiner', false, 'ubButton');
        if ($this->altCfg['UBCACHE_STORAGE'] == 'memcached') {
            $result .= wf_AjaxLink(self::URL_ME . '&' . self::ROUTE_MEMCACHED . '=true', wf_img_sized('skins/icon_stats.gif', '', 16, 16) . ' ' . __('Stats') . ' ' . __('Memcached'), 'cachconteiner', false, 'ubButton');
        }
        if ($this->altCfg['UBCACHE_STORAGE'] == 'redis') {
            $result .= wf_AjaxLink(self::URL_ME . '&' . self::ROUTE_REDIS . '=true', wf_img_sized('skins/icon_stats.gif', '', 16, 16) . ' ' . __('Stats') . ' ' . __('Redis'), 'cachconteiner', false, 'ubButton');
        }
        $result .= wf_AjaxLink(self::URL_ME . '&' . self::ROUTE_DATA . '=true', wf_img('skins/shovel.png') . ' ' . __('Cache data'), 'cachconteiner', false, 'ubButton');
        $result .= wf_AjaxLink(self::URL_ME . '&' . self::ROUTE_CLEAR . '=true', wf_img('skins/icon_cleanup.png') . ' ' . __('Clear all cache'), 'cachconteiner', true, 'ubButton');
        $result .= $this->messages->getStyledMessage(__('Using system caching engine storage') . ': ' . wf_tag('b') . $this->altCfg['UBCACHE_STORAGE'] . wf_tag('b', true), 'info');
        $result .= wf_tag('br');
        $result .= wf_tag('table', false, 'sortable', 'width="100%" border="0" id="cachconteiner"') . $this->renderKeysList() . wf_tag('table', true);
        return ($result);
    }

}
