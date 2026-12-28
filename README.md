# UserState — Plugin para GLPI

Plugin para **GLPI (11.0 – 12.x)** que sincroniza automáticamente el estado (`states_id`) de los activos del inventario en función de la asignación o liberación del usuario principal (`users_id`), tanto en tiempo real como de forma retroactiva sobre registros ya existentes.

**Repositorio:** [glpi-userstate-plugin](https://github.com/mellamomoi/glpi-userstate-plugin)

## Características principales

* **Sincronización automática en alta y edición:** Evalúa los cambios mediante los hooks `pre_item_add` y `pre_item_update`.
* **Soporte dinámico de activos:** Detecta automáticamente los tipos de activos compatibles en GLPI que disponen de las columnas `users_id` y `states_id` (tales como `Computer`, `Monitor`, `Printer`, `Phone`, `NetworkEquipment`, `Peripheral`, `Rack`, `Enclosure` y `PDU`).
* **Sincronización retroactiva:** Al activar o reactivar el plugin, evalúa los activos existentes en la base de datos para alinear su estado según la asignación actual de usuario.
* **Protección de estados críticos:** Respeta activos marcados como **Dañado**, **Extraviado** o **Egreso** sin sobrescribir su estado al cambiar el usuario ni durante la sincronización retroactiva.
* **Registro de actividad:** Escribe trazas de auditoría y depuración en `files/_log/userstate.log`.

## Reglas de transición de estados

Los IDs iniciales de `config/states.json` corresponden a los estados configurados en la base de datos del servidor:

| ID | Estado en `glpi_states` | Comportamiento |
| ----- | ----- | ----- |
| `1` | Nuevo | Estado inicial permitido sin usuario asignado |
| `2` | Usado | Estado permitido sin usuario asignado |
| `6` | Extraviado | **Estado protegido** (no se modifica automáticamente) |
| `8` | Nuevo - Rentado | Estado permitido; al asignar usuario cambia a **En uso** |
| `9` | Dañado | **Estado protegido** (no se modifica automáticamente) |
| `10` | Disponibles | Estado permitido sin usuario asignado |
| `11` | En uso | Asignado automáticamente cuando `users_id > 0` |
| `12` | Nuevo y Disponible | Estado disponible para equipos sin uso previo |
| `13` | Usado y Disponible | Asignado automáticamente al liberar usuario (`users_id = 0`) |
| `14` | Egreso | **Estado protegido** (no se modifica automáticamente) |

### Resumen de lógica aplicada

1. **Si el estado actual es `Dañado` (`9`), `Extraviado` (`6`) o `Egreso` (`14`):** No se realiza ningún cambio automático.
2. **Si se asigna un usuario (`users_id > 0`):** El activo pasa automáticamente a **En uso** (`11`). Al haber sido asignado a un usuario, deja de considerarse nuevo.
3. **Si se retira el usuario asignado (`users_id = 0` cuando antes tenía usuario):** Pasa automáticamente a **Usado y Disponible** (`13`).
4. **Si se crea o edita sin usuario (`users_id = 0`):** Se conserva el estado seleccionado manualmente en el formulario (salvo que estuviera en `En uso` (`11`) al sincronizar retroactivamente sin usuario, en cuyo caso pasa a `Usado y Disponible` (`13`)).

## Configuración de estados

Los valores iniciales de [`config/states.json`](./config/states.json) coinciden con los IDs del servidor actual. Si los estados tienen otros IDs o nombres en otra instalación, UserState puede usar un archivo de configuración local:

1. Copia `plugins/userstate/config/states.json` a `GLPI_CONFIG_DIR/userstate_states.json` (normalmente el directorio `config` de GLPI).
2. Ajusta el `id` y, si el nombre del estado es distinto, también `name`.
3. Mantén en `protected` las claves de los estados que no deben cambiar automáticamente.

Si el archivo local no existe, el plugin usa `config/states.json`. Antes de modificar estados, comprueba que cada ID configurado existe en `glpi_states` y que su nombre coincide. La configuración requiere `in_use` y `used_available`; las demás entradas son opcionales, pero se validan cuando están presentes. Una configuración inválida detiene la sincronización en lugar de aplicar IDs incorrectos. Al activar el plugin se ejecuta la sincronización retroactiva con esta configuración.

## Requisitos

* **GLPI:** `11.0` a `13.0` (probado en `12.0.3`)
* **PHP:** `8.2` o superior

## Instalación y configuración

1. Copia, clona o descomprime el paquete del plugin dentro del directorio `plugins/userstate` de tu instalación de GLPI:

```bash
git clone https://github.com/mellamomoi/glpi-userstate-plugin.git plugins/userstate
```

2. Verifica que `config/states.json` coincida con los registros de `glpi_states` o crea `GLPI_CONFIG_DIR/userstate_states.json` como configuración local.
3. En GLPI, asegúrate de que los estados tengan marcada en **Sí** la visibilidad para los tipos de activos correspondientes (**Configuración > Menús desplegables > Estados de los elementos**).
4. Ve a **Configuración > Complementos**, instala **UserState** y actívalo.

## Estructura del proyecto

```text
userstate/
├── setup.php      # Registro del plugin, metadatos, versión, activación y hooks de GLPI
├── hook.php       # Detección de activos, sincronización de estados, backfill y logs
├── config/
│   └── states.json # IDs iniciales de estados para el servidor actual
├── README.md      # Documentación del plugin
└── .gitignore     # Exclusiones de archivos locales y temporales
```

## Logs y diagnóstico

Cada evaluación del plugin registra una entrada en `files/_log/userstate.log` con el formato:

```text
<ItemType> #<id> | user: <old_user_id> -> <new_user_id> | state: <old_state_id> -> <new_state_id>
```

Y las sincronizaciones retroactivas se registran como:

```text
BACKFILL <ItemType> #<id> | user: <user_id> | state: <old_state_id> -> <new_state_id>
```

## Licencia

Distribuido bajo licencia **GPLv3+**.