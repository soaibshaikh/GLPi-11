<?php

use GlpiPlugin\Guacamode\Config;
use GlpiPlugin\Guacamode\Connection;

include(__DIR__ . '/../../../inc/includes.php');

Session::checkLoginUser();
Session::checkRight(Connection::$rightname, READ);

header('Content-Type: application/json');

$id = (int)($_GET['connection_id'] ?? $_POST['connection_id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid connection ID']);
    exit;
}

$connection = new Connection();
if (!$connection->getFromDB($id)) {
    http_response_code(404);
    echo json_encode(['error' => 'Connection not found']);
    exit;
}

$cfg           = Config::getGuacamoleSettings();
$guacamole_url = $cfg['url'];

if (empty($guacamole_url)) {
    http_response_code(503);
    echo json_encode(['error' => 'Guacamole server URL is not configured. Please visit Plugin Setup.']);
    exit;
}

// ─── Step 1: Authenticate ─────────────────────────────────────────────────────
$auth_response = guacamode_curl_post(
    $guacamole_url . '/api/tokens',
    http_build_query(['username' => $cfg['username'], 'password' => $cfg['password']]),
    ['Content-Type: application/x-www-form-urlencoded']
);

if ($auth_response === false || empty($auth_response['body'])) {
    http_response_code(502);
    echo json_encode(['error' => 'Could not reach Guacamole server. Check URL and server status.']);
    exit;
}

$token_data = json_decode($auth_response['body'], true);
if (empty($token_data['authToken'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Guacamole authentication failed. Check admin credentials in plugin settings.']);
    exit;
}

$auth_token = $token_data['authToken'];
$datasource = $token_data['dataSource'] ?? $cfg['datasource'];

// ─── Step 2: Ensure connection exists in Guacamole ───────────────────────────
$payload  = $connection->getGuacamoleConnectionPayload();
$protocol = $connection->fields['protocol'] ?? '';

// Always apply current viewer dimensions so sessions open at full available size
$client_w  = (int) ($_GET['width']  ?? 0);
$client_h  = (int) ($_GET['height'] ?? 0);
if ($client_w > 100 && $client_h > 100
    && in_array($protocol, ['rdp', 'vnc', 'ssh', 'telnet'], true)
) {
    $payload['parameters']['width']  = (string) $client_w;
    $payload['parameters']['height'] = (string) $client_h;
}
$guac_conn_id = $connection->fields['guac_connection_id'] ?? '';

if (empty($guac_conn_id)) {
    // No stored ID — try to create a new connection
    $guac_conn_id = guacamode_create_or_find(
        $guacamole_url, $datasource, $auth_token, $payload, $connection->fields['name']
    );

    if ($guac_conn_id === null) {
        http_response_code(502);
        echo json_encode(['error' => 'Failed to create or locate connection in Guacamole.']);
        exit;
    }

    $connection->update(['id' => $id, 'guac_connection_id' => $guac_conn_id]);
} else {
    // Have a stored ID — try to update it
    $put_response = guacamode_curl_put(
        $guacamole_url . '/api/session/data/' . urlencode($datasource)
            . '/connections/' . urlencode($guac_conn_id) . '?token=' . urlencode($auth_token),
        json_encode($payload),
        ['Content-Type: application/json']
    );

    $put_ok = $put_response !== false
           && $put_response['http_code'] >= 200
           && $put_response['http_code'] < 300;

    if (!$put_ok) {
        // Stale ID — clear it and recreate
        $connection->update(['id' => $id, 'guac_connection_id' => '']);

        $guac_conn_id = guacamode_create_or_find(
            $guacamole_url, $datasource, $auth_token, $payload, $connection->fields['name']
        );

        if ($guac_conn_id === null) {
            http_response_code(502);
            echo json_encode(['error' => 'Guacamole connection lost and could not be recreated.']);
            exit;
        }

        $connection->update(['id' => $id, 'guac_connection_id' => $guac_conn_id]);
    }
}

echo json_encode([
    'auth_token'    => $auth_token,
    'connection_id' => $guac_conn_id,
    'guacamole_url' => $guacamole_url,
    'datasource'    => $datasource,
]);
exit;

// ─── Helpers ──────────────────────────────────────────────────────────────────

/**
 * Try POST to create a connection.
 * If Guacamole says "already exists", find the existing connection by name and
 * PUT-update it with the current payload (so params like security/ignore-cert are applied).
 * Returns the Guacamole connection identifier, or null on failure.
 */
function guacamode_create_or_find(
    string $url,
    string $datasource,
    string $token,
    array  $payload,
    string $name
): ?string {
    $base     = $url . '/api/session/data/' . urlencode($datasource);
    $response = guacamode_curl_post(
        $base . '/connections?token=' . urlencode($token),
        json_encode($payload),
        ['Content-Type: application/json']
    );

    if ($response !== false && $response['http_code'] >= 200 && $response['http_code'] < 300) {
        $created = json_decode($response['body'], true);
        return isset($created['identifier']) ? (string) $created['identifier'] : null;
    }

    // Guacamole rejected because the name already exists — find it and update params
    if ($response !== false && strpos($response['body'] ?? '', 'already exists') !== false) {
        $existing_id = guacamode_find_by_name($url, $datasource, $token, $name);
        if ($existing_id !== null) {
            // Update the existing connection with current params (security, credentials, etc.)
            guacamode_curl_put(
                $base . '/connections/' . urlencode($existing_id) . '?token=' . urlencode($token),
                json_encode($payload),
                ['Content-Type: application/json']
            );
            return $existing_id;
        }
    }

    return null;
}

/**
 * List all Guacamole connections and return the identifier of the one matching $name.
 */
function guacamode_find_by_name(
    string $url,
    string $datasource,
    string $token,
    string $name
): ?string {
    $list = guacamode_curl_get(
        $url . '/api/session/data/' . urlencode($datasource)
            . '/connections?token=' . urlencode($token)
    );

    if ($list === false || $list['http_code'] !== 200) {
        return null;
    }

    $connections = json_decode($list['body'], true);
    if (!is_array($connections)) {
        return null;
    }

    foreach ($connections as $conn) {
        if (isset($conn['name'], $conn['identifier']) && $conn['name'] === $name) {
            return (string) $conn['identifier'];
        }
    }

    return null;
}

function guacamode_curl_get(string $url): array|false
{
    $ch = curl_init($url);
    if ($ch === false) return false;
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    return $response === false ? false : ['body' => $response, 'http_code' => $http_code];
}

function guacamode_curl_post(string $url, string $body, array $headers = []): array|false
{
    $ch = curl_init($url);
    if ($ch === false) return false;
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    return $response === false ? false : ['body' => $response, 'http_code' => $http_code];
}

function guacamode_curl_put(string $url, string $body, array $headers = []): array|false
{
    $ch = curl_init($url);
    if ($ch === false) return false;
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => 'PUT',
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    return $response === false ? false : ['body' => $response, 'http_code' => $http_code];
}
