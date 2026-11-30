# Flujos de trabajo modernos

Objetivo: modernizar los flujos de alta/edición del ERP sin tocar reglas de negocio, usando patrones de operación de campo.
Rama: `feat/flujos-modernos` · Entrega: `ask-on-risk` · Runner: `php artisan test`

## Diagnóstico (2026-11-29)

| Patrón actual | Pantallas |
|---|---|
| Panel lateral (listado visible) | 2: `ventas`, `gestion-stock` |
| Wizard multi-paso | 1: `partes-diarios` |
| Master-detalle con cálculo en vivo | 1: `liquidacion-pagos` |
| Pestaña "Nuevo" que reemplaza el listado | **22** |

El problema único de fondo: en 22 pantallas, crear o editar saca al usuario del listado y le hace perder búsqueda, filtro y posición.

## Criterio de diseño para este dominio

ERP de operación forestal: carga repetitiva de datos, errores caros (peso, stock, costo) y riesgo de perder trabajo de campo.

1. El listado nunca desaparece: alta/edición en panel lateral.
2. Repetir el último registro como acción de primera clase (la mayoría de las cargas son variaciones de la anterior).
3. Cálculo en vivo, nunca "guardar para ver".
4. Borrador con autoguardado donde la carga es larga.
5. Edición en grilla para catálogos y kits.
6. Deshacer en vez de confirmar en acciones reversibles.
7. Teclado primero: Tab entre campos, Enter guarda, Escape cierra.

## Specs

- **F1 — Listado siempre visible.** Toda pantalla migrada mantiene el listado renderizado mientras el panel está abierto.
- **F2 — Panel reutilizable.** `x-ui.slide-over` con `show`, `title`, `icon`, `size` (`sm|md|lg|xl`), `close` y slots `footer`. Header vía `card-header`, body scrolleable, cierre por X, backdrop y Escape.
- **F3 — Teclado.** Enter dentro del formulario guarda; Escape cierra el panel.
- **F4 — Cierre limpio.** Cancelar y cerrar resetean campos y errores de validación, para que "Nuevo" no muestre datos del registro anterior.
- **F5 — Permisos intactos.** Se conservan exactamente las guardas `@can`, `@canany` y `authorize()` existentes.
- **F6 — Sin lógica de negocio.** Solo se agrega estado de UI en el componente Livewire (`nuevo()`, `cerrarPanel()`). No se tocan servicios, modelos, validaciones, reglas ni permisos.
- **F7 — Verificación.** `php artisan view:cache`, `npm run build`, suite completa en verde y smoke de cada pantalla migrada.
- **F8 — Duplicar: qué se clona y qué nunca.** Se clona solo contexto: lote, maquinaria, cuadrilla/empleados, especie/categoría, destino, chofer, proveedor. **Nunca** se clona: fecha, número de ticket/remito, peso bruto, tara, peso neto, cantidades ni importes. Los campos obligatorios quedan vacíos y marcados como pendientes; el foco arranca en el primero de ellos, no en guardar.
  Motivo: `cargas.ticket` es `string(20)->nullable()` **sin constraint único**, así que un duplicado no lo frena la base. Duplicar sin esta regla es la vía más rápida a un remito repetido.
- **F9 — Undo: alcance acotado.** Con Undo: acciones de estado, catálogo o UI reversibles (quitar un ítem de un kit, descartar un borrador, corregir un nombre). **Sin Undo**: movimientos de stock, costeo FIFO, liquidaciones, recibos y ventas. Esos se corrigen con un ajuste explícito y trazable (motivo + usuario), no con un temporizador.
  Motivo: `SoftDeletes` no habilita Undo. Restaurar un movimiento borrado no reconstruye la capa FIFO que otro proceso ya consumió, y rompe la trazabilidad exigida en `AGENTS.md`.
- **F11 — Todo `page-header` lleva descripción.** Ninguna pantalla deja el título pelado: sin descripción, el alto del encabezado cambia entre pantallas y el contenido salta de posición al navegar. La descripción dice qué muestra la tabla, no relleno.
- **F12 — La card del listado no lleva banda de título.** El título ya está en el `page-header`; una banda "Listado de X" arriba de la tabla es redundante y desplaza el contenido. Excepción: pantallas con varias cards (ficha de lote, liquidación), donde la banda sí separa secciones.
- ~~**F10 — Dónde se calcula y dónde se persiste.**~~ **Descartada por decisión del usuario (29/11):** no se implementa `localStorage`, ni sincronización con debounce, ni persistencia del borrador. El borrador es **una comodidad de UI** y vive solo en el estado del componente Livewire; el usuario **no quiere que persista en la base**. Tampoco se cambia el reparto Alpine/Livewire.

## Tasks

- T1 — Componente `x-ui.slide-over` + `nuevo()`/`cerrarPanel()` en `Clientes`. — [x] commit `826b3d8`
- T2 — Migrar `clientes` (prueba del patrón). — [x] commit `826b3d8`
- T3 — Migrar `proveedores`. — [x]
- T4 — Lote simple: insumos, empleados, choferes, usuarios, maquinarias, adelantos y recibos. — [x]
- T5 — Lote catálogos: roles laborales, histórico de roles, categorías de madera, unidades de medida, lista de precios, tipos de maquinaria, tipos de mantenimiento. — [x]
- T6 — Lote flujos largos: histórico de costos (panel), lotes/cargas/mantenimientos (drawer `xl`), partes diarios (wizard de página completa sin pestañas). — [x]
- T7 — Patrones de dominio: repetir último registro (F8). El cálculo en vivo en cargas ya existía y el borrador persistente quedó descartado (F10). — [ ]

## Log

- **L1 (verbatim):** "listo. ahora necesito seguir con el trabajo de diseno de front. vi que unificaste y aplicaste estandares. ahora necesito mejorar flujos de trabajo, presta atencion a como lo hace venta, en lugar de abrir otra pestana abre un panel lateral,parte diario y liquidaciones tambien tiene un flujo mas o menos moderno. necesito eso que estudies los flujos de trabajo para modernizarlos donde se pueda. la idea es que el sistema utilice la manera que tiene la industria actual, nose si me explico"
- **L2 (verbatim):** "tampoco hace falta que te quedes con el patron de esos 3, si ves que hay patrones mejors o patrones especificos para este ambito que podes aplicar te creo"
- **L3 — Diagnóstico:** 22 de 25 pantallas con `x-tab-nav` usan la pestaña "Nuevo" que reemplaza el listado. Solo `ventas` y `gestion-stock` usan panel lateral.
- **L4 — Prueba del patrón en `clientes`:** creado `x-ui.slide-over` (backdrop `bg-tinta/40` + `backdrop-blur`, panel derecho `inset-y-0`, header con `card-header`, body `overflow-y-auto`, footer por slot, cierre por X, backdrop y `Escape`). La migración de `clientes` quedó casi entera en Blade porque el componente ya tenía el estado necesario: `guardar()` pone `tab_activo='listado'` y `editar()` lo pone en `'nuevo'`. Se agregaron solo dos métodos de UI: `nuevo()` (limpia y abre) y `cerrarPanel()` (cierra, limpia y limpia errores). **No se tocó `authorize`, ni `guardar`, ni el servicio**. Se quitó el `x-tab-nav` de "Nuevo/Listado": ahora el listado queda siempre visible y el alta/edición entra por la derecha. Tres tests nuevos: el panel arranca vacío tras editar otro registro, cerrar limpia el formulario, y ante error de validación el panel sigue abierto. Verificación: `view:cache` OK, `npm run build` OK (las clases del panel ya existían en el CSS por `ventas` y `gestion-stock`, el hash no cambió), `ClientesTest` 8/8 y suite completa **855 passed / 9 skipped / exit=0**.
- **L5 — Revisión externa incorporada (F8, F9, F10):** el usuario pasó la propuesta a otro modelo y trajo tres objeciones. Verificadas una por una:
  - *Duplicar* (aceptada): mi contrato decía "repetir el último registro" sin definir el alcance. Verificado que `cargas.ticket` es `string(20)->nullable()` **sin unique** en `2025_10_08_175837_create_cargas_table.php:23`, así que un duplicado silencioso no lo frena la base. Se agregó F8 con la lista explícita de qué se clona y qué no.
  - *Undo* (aceptada): `SoftDeletes` no habilita deshacer un movimiento de stock; restaurar la fila no reconstruye la capa FIFO ya consumida. Se agregó F9 acotando Undo a estado/catálogo y exigiendo ajuste trazable para stock/contabilidad.
  - *Cálculo en vivo* (aceptada con corrección): el núcleo es correcto — la aritmética pura no debe hacer round-trip. Pero la justificación de "pérdida de foco" es incorrecta: Livewire 3 preserva el foco durante el morph. El problema real es latencia y costo de re-render. Además `wire:model` es diferido por defecto en Livewire 3; solo `.live` viaja por tecla. Se agregó F10 con el reparto Alpine/servidor y el alcance del borrador.
  - *Hallazgo lateral*: el "borrador" de partes diarios no persiste en ningún lado (solo estado del componente). Detectado al revisar el punto del autoguardado.
- **L6 — `proveedores` migrado con el mismo patrón:** mismo cambio mínimo (`nuevo()` y `cerrarPanel()`), sin tocar `authorize` ni el servicio. El formulario tenía una fila de 3 columnas que en un panel de 672 px quedaba apretada: pasó a 2 columnas con el email a lo ancho. Tres tests de flujo nuevos, iguales a los de clientes. Verificación: `ClientesTest` + `ProveedoresTest` 16/16 y suite completa **858 passed / 9 skipped / exit=0**.
- **L7 — Punto 3 descartado:** por decisión del usuario no se implementa `localStorage`, ni sincronización con debounce, ni se cambia el reparto Alpine/Livewire. F10 queda tachada en el contrato para que nadie la re-proponga.
- **L8 — Lote corto, tanda 1 (`insumos`, `empleados`, `choferes`):** mismo mecanismo que clientes y proveedores. En `empleados` y `choferes` el buscador estaba armado a mano con `bg-corteza-suave`; pasó a `bg-white` y `wire:model.live.debounce.400ms` (antes `.live` sin debounce, un request por tecla). Los botones de fila usaban `rounded-r-none`/`rounded-l-none` con `variante="ghost"` para pegarse; ahora son botones independientes como en el resto del sistema. Los empty states artesanales (`<tr><td colspan=...>`) pasaron a `x-empty-state`.
- **L9 — Test de contrato actualizado (`PestanasTest`):** el archivo codificaba el patrón viejo ("cada pantalla de alta muestra sus dos pestañas"). Se reescribió en vez de borrarlo: ahora tiene dos datasets, `pantallas_con_panel` (5 migradas: afirma que ve el botón, que **no** hay `role="tablist"`, que `nuevo()` abre un `role="dialog"` y que `cerrarPanel()` lo cierra) y `pantallas_con_pestanas` (11 pendientes: siguen afirmando las dos pestañas). Es el guardián de que la migración sea verificable y de que nadie vuelva atrás sin darse cuenta. Verificación: `PestanasTest` 18/18 y suite completa **861 passed / 9 skipped / exit=0**.
- **L10 — Encabezados unificados (reporte del usuario):** el usuario detectó que entre `empleados` e `insumos` el encabezado se veía distinto. Eran **dos** causas: (a) 27 pantallas tenían `description` en el `page-header` y 20 no, así que el alto del encabezado cambiaba y el contenido arrancaba a distinta altura; (b) `empleados` era la única de las 5 migradas con una banda `card-header` "Listado de Empleados" arriba de la tabla. Se agregó descripción a las 23 que faltaban (redactadas contra los `<th>` reales de cada tabla, sin inventar) y se quitaron la banda y el `overflow-hidden` sobrante de `empleados` y `choferes`. Quedan **30 de 30** `page-header` con descripción. Reglas nuevas: F11 y F12. Verificación: `view:cache` OK, build OK, suite **861 passed / 9 skipped / exit=0**.
- **L11 — Tanda 2 (`usuarios`, `maquinarias`, `adelantos`, `recibos`):** son **9** las pantallas migradas al panel. Cambios propios de esta tanda:
  - `recibos` no cerraba el formulario al guardar (`guardar()` no tocaba `tab_activo`); se agregó el cierre para que el panel se comporte como el resto. Sigue mostrando el neto calculado en vivo mientras escribís bruto y descuentos.
  - `usuarios` tenía el formulario envuelto en `@can('crear-usuarios')` y la pestaña también, así que un usuario con solo `editar-usuarios` veía el botón de editar en la fila y al hacer click no aparecía nada. Ahora el botón y el panel se rigen por `@canany(['crear-usuarios','editar-usuarios'])`; el alta sigue exigiendo `crear-usuarios`.
  - `adelantos` era la última con banda "Listado de Adelantos" (F12); eliminada.
  - Buscadores sin debounce en `maquinarias`, `adelantos` y `recibos` → 400 ms.
  - Empty states artesanales → `x-empty-state`; botones de fila pegados con `rounded-*-none` → independientes.
- **L12 — Script de descripciones con bug:** al agregar `description` a los `page-header` de una sola línea, el script insertó el atributo **antes** del `>` dejando `" / description=..."` en `usuarios`, `unidades-medida` y `notificaciones/index`. Blade compiló igual, pero el markup quedó mal. Detectado al revisar los encabezados de la tanda siguiente y corregido. Lección: después de un script que edita markup, grep del patrón resultante, no confiar en `view:cache`.
- **L13 — Lote catálogos (7 pantallas):** roles laborales, histórico de roles, categorías de madera, unidades de medida, lista de precios, tipos de maquinaria y tipos de mantenimiento. Ya son **16 de 25** migradas. Cambios propios:
  - `lista-precios` tenía el **mismo bug que `recibos`, pero peor**: `editar()` no ponía `tab_activo='nuevo'` ni `guardar()` lo volvía a `'listado'`. Resultado: apretar "Editar" en una fila cargaba los datos pero **no mostraba nada**, porque la vista seguía en el listado. Corregido en los dos métodos; ahora el panel abre y cierra.
  - Los 7 tenían el buscador a mano con `wire:model.live` sin debounce → 400 ms.
  - Empty states artesanales → `x-empty-state` en 4 de ellos.
  - Botones de fila pegados con `rounded-*-none` y `variante="ghost"` → independientes en roles laborales e histórico.
- **L14 — Estado del contrato:** `PestanasTest` ahora tiene **16 en `pantallas_con_panel`** y **5 en `pantallas_con_pestanas`** (lotes, partes diarios, cargas, histórico de costos, mantenimientos). Los 5 restantes son los flujos largos. Verificación: `PestanasTest` 23/23 y suite **866 passed / 9 skipped / exit=0**.
- **L15 — Flujos largos y cierre del lote:** `historico-costos` pasó a panel normal (`lg`). `lotes`, `cargas` y `mantenimientos` pasaron a drawer ancho (`xl`, `max-w-4xl`) porque sus formularios tienen 6 a 12 campos y en 672 px quedaban apretados. En `cargas` la fila de pesos era `grid-cols-6` y pasó a 3 columnas dentro del panel, con el peso neto al lado de bruto y tara. `partes-diarios` **no usa panel**: es el único wizard de página completa del sistema (3 pasos con tablas adentro), perdió el `x-tab-nav` y ahora entra por un botón "Nuevo parte" y sale por "Volver al listado". Su `cerrarPanel()` **no descarta el borrador**, a propósito: el aviso de "partes sin guardar" permite retomarlo.
- **L16 — Ronda de limpieza (pedido del usuario):**
  - `page-header` sin descripción: **0** en todo el proyecto (F11 cumplida).
  - Vistas con `x-tab-nav`: quedan **4** y no son el antipatrón listado/formulario: `roles-permisos` (Roles ↔ Usuarios), `allocation-proposals` (Propuestas ↔ Detalle), `asignaciones-lote` (Historial ↔ Nueva) y `configuracion-kits` (Nuevo ↔ Listado). Las dos últimas sí son el antipatrón; quedan pendientes y se pueden migrar con el mismo patrón.
  - Paleta legacy (`slate/gray/zinc/...`): solo en `components/layouts/app/{header,sidebar}.blade.php`, que es el árbol del starter kit, hoy inalcanzable.
  - Estilos inline: solo `<th style="width">` (anchos de columna), plantillas de PDF/email (ahí el inline es obligatorio) y `display:none` de Alpine. Sin deuda real.
  - `PestanasTest` quedó con **20 en `pantallas_con_panel`**, **1 en `pantallas_con_wizard`** y el test de "ninguna vista arma las pestañas a mano" sigue vigente.
  - Suite completa: **866 passed / 9 skipped / exit=0**; `view:cache` y `npm run build` OK.
- **L17 — Últimos dos pendientes (`asignaciones-lote`, `configuracion-kits`):** `asignaciones-lote` usaba `$mostrar_historial` (bool) en vez de `tab_activo`; se reutilizó `cancelar()` como cierre del panel (pone `mostrar_historial = true`) y el historial pasó a ser la vista base. `configuracion-kits` mantiene el panel abierto después de guardar a propósito: el flujo es agregar varios insumos al mismo kit, así que el footer dice "Listo" en vez de "Cancelar". Su `card-header` interno se eliminó (el panel ya tiene título) y el contador de insumos pasó a una línea del body.
  Con esto quedan solo **2 vistas con `x-tab-nav`**: `roles-permisos` (Roles ↔ Usuarios) y `allocation-proposals` (Propuestas ↔ Detalle), ambas con pestañas legítimas entre vistas distintas, no el antipatrón listado/formulario.
- **L18 — Configuración, dos pedidos del usuario:**
  - *Ver la contraseña:* se agregó un botón de ojo en los tres campos de `/settings/password`, resuelto 100% en cliente con Alpine (`x-bind:type`) y `aria-label` dinámico. No hay round-trip ni cambio de validación.
  - *Temas claro/oscuro/sistema:* **verificado que el modo oscuro no existe**. `app.css` solo redefine `--color-accent` dentro de `.dark`; no hay paleta oscura, el layout nunca aplica la clase y ninguna vista usa `dark:`. Cambiar a "Oscuro" dejaba media interfaz clara y media oscura. Se eliminó la pantalla completa: vista `settings/appearance.blade.php`, ruta `appearance.edit`, link del sub-menú y entrada del smoke test. Cero referencias restantes.
- **L19 — Tests que codificaban el orden viejo:** `test_el_formulario_va_primero_y_el_historial_despues` (asignaciones) afirmaba el orden del DOM de las pestañas; se reescribió como `el_historial_es_la_vista_base_y_el_formulario_se_abre_en_panel`, verificando `mostrar_historial`, la ausencia de `role="dialog"` al inicio y su aparición al llamar `nuevaAsignacion`, más el cierre con `cancelar`. `ConfiguracionKitsTest` afirmaba la etiqueta "Listado de Kits" (era la pestaña); ahora afirma "Kits configurados". Verificación final: suite **865 passed / 9 skipped / exit=0**, `view:cache`, `npm run build` y `pint` OK.
- **L20 — Correcciones por reporte del usuario (3 de 4 confirmadas):**
  - `mantenimientos`: había **dos botones de crear orden** (uno en el body del formulario y otro en el footer que agregué). Se eliminó el del body. Además el drawer pasó de `xl` a `lg` y el select de "Tipo de Mantenimiento" quedó con `max-w-xs`, que era lo que forzaba el ancho.
  - `historico-roles-laborales`: el botón "Nuevo histórico" **existía** en el header. Lo que faltaba era un camino visible cuando la tabla está vacía: se agregó `accion` como slot opcional a `x-empty-state` y ahora el estado vacío muestra "Crear el primero".
  - `estado-procesos`: se revirtió el archivo a `8fa475c~1`, o sea a los headers previos al pase de diseño (los `div` con `px-5 py-4`). El usuario pidió dejarla como estaba.
  - `propuestas-asignacion`: **falsa alarma**. El usuario aclaró que se confundió con `asignaciones-lote`, que está bien. No se había quitado ninguna función: se comparó la vista contra `2b57a20~1` y ambas tienen los mismos tabs, "Asignación manual", "Refrescar" y "Confirmar y aplicar al lote". Sí se mejoró lo que estaba feo: la página no tenía título cuando se entraba sin lote; ahora tiene `page-header` y raíz `page-shell`.
- **L21 — `/historico-roles-laborales` no servía por un bug del seeder (no de la vista):** el usuario reportó que la pantalla era inútil. Verificado contra la base real del host: los permisos `ver/crear/editar/eliminar-historico-roles-laborales` **no existían**, así que el `@canany` del botón daba falso y no había forma de crear nada. La causa estaba en `RolesAndPermissionsSeeder`: un `return` temprano cuando `Permission::count() > 0` impedía que un módulo agregado después llegara a una base existente. Se cambió por `$baseNueva = Permission::count() === 0`: los permisos se crean siempre (`firstOrCreate`), el Administrador recibe todos, y los demás roles **no se tocan** en un redeploy (se preservan los ajustes manuales). Se agregó `tests/Feature/Seeders/RolesAndPermissionsSeederTest.php` con dos casos: agrega el permiso faltante a una base existente, y no pisa un ajuste manual de Supervisor. Verificado en la base del host tras correr el seeder: 130 permisos y `admin@rennova.com` puede crear. Suite: **867 passed / 9 skipped / exit=0**.
- **L22 — Cierre y despliegue (PR #34):** se quitó el CTA "Crear el primero" del estado vacío de `historico-roles-laborales` por pedido del usuario (ninguna otra vista lo tiene) y se revirtió el slot `accion` de `x-empty-state`, que quedaba sin uso. PR #34 mergeada con merge commit `9ced5ee`; `rennova-entrega` y el clon local quedaron en el mismo commit. Rebuild de producción con `docker-compose` (v1, no existe el plugin v2): imagen `rennova:latest` reconstruida, `view:clear` y verificación: HTTP 200, `slide-over.blade.php` presente, `settings/appearance.blade.php` ausente, CSS nuevo con `type-page-title`, 130 permisos y datos intactos (2 usuarios, 7 lotes, 4 cargas).
- **L23 — Corrección de un diagnóstico previo:** en L21 se afirmó que `/historico-roles-laborales` también estaba roto en producción. **Falso**: la base del contenedor ya tenía 130 permisos porque se sembró cuando el módulo ya existía. El bug del seeder afectaba solo bases creadas antes de que se agregara un módulo, como la del host.
