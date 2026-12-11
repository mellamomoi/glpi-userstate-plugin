<?php

declare(strict_types=1);

define('PLUGIN_USERSTATE_VERSION', '0.1.0');

/**
* Inicializa las definiciones del plugin en el ciclo de vida de GLPI.
**/
function plugin_init_userstate(): void
{
	    global $PLUGIN_HOOKS;

	    //Declarar compatibilidad CSRF (obligatorio en versiones modernas de GLPI)
	    $PLUGIN_HOOKS['csrf_compliant']['userstate'] = true;

	    //Registrar hooks de ciclos de vida antes de crear o actualizar items
	    $PLUGIN_HOOKS['pre_item_add']['userstate'] = [
		 'Computer' => 'plugin_userstate_pre_item_add',
		 'Monitor'  => 'plugin_userstate_pre_item_add',
		 'Printer'  => 'plugin_userstate_pre_item_add',
	    ];

	    $PLUGIN_HOOKS['pre_item_update']['userstate'] = [
	   	 'Computer' => 'plugin_userstate_pre_item_update',
		 'Monitor'  => 'plugin_userstate_pre_item_update',
		 'Printer'  => 'plugin_userstate_pre_item_update',
	    ];
}

/**
* Devuelve los metadatos del plugin para GLPI.
**/
function plugin_version_userstate(): array
{
	    return [
	 	   'name'           => 'UserState',
		   'version'        => PLUGIN_USERSTATE_VERSION,
		   'author'         => 'Miguel Rodríguez',
		   'license'        => 'GPLv3+',
		   'homepage'       => '',
		   'requirements'   => [
			   'glpi' => [
			   	'min' => '11.0',
				'max' => '13.0',
			   ],
			   'php' => [
				   'min' => '8.2',
																		            ],
		 ],
																        ];
}

/**
* Verifica prerrequisitos antes de instalar o activar el plugin.
**/
function plugin_userstate_check_prerequisites(): bool
{
    if (version_compare(PHP_VERSION, '8.2.0', '<')) {
	    echo 'Se requiere PHP 8.2 o superior para el plugin UserState.';
	    return false;
    }

    return true;
}

/**
* Verifica la configuración del plugin.
**/
function plugin_userstate_check_config(): bool
{
    return true;
}

