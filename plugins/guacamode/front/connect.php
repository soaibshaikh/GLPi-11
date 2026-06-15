<?php

use GlpiPlugin\Guacamode\Config;
use GlpiPlugin\Guacamode\Connection;

include(__DIR__ . '/../../../inc/includes.php');

global $CFG_GLPI;

Session::checkRight(Connection::$rightname, READ);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    throw new \Glpi\Exception\Http\BadRequestHttpException('Invalid connection ID');
}

$connection = new Connection();
if (!$connection->getFromDB($id)) {
    throw new \Glpi\Exception\Http\NotFoundHttpException('Connection not found');
}

$guac_settings  = Config::getGuacamoleSettings();
$guacamole_url  = $guac_settings['url'];

if (empty($guacamole_url)) {
    Html::header(Connection::getMenuName(), $_SERVER['PHP_SELF'], 'tools', Connection::class);
    echo "<div class='alert alert-warning mx-3 mt-3'>";
    echo "<i class='ti ti-alert-triangle me-2'></i>";
    echo __('Guacamole server URL is not configured. Please configure it in Setup > General > Guacamode.', 'guacamode');
    echo "</div>";
    Html::footer();
    exit;
}

// Pre-compute all values used in inline JS so $CFG_GLPI is not needed after the PHP block
$ws_url          = (string)preg_replace('/^http(s?):\/\//', 'ws$1://', $guacamole_url);
$ajax_url        = $CFG_GLPI['root_doc'] . '/plugins/guacamode/ajax/get_token.php';
$conn_name       = htmlspecialchars($connection->fields['name'] ?? '');
$conn_protocol   = htmlspecialchars(strtoupper($connection->fields['protocol'] ?? ''));
$conn_host_port  = htmlspecialchars(($connection->fields['hostname'] ?? '') . ':' . (int)($connection->fields['port'] ?? 0));

Html::header(
    __('Remote Access', 'guacamode') . ' — ' . $conn_name,
    $_SERVER['PHP_SELF'],
    'tools',
    Connection::class
);
?>
<div id="guacamode-connect-page" class="container-fluid p-0" style="height:calc(100vh - 60px); display:flex; flex-direction:column;">

    <div id="guacamode-toolbar" class="d-flex align-items-center px-3 py-2 bg-dark text-white flex-shrink-0" style="height:48px; gap:10px;">
        <i class="ti ti-desktop fs-5"></i>
        <strong><?= $conn_name ?></strong>
        <span class="badge bg-info text-dark"><?= $conn_protocol ?></span>
        <span class="text-secondary small"><?= $conn_host_port ?></span>
        <span id="guacamode-status" class="ms-auto badge bg-warning text-dark">
            <i class="ti ti-loader-2 me-1"></i><?= __('Connecting…', 'guacamode') ?>
        </span>
        <button id="guacamode-fullscreen" class="btn btn-sm btn-outline-light" title="<?= __('Fullscreen', 'guacamode') ?>">
            <i class="ti ti-maximize"></i>
        </button>
        <button id="guacamode-disconnect" class="btn btn-sm btn-outline-danger" title="<?= __('Disconnect', 'guacamode') ?>">
            <i class="ti ti-plug-x"></i>
        </button>
    </div>

    <div id="guacamode-display-wrapper" style="flex:1; overflow:auto; background:#1a1a1a; display:flex; align-items:center; justify-content:center; min-height:0;">
        <div id="guacamode-display"></div>
        <div id="guacamode-error" class="alert alert-danger m-4 d-none" style="max-width:600px; position:absolute;">
            <i class="ti ti-alert-circle me-2"></i><span id="guacamode-error-text"></span>
        </div>
    </div>

</div>

<script>
(function () {
    'use strict';

    var CONNECTION_ID   = <?= (int)$id ?>;
    var GUACAMOLE_URL   = <?= json_encode($guacamole_url) ?>;
    var WS_URL          = <?= json_encode($ws_url) ?>;
    var AJAX_URL        = <?= json_encode($ajax_url) ?>;

    var statusEl  = document.getElementById('guacamode-status');
    var displayEl = document.getElementById('guacamode-display');
    var errorEl   = document.getElementById('guacamode-error');
    var errorText = document.getElementById('guacamode-error-text');

    function setStatus(label, type, icon) {
        statusEl.innerHTML = '<i class="ti ti-' + (icon || 'info-circle') + ' me-1"></i>' + label;
        statusEl.className = 'ms-auto badge bg-' + type + (type === 'warning' || type === 'info' ? ' text-dark' : '');
    }

    function showError(msg) {
        errorEl.classList.remove('d-none');
        errorText.textContent = msg;
        setStatus('Error', 'danger', 'alert-circle');
    }

    // Step 1: fetch Guacamole auth token + connection ID from our PHP proxy
    setStatus('Connecting…', 'warning', 'loader-2');

    fetch(AJAX_URL + '?connection_id=' + CONNECTION_ID, {
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
        .then(function (r) {
            if (!r.ok) {
                return r.text().then(function (body) {
                    throw new Error('HTTP ' + r.status + ': ' + body.substring(0, 200));
                });
            }
            return r.json();
        })
        .then(function (data) {
            if (data.error) {
                showError(data.error);
                return;
            }
            setStatus('Loading client…', 'info', 'loader-2');
            loadGuacamoleClient(data.auth_token, data.connection_id, data.datasource);
        })
        .catch(function (err) {
            showError('Failed to get session token: ' + err.message);
        });

    // Step 2: dynamically load guacamole-common-js from the Guacamole server
    function loadGuacamoleClient(authToken, guacConnId, datasource) {
        var script = document.createElement('script');
        script.src = GUACAMOLE_URL + '/guacamole-common-js/all.min.js';
        script.onerror = function () {
            showError(
                'Could not load guacamole-common-js from ' + GUACAMOLE_URL + '/guacamole-common-js/all.min.js — ' +
                'verify that your Guacamole server is reachable from this browser.'
            );
        };
        script.onload = function () { startSession(authToken, guacConnId, datasource); };
        document.head.appendChild(script);
    }

    function startSession(authToken, guacConnId, datasource) {
        var params = [
            'token='            + encodeURIComponent(authToken),
            'GUAC_DATA_SOURCE=' + encodeURIComponent(datasource || 'postgresql'),
            'GUAC_ID='          + encodeURIComponent(guacConnId),
            'GUAC_TYPE=c'
        ].join('&');

        var tunnel = new Guacamole.WebSocketTunnel(WS_URL + '/websocket-tunnel');
        var client = new Guacamole.Client(tunnel);
        var display = client.getDisplay();

        displayEl.appendChild(display.getElement());

        client.onerror = function (status) {
            showError('Connection error: ' + (status.message || ('code ' + status.code)));
        };

        tunnel.onstatechange = function (state) {
            if (state === 1) {          // OPEN
                setStatus('Connected', 'success', 'plug-connected');
            } else if (state === 2) {   // CLOSED
                setStatus('Disconnected', 'secondary', 'plug-x');
            }
        };

        client.connect(params);

        // Mouse
        var mouse = new Guacamole.Mouse(display.getElement());
        mouse.onEach(['mousedown','mouseup','mousemove'], function (e) {
            client.sendMouseState(e.state, true);
        });

        // Keyboard
        var keyboard = new Guacamole.Keyboard(document);
        keyboard.onkeydown = function (k) { client.sendKeyEvent(1, k); };
        keyboard.onkeyup   = function (k) { client.sendKeyEvent(0, k); };

        // Touch
        var touch = new Guacamole.Mouse.TouchDevice(display.getElement());
        touch.onEach(['mousedown','mouseup','mousemove'], function (e) {
            client.sendMouseState(e.state, true);
        });

        // Responsive resize
        var wrapper = document.getElementById('guacamode-display-wrapper');
        function resizeDisplay() {
            var w = wrapper ? wrapper.clientWidth : 0;
            var h = wrapper ? wrapper.clientHeight : 0;
            if (w > 0 && h > 0 && display.getWidth() > 0) {
                display.scale(Math.min(w / display.getWidth(), h / display.getHeight()));
            }
        }
        window.addEventListener('resize', resizeDisplay);
        setTimeout(resizeDisplay, 500);

        // Fullscreen
        document.getElementById('guacamode-fullscreen').addEventListener('click', function () {
            if (!document.fullscreenElement) {
                wrapper.requestFullscreen && wrapper.requestFullscreen();
            } else {
                document.exitFullscreen && document.exitFullscreen();
            }
        });

        // Disconnect
        document.getElementById('guacamode-disconnect').addEventListener('click', function () {
            client.disconnect();
        });

        // Clipboard: remote → local
        client.onclipboard = function (stream, mimetype) {
            if (mimetype === 'text/plain') {
                var reader = new Guacamole.StringReader(stream);
                var buf = '';
                reader.ontext = function (t) { buf += t; };
                reader.onend  = function () { navigator.clipboard && navigator.clipboard.writeText(buf); };
            }
        };

        // Clipboard: local → remote
        document.addEventListener('paste', function (e) {
            var text = (e.clipboardData || window.clipboardData).getData('text');
            if (text) {
                var stream = client.createClipboardStream('text/plain');
                var writer = new Guacamole.StringWriter(stream);
                writer.sendText(text);
                writer.sendEnd();
            }
        });
    }

}());
</script>
<?php
Html::footer();
