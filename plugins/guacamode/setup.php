<?php

use Glpi\Plugin\Hooks;
use GlpiPlugin\Guacamode\Config;
use GlpiPlugin\Guacamode\Connection;
use GlpiPlugin\Guacamode\Profile;

define('PLUGIN_GUACAMODE_VERSION', '1.0.0');
define('PLUGIN_GUACAMODE_MIN_GLPI', '11.0.0');
define('PLUGIN_GUACAMODE_MAX_GLPI', '11.0.99');

/**
 * Init hooks of the plugin.
 * REQUIRED
 */
function plugin_init_guacamode(): void
{
    global $PLUGIN_HOOKS, $DB;

    $PLUGIN_HOOKS['csrf_compliant']['guacamode'] = true;

    Plugin::registerClass(Config::class,     ['addtabon' => [\Config::class]]);
    Plugin::registerClass(Connection::class);
    Plugin::registerClass(Profile::class,    ['addtabon' => [\Profile::class]]);

    $PLUGIN_HOOKS['menu_toadd']['guacamode'] = ['tools' => Connection::class];

    // Config page link in the Plugin Manager (only for users who can update config)
    if (Session::haveRight('config', UPDATE)) {
        $PLUGIN_HOOKS['config_page']['guacamode'] = 'front/config.php';
    }

    $PLUGIN_HOOKS[Hooks::ADD_CSS]['guacamode']        = 'guacamode.css';
    $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['guacamode'] = 'guacamode.js';

    // Safety net: runs once per request.
    // Repairs a missing table or missing rights rows (e.g. after a manual file-copy
    // without using the Plugin Manager install button).
    static $healed = false;
    if (!$healed && isset($DB) && $DB instanceof DBmysql) {
        $healed = true;
        guacamode_ensure_installed($DB);
    }
}

/**
 * Ensures the DB table and rights rows exist.
 * Does nothing if everything is already in place.
 */
function guacamode_ensure_installed(DBmysql $DB): void
{
    // Table missing → full install
    if (!$DB->tableExists('glpi_plugin_guacamode_connections')) {
        include_once __DIR__ . '/hook.php';
        plugin_guacamode_install();
        return;
    }

    // Rights rows missing for our right name → re-run rights portion of install
    $has_rows = false;
    foreach ($DB->request([
        'SELECT' => ['id'],
        'FROM'   => 'glpi_profilerights',
        'WHERE'  => ['name' => Connection::$rightname],
        'LIMIT'  => 1,
    ]) as $_) {
        $has_rows = true;
    }

    if (!$has_rows) {
        include_once __DIR__ . '/hook.php';
        plugin_guacamode_install();
    }
}

/**
 * Get the name and the version of the plugin.
 * REQUIRED
 */
function plugin_version_guacamode(): array
{
    return [
        'name'         => 'Guacamode',
        'version'      => PLUGIN_GUACAMODE_VERSION,
        'author'       => 'Guacamode',
        'license'      => 'GPLv2+',
        'homepage'     => '',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_GUACAMODE_MIN_GLPI,
                'max' => PLUGIN_GUACAMODE_MAX_GLPI,
            ],
        ],
    ];
}

/**
 * Check prerequisites before install.
 */
function plugin_guacamode_check_prerequisites(): bool
{
    if (version_compare(GLPI_VERSION, PLUGIN_GUACAMODE_MIN_GLPI, 'lt')) {
        echo sprintf('This plugin requires GLPI %s or newer.', PLUGIN_GUACAMODE_MIN_GLPI);
        return false;
    }
    if (version_compare(GLPI_VERSION, PLUGIN_GUACAMODE_MAX_GLPI, 'ge')) {
        echo sprintf('This plugin requires GLPI lower than %s.', PLUGIN_GUACAMODE_MAX_GLPI);
        return false;
    }
    return true;
}

/**
 * Check configuration process.
 */
function plugin_guacamode_check_config(bool $_verbose = false): bool
{
    return true;
}
