<?php

use GlpiPlugin\Guacamode\Connection;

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
