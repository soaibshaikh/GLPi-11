<?php

use GlpiPlugin\Guacamode\Connection;

include(__DIR__ . '/../../../inc/includes.php');

Session::checkLoginUser();

// Determine required right from the action being attempted
$required = READ;
if (isset($_POST['add']))    $required = CREATE;
if (isset($_POST['update'])) $required = UPDATE;
if (isset($_POST['delete'])) $required = DELETE;
if (isset($_POST['purge']))  $required = PURGE;

if (!Session::haveRight(Connection::$rightname, $required)) {
    Html::header(Connection::getMenuName(), $_SERVER['PHP_SELF'], 'tools', Connection::class);
    echo "<div class='alert alert-warning m-3'>";
    echo "<i class='ti ti-lock me-2'></i>";
    echo "<strong>" . __('Access denied', 'guacamode') . "</strong><br>";
    echo __('You do not have permission to perform this action. Please ask your Super-Admin to grant you rights via Administration → Profiles.', 'guacamode');
    echo "</div>";
    Html::footer();
    exit;
}

$connection = new Connection();

if (isset($_POST['add'])) {
    Session::checkRight(Connection::$rightname, CREATE);
    $newid = $connection->add($_POST);
    Html::redirect(Connection::getFormURL() . '?id=' . $newid);
} elseif (isset($_POST['update'])) {
    Session::checkRight(Connection::$rightname, UPDATE);
    $connection->update($_POST);
    Html::back();
} elseif (isset($_POST['delete'])) {
    Session::checkRight(Connection::$rightname, DELETE);
    $connection->delete($_POST);
    Html::redirect(Connection::getSearchURL());
} elseif (isset($_POST['purge'])) {
    Session::checkRight(Connection::$rightname, PURGE);
    $connection->delete($_POST, true);
    Html::redirect(Connection::getSearchURL());
}

Html::header(
    Connection::getMenuName(),
    $_SERVER['PHP_SELF'],
    'tools',
    Connection::class
);

$connection->display($_GET);

Html::footer();
