<?php

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

/**
 * Load and validate the state mapping for this GLPI installation.
 *
 * A file in GLPI_CONFIG_DIR overrides the bundled defaults, keeping local
 * configuration outside the plugin checkout and safe from submodule updates.
 *
 * @return array{states: array<string, array{id: int, name: string}>, protected: list<int>}
 */
function plugin_userstate_get_state_config(): array
{
    static $stateConfig = null;

    if ($stateConfig !== null) {
        return $stateConfig;
    }

    global $DB;

    $localConfigPath = GLPI_CONFIG_DIR . DIRECTORY_SEPARATOR . 'userstate_states.json';
    $defaultConfigPath = __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'states.json';
    $configPath = is_file($localConfigPath) ? $localConfigPath : $defaultConfigPath;
    $json = file_get_contents($configPath);

    if ($json === false) {
        throw new RuntimeException("Unable to read UserState configuration: {$configPath}");
    }

    try {
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        throw new RuntimeException(
            "Invalid UserState JSON configuration at {$configPath}: {$exception->getMessage()}",
            0,
            $exception
        );
    }

    $requiredStateKeys = ['in_use', 'used_available'];

    if (
        !is_array($decoded)
        || !isset($decoded['states'], $decoded['protected'])
        || !is_array($decoded['states'])
        || !is_array($decoded['protected'])
    ) {
        throw new RuntimeException("Invalid UserState configuration structure: {$configPath}");
    }

    $stateIds = [];
    foreach ($decoded['states'] as $stateKey => $state) {
        if (
            !is_string($stateKey)
            || $stateKey === ''
            || !is_array($state)
            || !isset($state['id'], $state['name'])
            || !is_int($state['id'])
            || $state['id'] <= 0
            || !is_string($state['name'])
            || trim($state['name']) === ''
        ) {
            throw new RuntimeException(
                "Invalid or missing '{$stateKey}' state in UserState configuration: {$configPath}"
            );
        }

        if (isset($stateIds[$state['id']])) {
            throw new RuntimeException(
                "State ID {$state['id']} is assigned more than once in UserState configuration: {$configPath}"
            );
        }

        $stateIds[$state['id']] = [
            'key'  => $stateKey,
            'name' => trim($state['name']),
        ];
    }

    foreach ($requiredStateKeys as $stateKey) {
        if (
            !isset($decoded['states'][$stateKey]['id'])
            || !array_key_exists($decoded['states'][$stateKey]['id'], $stateIds)
        ) {
            throw new RuntimeException(
                "Missing required '{$stateKey}' state in UserState configuration: {$configPath}"
            );
        }
    }

    $protectedStateIds = [];
    foreach ($decoded['protected'] as $stateKey) {
        if (!is_string($stateKey) || !isset($decoded['states'][$stateKey]['id'])) {
            throw new RuntimeException(
                "Invalid protected state in UserState configuration: {$configPath}"
            );
        }
        $protectedStateIds[] = (int) $decoded['states'][$stateKey]['id'];
    }

    if (!isset($DB) || !$DB instanceof DBmysql) {
        throw new RuntimeException('UserState cannot validate state IDs without a database connection.');
    }

    $databaseStates = [];
    foreach ($DB->request([
        'SELECT' => ['id', 'name'],
        'FROM'   => 'glpi_states',
        'WHERE'  => ['id' => array_keys($stateIds)],
    ]) as $row) {
        $databaseStates[(int) $row['id']] = trim((string) $row['name']);
    }

    foreach ($stateIds as $stateId => $state) {
        if (!array_key_exists($stateId, $databaseStates)) {
            throw new RuntimeException(
                "UserState state '{$state['key']}' references missing glpi_states ID {$stateId}."
            );
        }

        if (strcasecmp($databaseStates[$stateId], $state['name']) !== 0) {
            throw new RuntimeException(
                "UserState state '{$state['key']}' expects '{$state['name']}' at ID {$stateId}, "
                . "but the database contains '{$databaseStates[$stateId]}'."
            );
        }
    }

    $stateConfig = [
        'states'    => $decoded['states'],
        'protected' => array_values(array_unique($protectedStateIds)),
    ];

    return $stateConfig;
}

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
    $stateConfig = plugin_userstate_get_state_config();
    $itemType     = $item->getType();
    $itemId       = (int) ($item->fields['id'] ?? 0);
    $oldUserId    = $isNewItem ? 0 : (int) ($item->fields['users_id'] ?? 0);
    $hasInputUser = array_key_exists('users_id', $item->input);
    $newUserId    = $hasInputUser ? (int) $item->input['users_id'] : $oldUserId;
    $currentState = (int) ($item->input['states_id'] ?? ($item->fields['states_id'] ?? 0));

    if (in_array($currentState, $stateConfig['protected'], true)) {
        return;
    }

    $targetState = $currentState;

    if ($newUserId > 0) {
        $targetState = $stateConfig['states']['in_use']['id'];
    } elseif (!$isNewItem && $newUserId === 0 && $oldUserId > 0) {
        $targetState = $stateConfig['states']['used_available']['id'];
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

    $stateConfig = plugin_userstate_get_state_config();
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

            if (in_array($currentState, $stateConfig['protected'], true)) {
                continue;
            }

            $newState = $currentState;
            if ($userId > 0 && $currentState !== $stateConfig['states']['in_use']['id']) {
                $newState = $stateConfig['states']['in_use']['id'];
            } elseif (
                $userId === 0
                && $currentState === $stateConfig['states']['in_use']['id']
            ) {
                $newState = $stateConfig['states']['used_available']['id'];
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
