<?php

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

define('PLUGIN_USERSTATE_VERSION', '1.1.0');
define('PLUGIN_USERSTATE_MIN_GLPI', '12.0.0');
define('PLUGIN_USERSTATE_MAX_GLPI', '12.99.99');

/**
 * Init plugin hooks and supported itemtypes.
 */
function plugin_init_userstate(): void
{
    global $PLUGIN_HOOKS;
    
    require_once __DIR__ . '/hook.php';	

    $PLUGIN_HOOKS['csrf_compliant']['userstate'] = true;

    $supportedTypes = plugin_userstate_get_supported_types();
    if (empty($supportedTypes)) {
        return;
    }

    $addHooks    = [];
    $updateHooks = [];

    foreach ($supportedTypes as $itemtype) {
        $addHooks[$itemtype]    = 'plugin_userstate_pre_item_add';
        $updateHooks[$itemtype] = 'plugin_userstate_pre_item_update';
    }

    $PLUGIN_HOOKS['pre_item_add']['userstate']    = $addHooks;
    $PLUGIN_HOOKS['pre_item_update']['userstate'] = $updateHooks;
}

/**
 * Plugin metadata for GLPI 12.
 */
function plugin_version_userstate(): array
{
    return [
        'name'           => 'UserState',
        'version'        => PLUGIN_USERSTATE_VERSION,
        'author'         => 'Miguel Rodriguez',
        'license'        => 'GPLv3+',
        'homepage'       => 'https://github.com/mellamomoi/glpi-userstate-plugin',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_USERSTATE_MIN_GLPI,
                'max' => PLUGIN_USERSTATE_MAX_GLPI,
            ],
        ],
    ];
}

function plugin_userstate_check_prerequisites(): bool
{
    if (version_compare(GLPI_VERSION, PLUGIN_USERSTATE_MIN_GLPI, '<') || version_compare(GLPI_VERSION, PLUGIN_USERSTATE_MAX_GLPI, '>')) {
        if (method_exists('Plugin', 'messageIncompatible')) {
            echo Plugin::messageIncompatible('core', PLUGIN_USERSTATE_MIN_GLPI, PLUGIN_USERSTATE_MAX_GLPI);
        }
        return false;
    }

    return true;
}

function plugin_userstate_check_config($verbose = false): bool
{
    return true;
}

function plugin_userstate_install(): bool
{
    return true;
}

function plugin_userstate_uninstall(): bool
{
    return true;
}

/**
 * Run retroactive synchronization when the plugin is activated.
 */
function plugin_userstate_activate(): void
{
    if (function_exists('plugin_userstate_backfill_existing')) {
        plugin_userstate_backfill_existing();
    }
}
