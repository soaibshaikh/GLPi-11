<?php
// Altnix - Files Replicated
namespace GlpiPlugin\Guacamode;

use CommonDBTM;
use CommonGLPI;
use Config as GlpiConfig;
use Dropdown;
use GLPIKey;
use Html;
use Session;
use Toolbox;

class Config extends CommonDBTM
{
    protected static $notable = true;

    // ── GLPI tab integration (Setup > General) ───────────────────────────────

    public static function getTypeName($nb = 0)
    {
        return __('Guacamode', 'guacamode');
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof GlpiConfig && Session::haveRight('config', UPDATE)) {
            return self::createTabEntry(__('Guacamode', 'guacamode'), 0, $item::getType(), 'ti ti-plug');
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof GlpiConfig) {
            (new self())->showConfigForm();
        }
        return true;
    }

    // ── Config page ───────────────────────────────────────────────────────────

    public function showConfigForm(string $form_action = ''): bool
    {
        if (!Session::haveRight('config', UPDATE)) {
            return false;
        }

        $cfg        = GlpiConfig::getConfigurationValues('plugin:Guacamode');
        $action_url = $form_action !== ''
            ? htmlspecialchars($form_action)
            : htmlspecialchars(Toolbox::getItemTypeFormURL('Config'));
        $pw_set     = !empty($cfg['guacamole_password']);
        $tab_id     = 'guacamode-cfg-server-' . mt_rand();

        ?>
        <div class="d-flex card-tabs flex-column flex-md-row vertical">

            <!-- ── LEFT SIDEBAR (same classes as GLPI native tabs) ─────────── -->
            <ul class="nav nav-tabs flex-row flex-md-column d-none d-md-block"
                style="min-width: 200px" role="tablist">
                <li class="nav-item ms-0">
                    <a class="nav-link justify-content-between pe-1 active"
                       data-bs-toggle="tab"
                       href="#<?= $tab_id ?>"
                       data-bs-target="#<?= $tab_id ?>"
                       role="tab">
                        <span class="d-flex align-items-center">
                            <i class="ti ti-server me-2"></i>
                            <?= __('Guacamole Server', 'guacamode') ?>
                        </span>
                    </a>
                </li>
            </ul>

            <!-- ── RIGHT CONTENT ───────────────────────────────────────────── -->
            <div class="tab-content p-2 flex-grow-1 card border-start-0" style="min-height: 150px">
                <div class="tab-pane fade show active" role="tabpanel" id="<?= $tab_id ?>">

                    <form name="guacamode_config_form" action="<?= $action_url ?>" method="post"
                          data-track-changes="true">
                        <input type="hidden" name="_glpi_csrf_token"
                               value="<?= htmlspecialchars(Session::getNewCSRFToken()) ?>">
                        <input type="hidden" name="config_class"   value="<?= self::class ?>">
                        <input type="hidden" name="config_context" value="plugin:Guacamode">

                        <div class="row">

                            <!-- Guacamole URL -->
                            <div class="form-field row align-items-center col-12 glpi-full-width mb-3">
                                <label class="col-form-label col-xxl-5 text-xxl-end">
                                    <?= __('Guacamole URL', 'guacamode') ?>
                                </label>
                                <div class="col-xxl-7 field-container">
                                    <?= Html::input('guacamole_url', [
                                        'value'       => $cfg['guacamole_url'] ?? '',
                                        'class'       => 'form-control',
                                        'placeholder' => 'http://your-server:8080/guacamole',
                                    ]) ?>
                                </div>
                            </div>

                            <!-- Admin Username -->
                            <div class="form-field row align-items-center col-12 glpi-full-width mb-3">
                                <label class="col-form-label col-xxl-5 text-xxl-end">
                                    <?= __('Admin Username', 'guacamode') ?>
                                </label>
                                <div class="col-xxl-7 field-container">
                                    <?= Html::input('guacamole_username', [
                                        'value' => $cfg['guacamole_username'] ?? '',
                                        'class' => 'form-control',
                                    ]) ?>
                                </div>
                            </div>

                            <!-- Admin Password -->
                            <div class="form-field row align-items-center col-12 glpi-full-width mb-3">
                                <label class="col-form-label col-xxl-5 text-xxl-end">
                                    <?= __('Admin Password', 'guacamode') ?>
                                </label>
                                <div class="col-xxl-7 field-container">
                                    <input type="password"
                                           name="guacamole_password"
                                           value=""
                                           class="form-control"
                                           autocomplete="new-password"
                                        <?= $pw_set
                                            ? 'placeholder="' . htmlspecialchars(__('(stored — leave blank to keep)', 'guacamode')) . '"'
                                            : '' ?> />
                                </div>
                            </div>

                            <!-- Data Source -->
                            <div class="form-field row align-items-center col-12 glpi-full-width mb-3">
                                <label class="col-form-label col-xxl-5 text-xxl-end">
                                    <?= __('Data Source', 'guacamode') ?>
                                </label>
                                <div class="col-xxl-7 field-container">
                                    <?php
                                    Dropdown::showFromArray('guacamole_datasource', [
                                        'mysql'      => 'MySQL / MariaDB',
                                        'postgresql' => 'PostgreSQL',
                                    ], ['value' => $cfg['guacamole_datasource'] ?? 'mysql']);
                                    ?>
                                </div>
                            </div>

                        </div><!-- /.row -->

                        <div class="card-footer mx-n2 d-flex">
                            <button type="submit" name="update" value="1" class="ms-auto btn btn-primary">
                                <i class="ti ti-device-floppy"></i>
                                <span><?= _sx('button', 'Save') ?></span>
                            </button>
                        </div>

                    </form>

                </div><!-- /.tab-pane -->
            </div><!-- /.tab-content -->

        </div><!-- /.card-tabs -->
        <?php

        return true;
    }

    // ── Config value helpers ──────────────────────────────────────────────────

    public static function configUpdate(array $input): array
    {
        $key = new GLPIKey();
        if (!empty($input['guacamole_password'])) {
            $input['guacamole_password'] = $key->encrypt($input['guacamole_password']);
        } else {
            $existing = GlpiConfig::getConfigurationValues('plugin:Guacamode');
            $input['guacamole_password'] = $existing['guacamole_password'] ?? '';
        }
        return $input;
    }

    public static function getGuacamoleSettings(): array
    {
        $cfg = GlpiConfig::getConfigurationValues('plugin:Guacamode');
        $key = new GLPIKey();
        return [
            'url'        => rtrim($cfg['guacamole_url'] ?? '', '/'),
            'username'   => $cfg['guacamole_username'] ?? '',
            'password'   => !empty($cfg['guacamole_password']) ? $key->decrypt($cfg['guacamole_password']) : '',
            'datasource' => $cfg['guacamole_datasource'] ?? 'mysql',
        ];
    }
}
