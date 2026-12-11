# GLPI UserState Plugin
___

Plugin para **GLPI 12** enfocado en la sincronización y automatización del estado de los activos de inventario según su asignación o usuario vinculado.

## Descripción
___

Permite mantener coherentes los estados de los equipos en GLPI al crear, actualizar o liberar asignaciones, reduciendo cambios manuales propensos a error.

## Compatibilidad
___

- **GLPI:** 12.x
- **PHP:** 8.2 o superior
- **Motor de base de datos:** MariaDB / MySQL

## Alcance inicial
___

- **Activos objetivo:** `Computer`, `Monitor`, `Printer` (ampliable a otros tipos de inventario).
- **Estados de referencia:** `En uso`, `Usado y Disponible`, `Disponible` / `Disponibles`.

## Estructura del plugin

```text
userstate/
├── .gitignore
├── README.md
├── setup.php
└── hook.php
```
## Instalación y pruebas

___
1. Coloca la carpeta `userstate` dentro del directorio `plugins/` de tu instancia de GLPI 12.

2. Accede a GLPI como administrador y ve a **Configuración \> Plugins**.

3. Instala y activa el plugin **UserState**.

## Estado del desarrollo
___

En construcción inicial (definición de estructura, metadatos y hooks de ciclo de vida).

## Contribuciones y licenciamiento
___
Proyecto en desarrollo abierto. Revisa las Issues para reportar fallos o proponer mejoras.
