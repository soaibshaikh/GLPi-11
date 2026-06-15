<?php

use GlpiPlugin\Guacamode\Connection;

include(__DIR__ . '/../../../inc/includes.php');

if (!Session::haveRight(Connection::$rightname, READ)) {
    Html::header(Connection::getMenuName(), $_SERVER['PHP_SELF'], 'tools', Connection::class);
    echo "<div class='alert alert-warning m-3'>";
    echo "<i class='ti ti-lock me-2'></i>";
    echo "<strong>" . __('Access denied', 'guacamode') . "</strong><br>";
    echo __('You do not have permission to use Remote Access. Please ask your Super-Admin to grant you rights via Administration → Profiles.', 'guacamode');
    echo "</div>";
    Html::footer();
    exit;
}

// Pass Connection::class as the active type so GLPI 11 renders
// the Add (+) and Search icons in the header bar automatically.
Html::header(
    Connection::getMenuName(),
    $_SERVER['PHP_SELF'],
    'tools',
    Connection::class
);

Search::show(Connection::class);

Html::footer();
