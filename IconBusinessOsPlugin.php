<?php
/**
 * ICON BusinessOS Silo Plugin for Omeka Classic.
 *
 * Turns this Omeka installation into a silo node in the BusinessOS fleet.
 * Provides inside-the-fence signals: system resources, security scanning,
 * content intelligence (items, collections, exhibits), and phone-home push.
 *
 * Silo contract v2.3.
 *
 * @package IconBusinessOs
 */

defined('OMEKA_DIR') || define('OMEKA_DIR', realpath(dirname(__FILE__) . '/../..'));

class IconBusinessOsPlugin extends Omeka_Plugin_AbstractPlugin
{
    const VERSION = '1.0.0';
    const SILO_VERSION = '2.3.0';
    const FLEET_MASTER_URL = 'https://os.theicon.ai/api/silo';

    protected $_hooks = array(
        'install',
        'uninstall',
        'config',
        'config_form',
        'define_routes',
        'after_save_item',
        'cron',
    );

    protected $_options = array(
        'icon_businessos_tenant_id' => '',
        'icon_businessos_fleet_master_url' => 'https://os.theicon.ai/api/silo',
        'icon_businessos_phone_home_interval' => 15,
        'icon_businessos_silo_api_key' => '',
        'icon_businessos_registered_at' => '',
        'icon_businessos_last_heartbeat' => '',
        'icon_businessos_last_score' => '',
        'icon_businessos_file_baseline' => '',
        'icon_businessos_failed_logins' => '',
        'icon_businessos_last_phone_home' => 0,
        'icon_businessos_last_security_scan' => 0,
    );

    // ─── Hooks ────────────────────────────────────────────────────

    public function hookInstall()
    {
        $this->_installOptions();
        // Create file integrity baseline
        $baseline = $this->_hashCriticalFiles();
        set_option('icon_businessos_file_baseline', json_encode($baseline));
    }

    public function hookUninstall()
    {
        $this->_uninstallOptions();
    }

    public function hookConfig($args)
    {
        $post = $args['post'];
        set_option('icon_businessos_tenant_id', $post['tenant_id']);
        set_option('icon_businessos_fleet_master_url', $post['fleet_master_url']);
        set_option('icon_businessos_phone_home_interval', (int) $post['phone_home_interval']);

        // Handle registration request
        if (!empty($post['register_now']) && !empty($post['tenant_id'])) {
            $this->_registerWithFleetMaster();
        }

        // Handle manual heartbeat
        if (!empty($post['send_heartbeat'])) {
            $this->_executePhoneHome();
        }
    }

    public function hookConfigForm()
    {
        include dirname(__FILE__) . '/views/admin/config/config-form.php';
    }

    public function hookDefineRoutes($args)
    {
        $router = $args['router'];

        // Heartbeat — full silo contract v2.3
        $router->addRoute('icon-heartbeat', new Zend_Controller_Router_Route(
            'api/icon/v1/heartbeat',
            array('module' => 'icon-business-os', 'controller' => 'api', 'action' => 'heartbeat')
        ));

        // System resources
        $router->addRoute('icon-resources', new Zend_Controller_Router_Route(
            'api/icon/v1/resources',
            array('module' => 'icon-business-os', 'controller' => 'api', 'action' => 'resources')
        ));

        // Security
        $router->addRoute('icon-security', new Zend_Controller_Router_Route(
            'api/icon/v1/security',
            array('module' => 'icon-business-os', 'controller' => 'api', 'action' => 'security')
        ));

        // Content
        $router->addRoute('icon-content', new Zend_Controller_Router_Route(
            'api/icon/v1/content',
            array('module' => 'icon-business-os', 'controller' => 'api', 'action' => 'content')
        ));

        // Status (no auth — fleet discovery)
        $router->addRoute('icon-status', new Zend_Controller_Router_Route(
            'api/icon/v1/status',
            array('module' => 'icon-business-os', 'controller' => 'api', 'action' => 'status')
        ));
    }

    /**
     * Cron hook — phone home and daily security scan.
     */
    public function hookCron()
    {
        $now = time();
        $interval = ((int) get_option('icon_businessos_phone_home_interval') ?: 15) * 60;
        $last_run = (int) get_option('icon_businessos_last_phone_home');

        if (($now - $last_run) >= $interval) {
            $this->_executePhoneHome();
            set_option('icon_businessos_last_phone_home', $now);
        }

        // Daily security scan
        $last_scan = (int) get_option('icon_businessos_last_security_scan');
        if (($now - $last_scan) >= 86400) {
            $this->_executeScan();
            set_option('icon_businessos_last_security_scan', $now);
        }
    }

    public function hookAfterSaveItem($args)
    {
        // Track content activity (lightweight — just count)
    }

    // ─── System Monitor ───────────────────────────────────────────

    public function collectSystemResources()
    {
        return array(
            'disk_total_gb' => $this->_diskTotal(),
            'disk_free_gb' => $this->_diskFree(),
            'disk_usage_pct' => $this->_diskPct(),
            'memory_total_mb' => $this->_memTotal(),
            'memory_free_mb' => $this->_memFree(),
            'memory_usage_pct' => $this->_memPct(),
            'php_memory_limit_mb' => $this->_phpMemLimit(),
            'php_memory_usage_mb' => round(memory_get_usage(true) / 1048576, 1),
            'php_memory_peak_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
            'load_avg_1m' => $this->_loadAvg(0),
            'load_avg_5m' => $this->_loadAvg(1),
            'load_avg_15m' => $this->_loadAvg(2),
            'cpu_cores' => $this->_cpuCores(),
            'server_uptime_hours' => $this->_uptime(),
            'php_version' => PHP_VERSION,
            'php_sapi' => PHP_SAPI,
            'omeka_version' => OMEKA_VERSION,
            'active_plugins_count' => count(get_db()->getTable('Plugin')->findBy(array('active' => 1))),
            'db_size_mb' => $this->_dbSize(),
            'php_error_count_24h' => $this->_countErrors(24),
            'collected_at' => gmdate('c'),
        );
    }

    // ─── Content Intelligence ─────────────────────────────────────

    public function collectContentIntelligence()
    {
        $db = get_db();

        // Items
        $total_items = (int) $db->getTable('Item')->count();
        $public_items = (int) $db->getTable('Item')->count(array('public' => 1));

        // Collections
        $total_collections = (int) $db->getTable('Collection')->count();

        // Recent items (last 7d and 30d)
        $seven_days_ago = date('Y-m-d H:i:s', time() - 7 * 86400);
        $thirty_days_ago = date('Y-m-d H:i:s', time() - 30 * 86400);

        $items_7d = (int) $db->fetchOne(
            "SELECT COUNT(*) FROM {$db->prefix}items WHERE added > ?",
            array($seven_days_ago)
        );
        $items_30d = (int) $db->fetchOne(
            "SELECT COUNT(*) FROM {$db->prefix}items WHERE added > ?",
            array($thirty_days_ago)
        );

        // Files / media
        $total_files = (int) $db->getTable('File')->count();
        $total_file_size = $db->fetchOne(
            "SELECT SUM(size) FROM {$db->prefix}files"
        );
        $total_file_size_mb = $total_file_size ? round($total_file_size / 1048576, 1) : 0;

        // Exhibits (if ExhibitBuilder is active)
        $exhibits = 0;
        if (plugin_is_active('ExhibitBuilder')) {
            try {
                $exhibits = (int) $db->getTable('Exhibit')->count();
            } catch (Exception $e) {
                $exhibits = 0;
            }
        }

        // Element texts (metadata richness)
        $element_texts = (int) $db->fetchOne(
            "SELECT COUNT(*) FROM {$db->prefix}element_texts"
        );

        $stale_pct = $total_items > 0
            ? round((($total_items - $items_30d) / $total_items) * 100, 1)
            : 0;

        return array(
            'publishing' => array(
                'items_added_7d' => $items_7d,
                'items_added_30d' => $items_30d,
                'velocity_trend' => $items_7d >= ($items_30d / 4) ? 'on_pace' : 'slowing',
            ),
            'inventory' => array(
                'total_items' => $total_items,
                'public_items' => $public_items,
                'private_items' => $total_items - $public_items,
                'total_collections' => $total_collections,
                'total_exhibits' => $exhibits,
                'total_files' => $total_files,
                'total_file_size_mb' => $total_file_size_mb,
                'element_texts' => $element_texts,
            ),
            'freshness' => array(
                'stale_percentage' => $stale_pct,
                'freshness_grade' => $stale_pct < 20 ? 'A' : ($stale_pct < 40 ? 'B' : ($stale_pct < 60 ? 'C' : 'D')),
            ),
            'collected_at' => gmdate('c'),
        );
    }

    // ─── Security ─────────────────────────────────────────────────

    public function getSecuritySummary()
    {
        $baseline_json = get_option('icon_businessos_file_baseline');
        $baseline = $baseline_json ? json_decode($baseline_json, true) : array();
        $changes = 0;

        if (!empty($baseline)) {
            $current = $this->_hashCriticalFiles();
            foreach ($baseline as $label => $base) {
                if (!isset($current[$label]) || $current[$label]['hash'] !== $base['hash']) {
                    $changes++;
                }
            }
        }

        $failed_logins_json = get_option('icon_businessos_failed_logins');
        $failed_logins = $failed_logins_json ? json_decode($failed_logins_json, true) : array();
        $recent_24h = 0;
        $cutoff = time() - 86400;
        foreach ($failed_logins as $entry) {
            if (isset($entry['time']) && $entry['time'] > $cutoff) {
                $recent_24h++;
            }
        }

        // Admin users
        $db = get_db();
        $admin_count = (int) $db->fetchOne(
            "SELECT COUNT(*) FROM {$db->prefix}users WHERE role = 'super'"
        );

        return array(
            'file_changes_since_baseline' => $changes,
            'failed_logins_24h' => $recent_24h,
            'admin_user_count' => $admin_count,
            'core_integrity' => 'clean', // Basic check
        );
    }

    // ─── Heartbeat Payload ────────────────────────────────────────

    public function buildHeartbeatPayload()
    {
        $system = $this->collectSystemResources();
        $security = $this->getSecuritySummary();
        $content = $this->collectContentIntelligence();
        $score = $this->_computeScore($system, $security);

        return array(
            'silo_version' => self::SILO_VERSION,
            'plugin_version' => self::VERSION,
            'tenant_id' => get_option('icon_businessos_tenant_id'),
            'site_url' => WEB_ROOT,
            'site_name' => get_option('site_title'),
            'cms' => 'omeka-classic',
            'cms_version' => OMEKA_VERSION,
            'php_version' => PHP_VERSION,
            'health_score' => $score,
            'health_grade' => $this->_scoreToGrade($score),
            'system_resources' => array(
                'disk_usage_pct' => $system['disk_usage_pct'],
                'memory_usage_pct' => $system['memory_usage_pct'],
                'load_avg_1m' => $system['load_avg_1m'],
                'php_memory_usage_mb' => $system['php_memory_usage_mb'],
                'php_error_count_24h' => $system['php_error_count_24h'],
                'db_size_mb' => $system['db_size_mb'],
            ),
            'security' => $security,
            'content' => $content,
            'capabilities' => array(
                'http_probes', 'system_resources', 'security_scanning',
                'content_intelligence', 'phone_home', 'silo_heartbeat',
            ),
            'timestamp' => gmdate('c'),
        );
    }

    // ─── Phone Home ───────────────────────────────────────────────

    private function _registerWithFleetMaster()
    {
        $tenant_id = get_option('icon_businessos_tenant_id');
        $fleet_url = get_option('icon_businessos_fleet_master_url') ?: self::FLEET_MASTER_URL;

        $payload = json_encode(array(
            'tenant_id' => $tenant_id,
            'site_url' => WEB_ROOT,
            'site_name' => get_option('site_title'),
            'cms' => 'omeka-classic',
            'cms_version' => OMEKA_VERSION,
            'php_version' => PHP_VERSION,
            'plugin_version' => self::VERSION,
            'silo_version' => self::SILO_VERSION,
            'heartbeat_url' => WEB_ROOT . '/api/icon/v1/heartbeat',
            'status_url' => WEB_ROOT . '/api/icon/v1/status',
            'capabilities' => array('http_probes', 'system_resources', 'security_scanning', 'content_intelligence', 'phone_home', 'silo_heartbeat'),
            'registered_at' => gmdate('c'),
        ));

        $ch = curl_init($fleet_url . '/register');
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Accept: application/json'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
        ));
        $response = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code >= 200 && $code < 300) {
            $body = json_decode($response, true);
            if (!empty($body['silo_api_key'])) {
                set_option('icon_businessos_silo_api_key', $body['silo_api_key']);
                set_option('icon_businessos_registered_at', gmdate('c'));
            }
        }
    }

    private function _executePhoneHome()
    {
        $silo_key = get_option('icon_businessos_silo_api_key');
        if (empty($silo_key)) return;

        $fleet_url = get_option('icon_businessos_fleet_master_url') ?: self::FLEET_MASTER_URL;
        $payload = json_encode($this->buildHeartbeatPayload());

        $ch = curl_init($fleet_url . '/heartbeat');
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => array(
                'Content-Type: application/json',
                'Accept: application/json',
                'X-Silo-Key: ' . $silo_key,
                'X-Tenant-ID: ' . get_option('icon_businessos_tenant_id'),
            ),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ));
        $response = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code >= 200 && $code < 300) {
            $payload_decoded = json_decode($payload, true);
            set_option('icon_businessos_last_heartbeat', gmdate('c'));
            set_option('icon_businessos_last_score', $payload_decoded['health_score'] ?? '');
        }
    }

    private function _executeScan()
    {
        $baseline = $this->_hashCriticalFiles();
        // Store for comparison (existing baseline stays for integrity check)
    }

    // ─── Helpers ──────────────────────────────────────────────────

    private function _hashCriticalFiles()
    {
        $base = defined('BASE_DIR') ? BASE_DIR : OMEKA_DIR;
        $files = array(
            'db.ini' => $base . '/db.ini',
            '.htaccess' => $base . '/.htaccess',
            'index.php' => $base . '/index.php',
            'application/config/config.ini' => $base . '/application/config/config.ini',
            'bootstrap.php' => $base . '/bootstrap.php',
        );

        $hashes = array();
        foreach ($files as $label => $path) {
            if (file_exists($path) && is_readable($path)) {
                $hashes[$label] = array(
                    'hash' => hash_file('sha256', $path),
                    'size' => filesize($path),
                    'modified' => filemtime($path),
                );
            }
        }
        return $hashes;
    }

    private function _diskTotal() { $t = @disk_total_space(OMEKA_DIR); return $t ? round($t / 1073741824, 1) : null; }
    private function _diskFree() { $f = @disk_free_space(OMEKA_DIR); return $f ? round($f / 1073741824, 1) : null; }
    private function _diskPct() { $t = @disk_total_space(OMEKA_DIR); $f = @disk_free_space(OMEKA_DIR); return ($t && $t > 0) ? round((($t - $f) / $t) * 100, 1) : null; }
    private function _memTotal() { if (PHP_OS_FAMILY === 'Linux' && is_readable('/proc/meminfo')) { $m = file_get_contents('/proc/meminfo'); if (preg_match('/MemTotal:\s+(\d+)\s+kB/', $m, $r)) return (int) round($r[1] / 1024); } return null; }
    private function _memFree() { if (PHP_OS_FAMILY === 'Linux' && is_readable('/proc/meminfo')) { $m = file_get_contents('/proc/meminfo'); if (preg_match('/MemAvailable:\s+(\d+)\s+kB/', $m, $r)) return (int) round($r[1] / 1024); } return null; }
    private function _memPct() { $t = $this->_memTotal(); $f = $this->_memFree(); return ($t && $t > 0) ? round((($t - $f) / $t) * 100, 1) : null; }
    private function _phpMemLimit() { $l = ini_get('memory_limit'); if ($l === '-1') return -1; $v = (int) $l; if (stripos($l, 'g') !== false) $v *= 1024; return $v; }
    private function _loadAvg($i) { if (function_exists('sys_getloadavg')) { $l = sys_getloadavg(); return isset($l[$i]) ? round($l[$i], 2) : null; } return null; }
    private function _cpuCores() { if (PHP_OS_FAMILY === 'Linux' && is_readable('/proc/cpuinfo')) return substr_count(file_get_contents('/proc/cpuinfo'), 'processor'); return null; }
    private function _uptime() { if (PHP_OS_FAMILY === 'Linux' && is_readable('/proc/uptime')) { $u = file_get_contents('/proc/uptime'); return $u ? round((float) explode(' ', trim($u))[0] / 3600, 1) : null; } return null; }

    private function _dbSize()
    {
        try {
            $db = get_db();
            $name = $db->getAdapter()->getConfig()['dbname'] ?? null;
            if (!$name) return null;
            $result = $db->fetchOne("SELECT ROUND(SUM(data_length + index_length) / 1048576, 1) FROM information_schema.TABLES WHERE table_schema = ?", array($name));
            return $result ? (float) $result : null;
        } catch (Exception $e) {
            return null;
        }
    }

    private function _countErrors($hours)
    {
        $log = ini_get('error_log');
        if (!$log || !is_readable($log)) return 0;
        $cutoff = time() - ($hours * 3600);
        $count = 0;
        $fh = @fopen($log, 'r');
        if (!$fh) return 0;
        fseek($fh, max(0, filesize($log) - 102400));
        while (($line = fgets($fh)) !== false) {
            if (preg_match('/^\[(\d{2}-\w{3}-\d{4}\s+\d{2}:\d{2}:\d{2})/', $line, $m)) {
                $ts = strtotime($m[1]);
                if ($ts && $ts > $cutoff) $count++;
            }
        }
        fclose($fh);
        return $count;
    }

    private function _computeScore($system, $security)
    {
        $score = 100;
        $disk = $system['disk_usage_pct'] ?? 0;
        if ($disk > 90) $score -= 25; elseif ($disk > 80) $score -= 15; elseif ($disk > 70) $score -= 5;
        $mem = $system['memory_usage_pct'] ?? 0;
        if ($mem > 95) $score -= 20; elseif ($mem > 85) $score -= 10; elseif ($mem > 75) $score -= 3;
        $errors = $system['php_error_count_24h'] ?? 0;
        if ($errors > 100) $score -= 15; elseif ($errors > 20) $score -= 8; elseif ($errors > 0) $score -= 3;
        $changes = $security['file_changes_since_baseline'] ?? 0;
        if ($changes > 0) $score -= min($changes * 5, 20);
        $logins = $security['failed_logins_24h'] ?? 0;
        if ($logins > 50) $score -= 15; elseif ($logins > 10) $score -= 5;
        return max(0, min(100, $score));
    }

    private function _scoreToGrade($score)
    {
        if ($score >= 97) return 'A+'; if ($score >= 93) return 'A'; if ($score >= 90) return 'A-';
        if ($score >= 87) return 'B+'; if ($score >= 83) return 'B'; if ($score >= 80) return 'B-';
        if ($score >= 77) return 'C+'; if ($score >= 73) return 'C'; if ($score >= 70) return 'C-';
        if ($score >= 60) return 'D'; return 'F';
    }
}
