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

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= __('Remote Access', 'guacamode') . ' - ' . $conn_name ?></title>
    <style>
        html, body { width: 100%; height: 100%; margin: 0; overflow: hidden; background: #000; }
        body { font-family: Arial, Helvetica, sans-serif; }
        #guacamode-connect-page { width: 100vw; height: 100vh; display: flex; flex-direction: column; }
        #guacamode-toolbar { height: 42px; display: flex; align-items: center; gap: 10px; padding: 0 12px; background: #111827; color: #fff; flex-shrink: 0; box-sizing: border-box; }
        #guacamode-toolbar strong { font-size: 14px; }
        #guacamode-toolbar .badge { border-radius: 4px; padding: 3px 7px; font-size: 12px; }
        #guacamode-toolbar .bg-info { background: #7dd3fc; color: #111827; }
        #guacamode-toolbar .bg-warning { background: #facc15; color: #111827; }
        #guacamode-toolbar .bg-success { background: #22c55e; color: #052e16; }
        #guacamode-toolbar .bg-secondary { background: #6b7280; color: #fff; }
        #guacamode-toolbar .bg-danger { background: #dc2626; color: #fff; }
        #guacamode-status { margin-left: auto; }
        #guacamode-toolbar button { border: 1px solid #6b7280; border-radius: 4px; background: transparent; color: #fff; padding: 5px 9px; cursor: pointer; }
        #guacamode-disconnect { border-color: #dc2626; color: #fecaca; }
        #guacamode-display-wrapper { flex: 1; min-height: 0; overflow: hidden; background: #000; position: relative; }
        #guacamode-display { position: absolute; inset: 0; overflow: hidden; background: #000; }
        #guacamode-error { position: absolute; z-index: 10; margin: 16px; max-width: 600px; padding: 12px; background: #fee2e2; color: #7f1d1d; border-radius: 4px; }
        .d-none { display: none; }
    </style>
</head>
<body>
<div id="guacamode-connect-page">

    <div id="guacamode-toolbar">
        <strong><?= $conn_name ?></strong>
        <span class="badge bg-info text-dark"><?= $conn_protocol ?></span>
        <span><?= $conn_host_port ?></span>
        <span id="guacamode-status" class="ms-auto badge bg-warning text-dark">
            <?= __('Connecting…', 'guacamode') ?>
        </span>
        <button id="guacamode-fullscreen" title="<?= __('Fullscreen', 'guacamode') ?>">Fullscreen</button>
        <button id="guacamode-disconnect" title="<?= __('Disconnect', 'guacamode') ?>">Disconnect</button>
    </div>

    <div id="guacamode-display-wrapper">
        <div id="guacamode-display"></div>
        <div id="guacamode-error" class="d-none">
            <span id="guacamode-error-text"></span>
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
    var wrapper   = document.getElementById('guacamode-display-wrapper');

    function setStatus(label, type, icon) {
        statusEl.innerHTML = label;
        statusEl.className = 'ms-auto badge bg-' + type + (type === 'warning' || type === 'info' ? ' text-dark' : '');
    }

    function showError(msg) {
        errorEl.classList.remove('d-none');
        errorText.textContent = msg;
        setStatus('Error', 'danger', 'alert-circle');
    }

    // Bug 1: clear the canvas so a blank area is shown after disconnect
    function clearDisplay() {
        if (displayEl) displayEl.innerHTML = '';
    }

    // Step 1: fetch Guacamole auth token; Bug 2: pass viewer dims for auto-resolution
    setStatus('Connecting…', 'warning', 'loader-2');

    var w = wrapper ? wrapper.clientWidth  : 0;
    var h = wrapper ? wrapper.clientHeight : 0;
    var tokenUrl = AJAX_URL + '?connection_id=' + CONNECTION_ID;
    if (w > 100 && h > 100) tokenUrl += '&width=' + w + '&height=' + h;

    fetch(tokenUrl, {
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
        var initialW = wrapper ? wrapper.clientWidth  : window.innerWidth;
        var initialH = wrapper ? wrapper.clientHeight : window.innerHeight;
        var params = [
            'token='            + encodeURIComponent(authToken),
            'GUAC_DATA_SOURCE=' + encodeURIComponent(datasource || 'postgresql'),
            'GUAC_ID='          + encodeURIComponent(guacConnId),
            'GUAC_TYPE=c',
            'GUAC_WIDTH='       + encodeURIComponent(initialW),
            'GUAC_HEIGHT='      + encodeURIComponent(initialH),
            'GUAC_DPI=96',
            'GUAC_AUDIO='       + encodeURIComponent('audio/L8'),
            'GUAC_AUDIO='       + encodeURIComponent('audio/L16')
        ].join('&');

        var tunnel  = new Guacamole.WebSocketTunnel(WS_URL + '/websocket-tunnel');
        var client  = new Guacamole.Client(tunnel);
        client.onaudio = function (stream, mimetype) {
            var player = Guacamole.AudioPlayer.getInstance(stream, mimetype);
            if (player) {
                return player;
            }
            stream.sendAck('Unsupported audio mimetype', Guacamole.Status.Code.UNSUPPORTED);
            return null;
        };
        var display = client.getDisplay();

        clearDisplay(); // Bug 1: clear any previous canvas before attaching new one
        displayEl.appendChild(display.getElement());
        var displayElement = display.getElement();
        displayElement.style.transformOrigin = '0 0';
        displayElement.style.position = 'absolute';
        displayElement.style.left = '0';
        displayElement.style.top = '0';
        displayElement.style.overflow = 'hidden';

        client.onerror = function (status) {
            showError('Connection error: ' + (status.message || ('code ' + status.code)));
            clearDisplay(); // Bug 1: clear on error
        };

        tunnel.onstatechange = function (state) {
            if (state === 1) {          // OPEN
                setStatus('Connected', 'success', 'plug-connected');
                resizeDisplay();
            } else if (state === 2) {   // CLOSED
                setStatus('Disconnected', 'secondary', 'plug-x');
                clearDisplay(); // Bug 1: clear stale canvas on close
            }
        };

        client.connect(params);

        // Mouse
        var mouse = new Guacamole.Mouse(display.getElement());
        mouse.onEach(['mousedown','mouseup','mousemove'], function (e) {
            client.sendMouseState(e.state, true);
        });

        // Bug 4: only forward keys when no GLPI/page input field has focus
        var keyboard = new Guacamole.Keyboard(document);
        keyboard.onkeydown = function (k) {
            var el = document.activeElement;
            if (el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' ||
                       el.tagName === 'SELECT' || el.isContentEditable)) return;
            client.sendKeyEvent(1, k);
        };
        keyboard.onkeyup = function (k) {
            var el = document.activeElement;
            if (el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' ||
                       el.tagName === 'SELECT' || el.isContentEditable)) return;
            client.sendKeyEvent(0, k);
        };

        // Touch
        var touch = new Guacamole.Mouse.TouchDevice(display.getElement());
        touch.onEach(['mousedown','mouseup','mousemove'], function (e) {
            client.sendMouseState(e.state, true);
        });

        // Responsive resize — sendSize tells Guacamole to resize the remote canvas to fill
        // the viewer exactly; scale() handles the brief visual gap before the remote responds.
        // We compare display size vs viewer size instead of tracking "last sent": if they
        // don't match, sendSize is retried. This handles the case where the first sendSize
        // fires before the Guacamole client is fully connected and is silently dropped.
        var lastWindowW = 0, lastWindowH = 0;
        function resizeDisplay() {
            var cw = wrapper ? wrapper.clientWidth  : 0;
            var ch = wrapper ? wrapper.clientHeight : 0;
            if (!cw || !ch) return;

            var dw = display.getWidth(), dh = display.getHeight();

            var windowChanged  = (cw !== lastWindowW || ch !== lastWindowH);
            var displayMismatch = (Math.abs(dw - cw) > 5 || Math.abs(dh - ch) > 5 || dw === 0);
            if (windowChanged || displayMismatch) {
                lastWindowW = cw; lastWindowH = ch;
                client.sendSize(cw, ch);
            }

            display.scale(1);
            displayElement.style.width = cw + 'px';
            displayElement.style.height = ch + 'px';
        }
        display.onresize = function () { resizeDisplay(); };
        window.addEventListener('resize', resizeDisplay);
        setTimeout(resizeDisplay, 100);
        setTimeout(resizeDisplay, 300);
        setTimeout(resizeDisplay, 700);
        setTimeout(resizeDisplay, 1500);
        setTimeout(resizeDisplay, 3000);

        // Fullscreen — target the whole page container so the toolbar + Disconnect stay visible
        var connectPage = document.getElementById('guacamode-connect-page');
        document.getElementById('guacamode-fullscreen').addEventListener('click', function () {
            if (!document.fullscreenElement) {
                (connectPage || document.documentElement).requestFullscreen().catch(function () {});
            } else {
                document.exitFullscreen && document.exitFullscreen();
            }
        });
        document.addEventListener('fullscreenchange', function () {
            setTimeout(resizeDisplay, 150);
        });

        // Disconnect — Bug 1: clear canvas on manual disconnect
        document.getElementById('guacamode-disconnect').addEventListener('click', function () {
            client.disconnect();
            clearDisplay();
            setStatus('Disconnected', 'secondary', 'plug-x');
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
        document.addEventListener('paste', function (evt) {
            var text = (evt.clipboardData || window.clipboardData).getData('text');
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
</body>
</html>
