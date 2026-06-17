<?php

/**
 * -------------------------------------------------------------------------
 * guacamode plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * MIT License
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 * SOFTWARE.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2026 by the guacamode plugin team.
 * @license   MIT https://opensource.org/licenses/mit-license.php
 * @link      https://github.com/pluginsGLPI/guacamode
 * -------------------------------------------------------------------------
 */

use Glpi\Plugin\Hooks;
use GlpiPlugin\Guacamode\Config;
use GlpiPlugin\Guacamode\Connection;
use GlpiPlugin\Guacamode\Profile;

/** @phpstan-ignore theCodingMachineSafe.function (safe to assume this isn't already defined) */
define('PLUGIN_GUACAMODE_VERSION', '0.0.1');

// Minimal GLPI version, inclusive
/** @phpstan-ignore theCodingMachineSafe.function (safe to assume this isn't already defined) */
define("PLUGIN_GUACAMODE_MIN_GLPI_VERSION", "11.0.0");

// Maximum GLPI version, exclusive
/** @phpstan-ignore theCodingMachineSafe.function (safe to assume this isn't already defined) */
define("PLUGIN_GUACAMODE_MAX_GLPI_VERSION", "11.0.99");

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
        guacamode_migrate($DB);
    }
}

/**
 * Runs column migrations for existing installs (safe no-op when already up to date).
 */
function guacamode_migrate(DBmysql $DB): void
{
    if (!$DB->tableExists('glpi_plugin_guacamode_connections')) {
        return;
    }
    // v1.1.0: resolution preset field
    if (!$DB->fieldExists('glpi_plugin_guacamode_connections', 'resolution')) {
        $DB->doQuery("ALTER TABLE `glpi_plugin_guacamode_connections`
            ADD COLUMN `resolution` varchar(20) NOT NULL DEFAULT 'auto' AFTER `domain`");
    }
    // v1.1.1: font size for SSH/Telnet terminals
    if (!$DB->fieldExists('glpi_plugin_guacamode_connections', 'font_size')) {
        $DB->doQuery("ALTER TABLE `glpi_plugin_guacamode_connections`
            ADD COLUMN `font_size` tinyint unsigned NOT NULL DEFAULT '14' AFTER `resolution`");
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
 * Get the name and the version of the plugin
 * REQUIRED
 *
 * @return array{
 *      name: string,
 *      version: string,
 *      author: string,
 *      license: string,
 *      homepage: string,
 *      requirements: array{
 *          glpi: array{
 *              min: string,
 *              max: string,
 *          }
 *      }
 * }
 */
function plugin_version_guacamode(): array
{
    return [
        'name'           => 'guacamode',
        'version'        => PLUGIN_GUACAMODE_VERSION,
        'author'         => '<a href="http://www.altnix.com">Altnix</a>',
        'license'        => '',
        'homepage'       => '',
        'requirements'   => [
            'glpi' => [
                'min' => PLUGIN_GUACAMODE_MIN_GLPI_VERSION,
                'max' => PLUGIN_GUACAMODE_MAX_GLPI_VERSION,
            ],
        ],
    ];
}

/**
 * Check pre-requisites before install
 * OPTIONAL
 */
function plugin_guacamode_check_prerequisites(): bool
{
    if (version_compare(GLPI_VERSION, PLUGIN_GUACAMODE_MIN_GLPI_VERSION, 'lt')) {
        echo sprintf('This plugin requires GLPI %s or newer.', PLUGIN_GUACAMODE_MIN_GLPI_VERSION);
        return false;
    }
    if (version_compare(GLPI_VERSION, PLUGIN_GUACAMODE_MAX_GLPI_VERSION, 'ge')) {
        echo sprintf('This plugin requires GLPI lower than %s.', PLUGIN_GUACAMODE_MAX_GLPI_VERSION);
        return false;
    }
    return true;
}

/**
 * Check configuration process
 * OPTIONAL
 *
 * @param bool $verbose Whether to display message on failure. Defaults to false.
 */
function plugin_guacamode_check_config(bool $verbose = false): bool
{
    // Your configuration check
    return true;

    // Example:
    // if ($verbose) {
    //    echo __('Installed / not configured', 'guacamode');
    // }
    // return false;
}
