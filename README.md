# UserState — Plugin para GLPI

Plugin para **GLPI (11.0 – 12.x)** que sincroniza automáticamente el estado (`states_id`) de los activos del inventario en función de la asignación o liberación del usuario principal (`users_id`).

## Características principales

* **Sincronización automática en alta y edición:** Evalúa los cambios mediante los hooks `pre_item_add` y `pre_item_update`.

* **Activos soportados:**

  * Computadoras (`Computer`)

  * Monitores (`Monitor`)

  * Impresoras (`Printer`)

* **Protección de estados críticos:** Respeta activos marcados como **Dañado** o **Extraviado** sin sobrescribir su estado al cambiar el usuario.

* **Registro de actividad:** Escribe trazas de auditoría y depuración en `files/_log/userstate.log`.

## Reglas de transición de estados

Los IDs de estado utilizados en `hook.php` corresponden a los registros configurados en la tabla `glpi_states`:

| ID | Estado en `glpi_states` | Comportamiento | 
| ----- | ----- | ----- | 
| `1` | Nuevo | Estado inicial permitido sin usuario asignado | 
| `2` | Nuevo – Rentado | Estado inicial permitido sin usuario asignado | 
| `3` | Nuevo y Disponible | Estado disponible para equipos sin uso previo | 
| `4` | Usado | Estado permitido sin usuario asignado | 
| `5` | Usado y Disponible | Asignado automáticamente al liberar usuario (`users_id = 0`) | 
| `6` | Dañado | **Estado protegido** (no se modifica automáticamente) | 
| `7` | Disponibles | Estado permitido sin usuario asignado | 
| `8` | En uso | Asignado automáticamente cuando `users_id > 0` | 
| `9` | Extraviado | **Estado protegido** (no se modifica automáticamente) | 

### Resumen de lógica aplicada

1. **Si el estado actual es `Dañado` (`6`) o `Extraviado` (`9`):** No se realiza ningún cambio automático.

2. **Si se asigna un usuario (`users_id > 0`):** El activo pasa automáticamente a **En uso** (`8`). Al haber sido asignado a un usuario, deja de considerarse nuevo.

3. **Si se retira el usuario asignado (`users_id = 0` cuando antes tenía usuario):**

   * Pasa automáticamente a **Usado y Disponible** (`5`) (salvo que estuviera explícitamente en `1` o `2` al momento de guardar, en cuyo caso pasa a `3`).

4. **Si se crea o edita sin usuario (`users_id = 0`):** Se conserva el estado seleccionado manualmente en el formulario.

## Requisitos

* **GLPI:** `11.0` a `13.0` (probado en `12.0.3`)

* **PHP:** `8.2` o superior

## Instalación y configuración

1. Copia o clona este repositorio dentro del directorio `plugins/userstate` de tu instalación de GLPI:

   ```bash
   git clone https://github.com/mellamomoi/glpi-userstate.git plugins/userstate
   ```

2. Verifica en `plugins/userstate/hook.php` que las constantes `PLUGIN_USERSTATE_STATE_*` coincidan con los IDs de tu tabla `glpi_states`.

3. En GLPI, asegúrate de que los estados tengan marcada en **Sí** la visibilidad para **Computadoras**, **Monitores** e **Impresoras** (**Configuración > Menús desplegables > Estados de los elementos**).

4. Ve a **Configuración > Complementos**, instala **UserState** y actívalo.

## Estructura del proyecto

```text
userstate/
├── setup.php      # Registro del plugin, metadatos, versión y hooks de GLPI
├── hook.php       # Lógica de sincronización de estados e instalación/desinstalación
├── README.md      # Documentación del plugin
└── .gitignore     # Exclusiones de archivos locales y temporales
```

## Logs y diagnóstico

Cada evaluación del plugin registra una entrada en `files/_log/userstate.log` con el formato:

```text
<ItemType> #<id> | user: <old_user_id> -> <new_user_id> | state: <old_state_id> -> <new_state_id>
```

## Licencia

Distribuido bajo licencia **GPLv3+**.