<?php
/**
 * ICON BusinessOS — API Controller for Omeka Classic.
 *
 * Handles REST endpoint requests for silo health data.
 */
class IconBusinessOs_ApiController extends Omeka_Controller_AbstractActionController
{
    /**
     * Verify authentication via X-Silo-Key header.
     */
    private function _checkAuth()
    {
        $request = $this->getRequest();
        $silo_key = $request->getHeader('X-Silo-Key');
        $stored_key = get_option('icon_businessos_silo_api_key');

        // Also accept logged-in super user
        $user = current_user();
        if ($user && $user->role === 'super') {
            return true;
        }

        if ($silo_key && $stored_key && hash_equals($stored_key, $silo_key)) {
            return true;
        }

        $this->getResponse()
            ->setHttpResponseCode(401)
            ->setHeader('Content-Type', 'application/json');
        echo json_encode(array('error' => 'Authentication required. Use X-Silo-Key header.'));
        return false;
    }

    private function _json($data)
    {
        $this->getResponse()->setHeader('Content-Type', 'application/json');
        echo json_encode($data);
    }

    public function heartbeatAction()
    {
        if (!$this->_checkAuth()) return;
        $plugin = new IconBusinessOsPlugin();
        $this->_json($plugin->buildHeartbeatPayload());
    }

    public function resourcesAction()
    {
        if (!$this->_checkAuth()) return;
        $plugin = new IconBusinessOsPlugin();
        $this->_json($plugin->collectSystemResources());
    }

    public function securityAction()
    {
        if (!$this->_checkAuth()) return;
        $plugin = new IconBusinessOsPlugin();
        $this->_json($plugin->getSecuritySummary());
    }

    public function contentAction()
    {
        if (!$this->_checkAuth()) return;
        $plugin = new IconBusinessOsPlugin();
        $this->_json($plugin->collectContentIntelligence());
    }

    /**
     * Status endpoint — no auth, used for fleet discovery.
     */
    public function statusAction()
    {
        $this->_json(array(
            'status' => 'ok',
            'silo_version' => IconBusinessOsPlugin::SILO_VERSION,
            'cms' => 'omeka-classic',
            'cms_version' => OMEKA_VERSION,
            'registered' => !empty(get_option('icon_businessos_silo_api_key')),
            'timestamp' => gmdate('c'),
        ));
    }
}
