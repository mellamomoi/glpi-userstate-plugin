<?php

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

const PLUGIN_USERSTATE_STATE_NUEVO            = 1;
const PLUGIN_USERSTATE_STATE_NUEVO_RENTADO    = 2;
const PLUGIN_USERSTATE_STATE_NUEVO_DISPONIBLE = 3;
const PLUGIN_USERSTATE_STATE_USADO            = 4;
const PLUGIN_USERSTATE_STATE_USADO_DISPONIBLE = 5;
const PLUGIN_USERSTATE_STATE_DANADO           = 6;
const PLUGIN_USERSTATE_STATE_DISPONIBLES      = 7;
const PLUGIN_USERSTATE_STATE_EN_USO           = 8;
const PLUGIN_USERSTATE_STATE_EXTRAVIADO       = 9;

const PLUGIN_USERSTATE_PROTECTED_STATES = [
    PLUGIN_USERSTATE_STATE_DANADO,
    PLUGIN_USERSTATE_STATE_EXTRAVIADO,
];

/**
 * Detect asset itemtypes that exist in GLPI and expose both 'users_id' and 'states_id'.
 */
function plugin_userstate_get_supported_types(): array
{
    global $DB;

    if (!isset($DB) || !$DB instanceof DBmysql) {
        return ['Computer', 'Monitor', 'Printer'];
    }

    $candidates = [
        'Computer',
        'Monitor',
        'Printer',
        'Phone',
        'NetworkEquipment',
        'Peripheral',
        'Rack',
        'Enclosure',
	'PDU',
	'PassiveDCEquipment',
	'Cable'
    ];

    $supported = [];
    foreach ($candidates as $itemtype) {
        if (!class_exists($itemtype)) {
            continue;
        }
        $table = $itemtype::getTable();
        if ($DB->tableExists($table) && $DB->fieldExists($table, 'users_id') && $DB->fieldExists($table, 'states_id')) {
            $supported[] = $itemtype;
        }
    }

    return $supported;
}

function plugin_userstate_pre_item_add(CommonDBTM $item): void
{
    if (!in_array($item->getType(), plugin_userstate_get_supported_types(), true)) {
        return;
    }

    plugin_userstate_sync_state($item, true);
}

function plugin_userstate_pre_item_update(CommonDBTM $item): void
{
    if (!in_array($item->getType(), plugin_userstate_get_supported_types(), true)) {
        return;
    }

    plugin_userstate_sync_state($item, false);
}

function plugin_userstate_sync_state(CommonDBTM $item, bool $isNewItem): void
{
    $itemType     = $item->getType();
    $itemId       = (int) ($item->fields['id'] ?? 0);
    $oldUserId    = $isNewItem ? 0 : (int) ($item->fields['users_id'] ?? 0);
    $hasInputUser = array_key_exists('users_id', $item->input);
    $newUserId    = $hasInputUser ? (int) $item->input['users_id'] : $oldUserId;
    $currentState = (int) ($item->input['states_id'] ?? ($item->fields['states_id'] ?? 0));

    if (in_array($currentState, PLUGIN_USERSTATE_PROTECTED_STATES, true)) {
        return;
    }

    $targetState = $currentState;

    if ($newUserId > 0) {
        $targetState = PLUGIN_USERSTATE_STATE_EN_USO;
    } elseif (!$isNewItem && $newUserId === 0 && $oldUserId > 0) {
        $targetState = PLUGIN_USERSTATE_STATE_USADO_DISPONIBLE;
    }

    if ($targetState > 0 && $targetState !== $currentState) {
        $item->input['states_id'] = $targetState;
    }

    if (class_exists('Toolbox')) {
        Toolbox::logInFile(
            'userstate',
            sprintf(
                '%s #%d | user: %d -> %d | state: %d -> %d',
                $itemType,
                $itemId,
                $oldUserId,
                $newUserId,
                $currentState,
                $targetState
            )
        );
    }
}

/**
 * Retroactively synchronize existing assets in the database.
 */
function plugin_userstate_backfill_existing(): int
{
    global $DB;

    if (!isset($DB) || !$DB instanceof DBmysql) {
        return 0;
    }

    $updatedCount = 0;

    foreach (plugin_userstate_get_supported_types() as $itemtype) {
        $table = $itemtype::getTable();
        $where = [];

        if ($DB->fieldExists($table, 'is_deleted')) {
            $where['is_deleted'] = 0;
        }
        if ($DB->fieldExists($table, 'is_template')) {
            $where['is_template'] = 0;
        }

        $iterator = $DB->request([
            'SELECT' => ['id', 'users_id', 'states_id'],
            'FROM'   => $table,
            'WHERE'  => $where,
        ]);

        foreach ($iterator as $row) {
            $id           = (int) $row['id'];
            $userId       = (int) ($row['users_id'] ?? 0);
            $currentState = (int) ($row['states_id'] ?? 0);

            if (in_array($currentState, PLUGIN_USERSTATE_PROTECTED_STATES, true)) {
                continue;
            }

            $newState = $currentState;
            if ($userId > 0 && $currentState !== PLUGIN_USERSTATE_STATE_EN_USO) {
                $newState = PLUGIN_USERSTATE_STATE_EN_USO;
            } elseif ($userId === 0 && $currentState === PLUGIN_USERSTATE_STATE_EN_USO) {
                $newState = PLUGIN_USERSTATE_STATE_USADO_DISPONIBLE;
            }

            if ($newState !== $currentState) {
                $DB->update(
                    $table,
                    ['states_id' => $newState],
                    ['id' => $id]
                );
                $updatedCount++;

                if (class_exists('Toolbox')) {
                    Toolbox::logInFile(
                        'userstate',
                        sprintf(
                            'BACKFILL %s #%d | user: %d | state: %d -> %d',
                            $itemtype,
                            $id,
                            $userId,
                            $currentState,
                            $newState
                        )
                    );
                }
            }
        }
    }

    return $updatedCount;
}
