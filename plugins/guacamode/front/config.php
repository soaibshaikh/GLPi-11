<?php

use GlpiPlugin\Guacamode\Config;

include(__DIR__ . '/../../../inc/includes.php');

global $CFG_GLPI;

Session::checkRight('config', UPDATE);

// Build a stable URL that Symfony can route correctly.
// $_SERVER['PHP_SELF'] resolves to index.php under mod_rewrite and would
// trigger GLPI's CatchInventoryAgentRequestListener on POST to '/'.
$self_url = $CFG_GLPI['root_doc'] . '/plugins/guacamode/front/config.php';

// Handle save from the standalone config page
if (!empty($_POST['update'])) {
    Session::checkRight('config', UPDATE);
    $_POST['id'] = \Config::getConfigIDForContext('core');
    (new \Config())->update($_POST);
    Session::addMessageAfterRedirect(__s('Configuration saved successfully.'), true, INFO);
    Html::redirect($self_url);
}

Html::header(
    __('Guacamode', 'guacamode'),
    $self_url,
    'config',
    'plugins'
);

(new Config())->showConfigForm($self_url);

Html::footer();
