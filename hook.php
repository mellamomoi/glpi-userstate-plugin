<?php

declare(strict_types=1);

const PLUGIN_USERSTATE_STATE_NUEVO              = 1;
const PLUGIN_USERSTATE_STATE_NUEVO_RENTADO      = 2;
const PLUGIN_USERSTATE_STATE_NUEVO_DISPONIBLE   = 3;
const PLUGIN_USERSTATE_STATE_USADO              = 4;
const PLUGIN_USERSTATE_STATE_USADO_DISPONIBLE   = 5;
const PLUGIN_USERSTATE_STATE_DANADO             = 6;
const PLUGIN_USERSTATE_STATE_DISPONIBLES        = 7;
const PLUGIN_USERSTATE_STATE_EN_USO             = 8;
const PLUGIN_USERSTATE_STATE_EXTRAVIADO         = 9;

/**
* Hook ejecutado ANTES de insertar un nuevo ítem en la base de datos.
**/
function plugin_userstate_pre_item_add(CommonDBTM $item): void
{
    if (!is_array($item->input)) {
	    return;
    }

    plugin_userstate_sync_state($item);
}

/**
* Hook ejecutado ANTES de actualizar un ítem existente en la base de datos.
**/
function plugin_userstate_pre_item_update(CommonDBTM $item): void
{
    if (!is_array($item->input)) {
	    return;
    }

    plugin_userstate_sync_state($item);
}

/**
* Sincorniza 'states_id' segun la asignacion de 'users_id'.
**/
function plugin_userstate_sync_state(CommonDBTM $item): void
{
    $itemType = $item->getType();
    $itemId   = (int) ($item->fields['id'] ?? 0);
    $oldUserId   = (int) ($item->fields['users_id'] ?? 0);
    $newUserId = (int) ($item->input['users_id'] ?? $oldUserId);
    $currentState = (int) ($item->input['states_id'] ?? ($item->fields['states_id'] ?? 0));

    // No sobreescribir activos marcados como dañados o extraviados
    if (in_array($currentState, [PLUGIN_USERSTATE_STATE_DANADO, PLUGIN_USERSTATE_STATE_EXTRAVIADO], true)) {
	    return;
    }

    $targetState = $currentState;

    if ($newUserId > 0) {
	    $targetState = PLUGIN_USERSTATE_STATE_EN_USO;
    }elseif ($newUserId === 0 && $oldUserId > 0) {
	    if (in_array($currentState, [PLUGIN_USERSTATE_STATE_NUEVO, PLUGIN_USERSTATE_STATE_NUEVO_RENTADO], true)) {
		    $targetState = PLUGIN_USERSTATE_STATE_NUEVO_DISPONIBLE;
	    }else {
		    $targetState = PLUGIN_USERSTATE_STATE_USADO_DISPONIBLE;
	    }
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
			    (int) ($item->input['states_id'] ?? $currentState)
		    )
	    );
    }
}

function plugin_userstate_install(): bool
{
	return true;
}

function plugin_userstate_uninstall(): bool 
{
	return true;
}
		   
		   
