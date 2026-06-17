<?php

namespace GlpiPlugin\Guacamode;

use CommonDBTM;
use CommonGLPI;
use Dropdown;
use GLPIKey;
use Html;

class Connection extends CommonDBTM
{
    public static $rightname = 'plugin_guacamode_connection';
    public $dohistory        = true;

    public static function getTypeName($nb = 0)
    {
        return _n('Remote Connection', 'Remote Connections', $nb, 'guacamode');
    }

    public static function getMenuName()
    {
        return __('Remote Access', 'guacamode');
    }

    public static function getIcon(): string
    {
        return 'ti ti-plug';
    }

    public static function getMenuContent()
    {
        $menu = parent::getMenuContent() ?: [];

        $menu['title'] = self::getMenuName();
        $menu['page']  = self::getSearchURL(false);
        $menu['icon']  = 'ti ti-device-desktop';

        $menu['links']['search'] = self::getSearchURL(false);

        if (static::canCreate()) {
            $menu['links']['add'] = self::getFormURL(false);
        }

        return $menu;
    }

    public static function getFormURL($full = true): string
    {
        global $CFG_GLPI;
        $dir = $full ? $CFG_GLPI['root_doc'] : '';
        return $dir . '/plugins/guacamode/front/remoteaccess.form.php';
    }

    public static function getSearchURL($full = true): string
    {
        global $CFG_GLPI;
        $dir = $full ? $CFG_GLPI['root_doc'] : '';
        return $dir . '/plugins/guacamode/front/remoteaccess.php';
    }

    // ── GLPI tab system ───────────────────────────────────────────────────────

    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addDefaultFormTab($ong);

        if ((int) ($this->fields['id'] ?? 0) > 0) {
            $this->addStandardTab(__CLASS__, $ong, $options);
            $this->addStandardTab('Log', $ong, $options);
        }

        return $ong;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof self) {
            return '<span class="d-inline-flex align-items-center gap-2">'
                 . '<i class="ti ti-device-desktop"></i>'
                 . '<span>' . __('Screen', 'guacamode') . '</span></span>';
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof self && (int) ($item->fields['id'] ?? 0) > 0) {
            $item->showScreenTab();
            return true;
        }
        return false;
    }

    // ── Encrypt password on save ──────────────────────────────────────────────

    public function prepareInputForAdd($input)
    {
        $input['resolution'] = 'auto';
        if (!empty($input['password'])) {
            $input['password'] = (new GLPIKey())->encrypt($input['password']);
        }
        return $input;
    }

    public function prepareInputForUpdate($input)
    {
        $input['resolution'] = 'auto';
        if (empty($input['password'])) {
            // blank = keep existing stored value
            unset($input['password']);
        } else {
            $input['password'] = (new GLPIKey())->encrypt($input['password']);
        }
        return $input;
    }

    // ── Connection form ───────────────────────────────────────────────────────

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);

        $protocol = $this->fields['protocol'] ?? 'ssh';
        $pw_set   = !empty($this->fields['password']);

        $this->showFormHeader($options);

        // Row 1: Name + Protocol
        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Name') . " <span class='required'>*</span></td><td>";
        echo Html::input('name', ['value' => $this->fields['name'] ?? '', 'class' => 'form-control']);
        echo "</td><td>" . __('Protocol', 'guacamode') . "</td><td>";
        Dropdown::showFromArray('protocol', self::getProtocols(), [
            'value'     => $protocol,
            'on_change' => 'guacamodeUpdatePort(this.value)',
        ]);
        echo "</td></tr>";

        // Row 2: Hostname + Port
        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Hostname / IP', 'guacamode') . " <span class='required'>*</span></td><td>";
        echo Html::input('hostname', ['value' => $this->fields['hostname'] ?? '', 'class' => 'form-control']);
        echo "</td><td>" . __('Port', 'guacamode') . "</td><td>";
        echo Html::input('port', [
            'id'    => 'guac_port',
            'type'  => 'number',
            'value' => $this->fields['port'] ?? self::getDefaultPort($protocol),
            'class' => 'form-control',
        ]);
        echo "</td></tr>";

        // Row 3: Username + Password
        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Username', 'guacamode') . "</td><td>";
        echo Html::input('username', ['value' => $this->fields['username'] ?? '', 'class' => 'form-control', 'autocomplete' => 'off']);
        echo "</td><td>" . __('Password', 'guacamode') . "</td><td>";
        echo "<input type='password' name='password' class='form-control' autocomplete='new-password'";
        if ($pw_set) {
            echo " placeholder='" . htmlspecialchars(__('(stored — leave blank to keep)', 'guacamode')) . "'";
        }
        echo " />";
        echo "</td></tr>";

        // Row 4: Domain (shown for RDP; harmless if filled for others)
        echo "<tr class='tab_bg_1' id='guac-domain-row'>";
        echo "<td>" . __('Domain', 'guacamode') . " <span class='text-muted small'>(" . __('RDP only', 'guacamode') . ")</span></td><td>";
        echo Html::input('domain', ['value' => $this->fields['domain'] ?? '', 'class' => 'form-control', 'autocomplete' => 'off']);
        echo "</td><td colspan='2'></td></tr>";

        echo "<input type='hidden' name='resolution' value='auto'>";

        // Row 5: Font Size (SSH / Telnet only)
        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Font Size', 'guacamode') . "</td><td>";
        Dropdown::showFromArray('font_size', self::getFontSizes(), [
            'value' => $this->fields['font_size'] ?? 14,
        ]);
        echo "</td><td colspan='2'><span class='text-muted small'>";
        echo __('Terminal font size in points (SSH / Telnet only).', 'guacamode');
        echo "</span></td></tr>";

        // Row 6: Comment
        echo "<tr class='tab_bg_1'>";
        echo "<td class='top'>" . __('Comments') . "</td><td colspan='3'>";
        echo "<textarea name='comment' class='form-control' rows='3'>";
        echo htmlspecialchars($this->fields['comment'] ?? '');
        echo "</textarea></td></tr>";

        $this->showFormButtons($options);

        // Inline JS: port auto-fill + domain row visibility
        $defaults = json_encode(self::getDefaultPorts());
        echo "<script>
        function guacamodeUpdatePort(proto) {
            var defaults = {$defaults};
            var portEl = document.getElementById('guac_port');
            if (portEl && defaults[proto]) portEl.value = defaults[proto];
            var domainRow = document.getElementById('guac-domain-row');
            if (domainRow) domainRow.style.display = (proto === 'rdp') ? '' : 'none';
        }
        // Set initial state
        (function(){ guacamodeUpdatePort(" . json_encode($protocol) . "); })();
        </script>";

        return true;
    }

    // ── Screen tab (embedded Guacamole viewer) ────────────────────────────────

    public function showScreenTab(): void
    {
        global $CFG_GLPI;

        $guac_settings = Config::getGuacamoleSettings();
        $guacamole_url = $guac_settings['url'] ?? '';

        if (empty($guacamole_url)) {
            echo "<div class='alert alert-warning m-3'>";
            echo "<i class='ti ti-alert-triangle me-2'></i>";
            echo __('Guacamole server URL is not configured. Please go to Setup > General > Guacamode.', 'guacamode');
            echo "</div>";
            return;
        }

        $id             = (int) $this->fields['id'];
        $ajax_url       = $CFG_GLPI['root_doc'] . '/plugins/guacamode/ajax/get_token.php';
        $ws_url         = (string) preg_replace('/^http(s?):\/\//', 'ws$1://', $guacamole_url);
        $fullscreen_url = $CFG_GLPI['root_doc'] . '/plugins/guacamode/front/connect.php?id=' . $id;
        $conn_name      = htmlspecialchars($this->fields['name'] ?? '');
        $conn_proto     = strtoupper($this->fields['protocol'] ?? '');
        $conn_host      = htmlspecialchars(
            ($this->fields['hostname'] ?? '') . ':' . (int) ($this->fields['port'] ?? 0)
        );

        // Toolbar
        echo "<div class='guacamode-screen-bar'>";
        echo "<i class='ti ti-device-desktop me-2'></i>";
        echo "<strong>" . $conn_name . "</strong>";
        echo "<span class='badge bg-info text-dark ms-2'>" . $conn_proto . "</span>";
        echo "<span class='text-secondary ms-3 small'>" . $conn_host . "</span>";
        echo "<span id='gm-status' class='badge bg-secondary ms-auto'>Disconnected</span>";
        echo "<button id='gm-connect-btn' class='btn btn-sm btn-success ms-2' type='button'>";
        echo "<i class='ti ti-plug-connected me-1'></i>" . __('Connect', 'guacamode') . "</button>";
        echo "<button id='gm-disconnect-btn' class='btn btn-sm btn-outline-danger ms-1 d-none' type='button'>";
        echo "<i class='ti ti-plug-x me-1'></i>" . __('Disconnect', 'guacamode') . "</button>";
        echo "<a href='" . htmlspecialchars($fullscreen_url) . "' target='_blank' rel='noopener' ";
        echo "   class='btn btn-sm btn-outline-secondary ms-1' title='" . __('Open in fullscreen tab', 'guacamode') . "'>";
        echo "<i class='ti ti-maximize'></i></a>";
        echo "</div>";

        // Viewer
        echo "<div id='gm-viewer' class='guacamode-viewer'>";
        echo "<div id='gm-display'></div>";
        echo "<div id='gm-placeholder' class='guacamode-placeholder'>";
        echo "<i class='ti ti-device-desktop'></i>";
        echo "<p>" . __('Click Connect to start the remote session', 'guacamode') . "</p>";
        echo "<button class='btn btn-success btn-lg mt-2' type='button' ";
        echo "        onclick=\"document.getElementById('gm-connect-btn').click()\">";
        echo "<i class='ti ti-plug-connected me-2'></i>" . __('Connect', 'guacamode') . "</button>";
        echo "</div>";
        echo "<div id='gm-error' class='alert alert-danger m-4 d-none' style='max-width:480px;position:relative;z-index:2;'>";
        echo "<i class='ti ti-alert-circle me-2'></i><span id='gm-error-msg'></span>";
        echo "</div>";
        echo "</div>";

        $js_id   = json_encode($id);
        $js_ajax = json_encode($ajax_url);
        $js_guac = json_encode($guacamole_url);
        $js_ws   = json_encode($ws_url);
        ?>
        <script>
        (function () {
            'use strict';

            var CONNECTION_ID = <?= $js_id ?>;
            var AJAX_URL      = <?= $js_ajax ?>;
            var GUAC_URL      = <?= $js_guac ?>;
            var WS_URL        = <?= $js_ws ?>;

            // Bug 5: sessionStorage key tracks whether an active session should auto-reconnect
            var SESSION_KEY = 'gm_reconnect_' + CONNECTION_ID;

            var gmClient        = null;
            var gmConnected     = false;
            var gmKeyboard      = null;  // Bug 3: track keyboard ref to prevent handler leak
            var gmPasteHandler  = null;  // Bug 3: track paste handler ref for removal
            var gmResizeHandler = null;  // Bug 3: track resize handler ref for removal

            var statusEl      = document.getElementById('gm-status');
            var connectBtn    = document.getElementById('gm-connect-btn');
            var disconnectBtn = document.getElementById('gm-disconnect-btn');
            var displayEl     = document.getElementById('gm-display');
            var placeholder   = document.getElementById('gm-placeholder');
            var errorBox      = document.getElementById('gm-error');
            var errorMsg      = document.getElementById('gm-error-msg');
            var viewer        = document.getElementById('gm-viewer');

            function setStatus(label, variant, icon) {
                if (!statusEl) return;
                statusEl.className = 'badge ms-auto bg-' + variant;
                statusEl.innerHTML = (icon ? '<i class="ti ti-' + icon + ' me-1"></i>' : '') + label;
            }

            function showError(msg) {
                if (errorBox) errorBox.classList.remove('d-none');
                if (errorMsg) errorMsg.textContent = msg;
                if (placeholder) placeholder.style.display = 'none';
                setStatus('Error', 'danger', 'alert-circle');
                if (connectBtn)    connectBtn.classList.remove('d-none');
                if (disconnectBtn) disconnectBtn.classList.add('d-none');
            }

            // Bug 1: remove the stale canvas so a blank screen is shown after disconnect
            function clearDisplay() {
                if (displayEl) displayEl.innerHTML = '';
            }

            // Bug 3: null out stale keyboard/paste/resize listeners before each new session
            function cleanupListeners() {
                if (gmKeyboard) {
                    gmKeyboard.onkeydown = null;
                    gmKeyboard.onkeyup   = null;
                    gmKeyboard = null;
                }
                if (gmPasteHandler) {
                    document.removeEventListener('paste', gmPasteHandler);
                    gmPasteHandler = null;
                }
                if (gmResizeHandler) {
                    window.removeEventListener('resize', gmResizeHandler);
                    gmResizeHandler = null;
                }
            }

            function startConnect() {
                if (gmClient) {
                    gmClient.disconnect();
                    gmClient = null;
                    gmConnected = false;
                    cleanupListeners();
                    clearDisplay();
                    setTimeout(doConnect, 400);
                    return;
                }
                doConnect();
            }

            function doConnect() {
                gmConnected = false;
                if (errorBox) errorBox.classList.add('d-none');
                if (placeholder) placeholder.style.display = 'none';
                if (connectBtn) connectBtn.classList.add('d-none');
                setStatus('Connecting…', 'warning', 'loader-2');

                // Bug 2: send viewer dimensions so get_token.php can set the remote resolution
                var w = viewer ? viewer.clientWidth  : 0;
                var h = viewer ? viewer.clientHeight : 0;
                var url = AJAX_URL + '?connection_id=' + CONNECTION_ID;
                if (w > 100 && h > 100) url += '&width=' + w + '&height=' + h;

                fetch(url, {
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(function (r) {
                    if (!r.ok) return r.text().then(function (t) {
                        throw new Error('HTTP ' + r.status + ': ' + t.substring(0, 300));
                    });
                    return r.json();
                })
                .then(function (data) {
                    if (data.error) { showError(data.error); return; }
                    setStatus('Loading client…', 'info', 'loader-2');
                    loadAndConnect(data.auth_token, data.connection_id, data.datasource);
                })
                .catch(function (err) {
                    showError('Failed to get token: ' + err.message);
                });
            }

            function loadAndConnect(authToken, guacId, datasource) {
                if (typeof Guacamole !== 'undefined') {
                    startGuac(authToken, guacId, datasource);
                    return;
                }
                var s = document.createElement('script');
                s.src = GUAC_URL + '/guacamole-common-js/all.min.js';
                s.onerror = function () {
                    showError('Could not load guacamole-common-js from ' + GUAC_URL);
                };
                s.onload = function () { startGuac(authToken, guacId, datasource); };
                document.head.appendChild(s);
            }

            function startGuac(authToken, guacId, datasource) {
                cleanupListeners(); // Bug 3: clear stale handlers before building new session
                clearDisplay();     // Bug 1: remove old canvas before attaching new one

                var params = [
                    'token='            + encodeURIComponent(authToken),
                    'GUAC_DATA_SOURCE=' + encodeURIComponent(datasource || 'postgresql'),
                    'GUAC_ID='          + encodeURIComponent(guacId),
                    'GUAC_TYPE=c'
                ].join('&');

                var tunnel  = new Guacamole.WebSocketTunnel(WS_URL + '/websocket-tunnel');
                gmClient    = new Guacamole.Client(tunnel);
                var display = gmClient.getDisplay();

                if (displayEl) {
                    displayEl.appendChild(display.getElement());
                }

                gmClient.onerror = function (status) {
                    showError('Connection error — code: ' + status.code
                        + (status.message ? ' | ' + status.message : ''));
                    gmConnected = false;
                    gmClient = null;
                    cleanupListeners();
                    clearDisplay(); // Bug 1: clear canvas on error too
                };

                var wasOpen = false;
                tunnel.onstatechange = function (state) {
                    if (state === 1) { // OPEN
                        wasOpen = true;
                        gmConnected = true;
                        setStatus('Connected', 'success', 'plug-connected');
                        if (connectBtn)    connectBtn.classList.add('d-none');
                        if (disconnectBtn) disconnectBtn.classList.remove('d-none');
                        sessionStorage.setItem(SESSION_KEY, '1'); // Bug 5: remember active session
                        resizeDisplay();
                    } else if (state === 2) { // CLOSED
                        if (!wasOpen) {
                            showError('Tunnel closed before opening — try Connect again.');
                        } else {
                            setStatus('Disconnected', 'secondary', 'plug-x');
                            clearDisplay(); // Bug 1: clear stale canvas on remote disconnect
                            if (placeholder) placeholder.style.display = '';
                        }
                        wasOpen = false;
                        gmConnected = false;
                        gmClient = null;
                        if (connectBtn)    connectBtn.classList.remove('d-none');
                        if (disconnectBtn) disconnectBtn.classList.add('d-none');
                    }
                };

                gmClient.connect(params);

                // Mouse
                var mouse = new Guacamole.Mouse(display.getElement());
                mouse.onEach(['mousedown','mouseup','mousemove'], function (e) {
                    if (gmClient && gmConnected) gmClient.sendMouseState(e.state, true);
                });

                // Bug 3: store keyboard ref so it can be nulled on reconnect
                // Bug 4: skip key events when a GLPI input/textarea/select has focus
                gmKeyboard = new Guacamole.Keyboard(document);
                gmKeyboard.onkeydown = function (k) {
                    if (!gmClient || !gmConnected) return;
                    var el = document.activeElement;
                    if (el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' ||
                               el.tagName === 'SELECT' || el.isContentEditable)) return;
                    gmClient.sendKeyEvent(1, k);
                };
                gmKeyboard.onkeyup = function (k) {
                    if (!gmClient || !gmConnected) return;
                    var el = document.activeElement;
                    if (el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' ||
                               el.tagName === 'SELECT' || el.isContentEditable)) return;
                    gmClient.sendKeyEvent(0, k);
                };

                // Resize — store ref so it can be removed on reconnect (Bug 3)
                // We compare display size vs viewer size instead of tracking "last sent":
                // if they don't match, sendSize is retried. This handles the case where
                // the first sendSize fires before the Guacamole client is fully connected
                // (the client silently drops it), so the next trigger (display.onresize
                // or setTimeout) will send again and actually take effect.
                var lastWindowW = 0, lastWindowH = 0;
                function resizeDisplay() {
                    if (!viewer) return;
                    var w = viewer.clientWidth, h = viewer.clientHeight;
                    if (!w || !h) return;

                    var dw = display.getWidth(), dh = display.getHeight();

                    // Retry sendSize whenever remote canvas doesn't match viewer, or on window resize.
                    if (gmClient && gmConnected) {
                        var windowChanged = (w !== lastWindowW || h !== lastWindowH);
                        var displayMismatch = (Math.abs(dw - w) > 5 || Math.abs(dh - h) > 5 || dw === 0);
                        if (windowChanged || displayMismatch) {
                            lastWindowW = w; lastWindowH = h;
                            gmClient.sendSize(w, h);
                        }
                    }

                    if (dw > 0 && dh > 0) {
                        display.scale(Math.min(w / dw, h / dh));
                    }
                }
                display.onresize = function () { resizeDisplay(); };
                gmResizeHandler = resizeDisplay;
                window.addEventListener('resize', gmResizeHandler);
                setTimeout(resizeDisplay, 300);
                setTimeout(resizeDisplay, 1000);
                setTimeout(resizeDisplay, 2500);

                // Clipboard remote → local
                gmClient.onclipboard = function (stream, mimetype) {
                    if (mimetype !== 'text/plain') return;
                    var reader = new Guacamole.StringReader(stream), buf = '';
                    reader.ontext = function (t) { buf += t; };
                    reader.onend  = function () { navigator.clipboard && navigator.clipboard.writeText(buf); };
                };

                // Clipboard local → remote — Bug 3: store ref so it can be removed on reconnect
                gmPasteHandler = function (e) {
                    if (!gmClient || !gmConnected) return;
                    var text = (e.clipboardData || window.clipboardData).getData('text');
                    if (!text) return;
                    var stream = gmClient.createClipboardStream('text/plain');
                    var writer = new Guacamole.StringWriter(stream);
                    writer.sendText(text);
                    writer.sendEnd();
                };
                document.addEventListener('paste', gmPasteHandler);
            }

            if (connectBtn) connectBtn.addEventListener('click', startConnect);

            // Bug 1: clear canvas on manual disconnect; Bug 5: remove reconnect intent
            if (disconnectBtn) disconnectBtn.addEventListener('click', function () {
                sessionStorage.removeItem(SESSION_KEY); // Bug 5: cancel auto-reconnect
                if (gmClient) { gmClient.disconnect(); gmClient = null; }
                gmConnected = false;
                cleanupListeners(); // Bug 3: clean up keyboard/paste/resize listeners
                clearDisplay();     // Bug 1: remove stale canvas
                if (placeholder) placeholder.style.display = '';
                if (connectBtn)    connectBtn.classList.remove('d-none');
                if (disconnectBtn) disconnectBtn.classList.add('d-none');
                setStatus('Disconnected', 'secondary', 'plug-x');
            });

            // Bug 5: auto-reconnect if the page was refreshed mid-session
            if (sessionStorage.getItem(SESSION_KEY)) {
                setTimeout(startConnect, 400);
            }

        }());
        </script>
        <?php
    }

    // ── Search options ────────────────────────────────────────────────────────

    public function rawSearchOptions()
    {
        $tab = parent::rawSearchOptions();

        $tab[] = ['id' => '3', 'table' => $this->getTable(), 'field' => 'protocol',
            'name' => __('Protocol', 'guacamode'), 'datatype' => 'string'];
        $tab[] = ['id' => '4', 'table' => $this->getTable(), 'field' => 'hostname',
            'name' => __('Hostname / IP', 'guacamode'), 'datatype' => 'string'];
        $tab[] = ['id' => '5', 'table' => $this->getTable(), 'field' => 'port',
            'name' => __('Port', 'guacamode'), 'datatype' => 'integer'];
        $tab[] = ['id' => '6', 'table' => $this->getTable(), 'field' => 'username',
            'name' => __('Username', 'guacamode'), 'datatype' => 'string'];
        $tab[] = ['id' => '19', 'table' => $this->getTable(), 'field' => 'date_mod',
            'name' => __('Last update'), 'datatype' => 'datetime', 'massiveaction' => false];

        return $tab;
    }

    // ── Guacamole connection payload ──────────────────────────────────────────

    public function getGuacamoleConnectionPayload(): array
    {
        $protocol = $this->fields['protocol'] ?? 'ssh';
        $port     = (string) ($this->fields['port'] ?? self::getDefaultPort($protocol));
        $username = $this->fields['username'] ?? '';
        $password = '';

        if (!empty($this->fields['password'])) {
            try {
                $password = (new GLPIKey())->decrypt($this->fields['password']);
            } catch (\Throwable $e) {
                $password = $this->fields['password'];
            }
        }

        $params = [
            'hostname' => $this->fields['hostname'],
            'port'     => $port,
        ];

        if ($username !== '') $params['username'] = $username;
        if ($password !== '') $params['password'] = $password;

        if ($protocol === 'rdp') {
            $params['ignore-cert']   = 'true';
            $params['resize-method'] = 'display-update';
            $params['security']      = 'any';
            $params['enable-audio']  = 'true';
            $domain = $this->fields['domain'] ?? '';
            if ($domain !== '') $params['domain'] = $domain;
        }

        if (in_array($protocol, ['ssh', 'telnet'], true)) {
            $params['color-scheme'] = 'gray-black';
            $font_size = (int) ($this->fields['font_size'] ?? 14);
            if ($font_size < 8 || $font_size > 72) $font_size = 14;
            $params['font-size'] = (string) $font_size;
        }

        return [
            'parentIdentifier' => 'ROOT',
            'name'             => $this->fields['name'],
            'protocol'         => $protocol,
            'parameters'       => $params,
            'attributes'       => [
                'max-connections'          => '',
                'max-connections-per-user' => '',
            ],
        ];
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    public static function getProtocols(): array
    {
        return [
            'ssh'    => 'SSH',
            'rdp'    => 'RDP (Remote Desktop)',
            'vnc'    => 'VNC',
            'telnet' => 'Telnet',
        ];
    }

    public static function getResolutions(): array
    {
        return [
            'auto'      => __('Auto (fit viewer)', 'guacamode'),
            '1280x720'  => '1280×720 (HD)',
            '1366x768'  => '1366×768 (HD+)',
            '1600x900'  => '1600×900',
            '1920x1080' => '1920×1080 (Full HD)',
            '2560x1440' => '2560×1440 (QHD)',
        ];
    }

    public static function getFontSizes(): array
    {
        return [
            10 => '10 pt',
            11 => '11 pt',
            12 => '12 pt',
            13 => '13 pt',
            14 => '14 pt (' . __('default', 'guacamode') . ')',
            16 => '16 pt',
            18 => '18 pt',
            20 => '20 pt',
            24 => '24 pt',
        ];
    }

    public static function getDefaultPort(string $protocol): int
    {
        return match ($protocol) {
            'rdp'    => 3389,
            'ssh'    => 22,
            'vnc'    => 5900,
            'telnet' => 23,
            default  => 0,
        };
    }

    public static function getDefaultPorts(): array
    {
        return ['ssh' => 22, 'rdp' => 3389, 'vnc' => 5900, 'telnet' => 23];
    }
}
