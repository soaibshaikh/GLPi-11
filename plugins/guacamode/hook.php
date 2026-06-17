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

use GlpiPlugin\Guacamode\Connection;
/**
 * Plugin install process
 */
function plugin_guacamode_install(): bool
{
    global $DB;

    $default_charset   = DBConnection::getDefaultCharset();
    $default_collation = DBConnection::getDefaultCollation();
    $default_key_sign  = DBConnection::getDefaultPrimaryKeySignOption();

    // Create connections table
    if (!$DB->tableExists('glpi_plugin_guacamode_connections')) {
        $DB->doQuery("CREATE TABLE `glpi_plugin_guacamode_connections` (
            `id`                  int {$default_key_sign} NOT NULL AUTO_INCREMENT,
            `name`                varchar(255) DEFAULT NULL,
            `comment`             text,
            `protocol`            varchar(20)  NOT NULL DEFAULT 'ssh',
            `hostname`            varchar(255) DEFAULT NULL,
            `port`                int          DEFAULT NULL,
            `username`            varchar(255) DEFAULT NULL,
            `password`            varchar(255) DEFAULT NULL,
            `domain`              varchar(255) DEFAULT NULL,
            `resolution`          varchar(20)  NOT NULL DEFAULT 'auto',
            `font_size`           tinyint unsigned NOT NULL DEFAULT '14',
            `guac_connection_id`  varchar(64)  DEFAULT NULL,
            `is_deleted`          tinyint      NOT NULL DEFAULT '0',
            `entities_id`         int {$default_key_sign} NOT NULL DEFAULT '0',
            `is_recursive`        tinyint      NOT NULL DEFAULT '0',
            `date_creation`       timestamp    NULL DEFAULT NULL,
            `date_mod`            timestamp    NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `name`        (`name`),
            KEY `entities_id` (`entities_id`),
            KEY `is_deleted`  (`is_deleted`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;");
    }

    // Profile rights — wipe stale rows, then assign by profile name:
    //   Super-Admin, Admin → ALLSTANDARDRIGHT
    //   Technician         → READ
    //   everyone else      → 0
    $DB->delete('glpi_profilerights', ['name' => Connection::$rightname]);

    foreach ($DB->request(['SELECT' => ['id', 'name', 'interface'], 'FROM' => 'glpi_profiles']) as $profile) {
        if ($profile['interface'] !== 'central') {
            continue;
        }
        $pid  = (int) $profile['id'];
        $name = $profile['name'];

        if (in_array($name, ['Super-Admin', 'Admin'], true)) {
            $rights = ALLSTANDARDRIGHT;
        } elseif ($name === 'Technician') {
            $rights = READ;
        } else {
            $rights = 0;
        }

        $DB->insert('glpi_profilerights', [
            'profiles_id' => $pid,
            'name'        => Connection::$rightname,
            'rights'      => $rights,
        ]);
    }

    // Config defaults (existing values are preserved)
    $existing = Config::getConfigurationValues('plugin:Guacamode');
    Config::setConfigurationValues('plugin:Guacamode', [
        'guacamole_url'        => $existing['guacamole_url']        ?? '',
        'guacamole_username'   => $existing['guacamole_username']   ?? '',
        'guacamole_password'   => $existing['guacamole_password']   ?? '',
        'guacamole_datasource' => $existing['guacamole_datasource'] ?? 'postgresql',
    ]);

    return true;
}

/**
 * Plugin uninstall process
 */
function plugin_guacamode_uninstall(): bool
{
    global $DB;

    if ($DB->tableExists('glpi_plugin_guacamode_connections')) {
        $DB->doQuery('DROP TABLE `glpi_plugin_guacamode_connections`');
    }

    $DB->delete('glpi_profilerights', ['name' => Connection::$rightname]);

    $config = new Config();
    $config->deleteConfigurationValues('plugin:Guacamode', [
        'guacamole_url', 'guacamole_username', 'guacamole_password', 'guacamole_datasource',
    ]);

    return true;
}
