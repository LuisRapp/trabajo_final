# Correctivos de asignaciones (Fase 1 del plan de UX escritorio)

Objetivo: que "Nueva Asignación" lleve al flujo automático, que el encargado de cuadrilla se vea en el front y que los selects se desplieguen bien.
Rama: `main`. Runner: `php artisan test` (PHPUnit/Pest) + `npm run build`.

## Specs

- **S1** — El botón "Nueva Asignación" de `/asignaciones-lote` deja de abrir el slide-over manual y navega a `/propuestas-asignacion` (con `?lote=<id>` cuando la pantalla tiene un lote en contexto). La asignación manual queda solo como edición de un lote existente. Queda como fallback el slide-over manual para quien tiene `crear-asignaciones-lote` pero no `ver-propuestas-asignacion`.
- **S2** — `/propuestas-asignacion?lote=<id>` abre las sugerencias acotadas a ese lote, con el mismo encabezado y comportamiento que en la ficha del lote.
- **S3** — El encargado de cuadrilla se ve en el front: badge "Encargado" en el historial de asignaciones y en la ficha del lote.
- **S4** — Los selects se despliegan bien (diagnóstico abierto: en Chromium con Playwright se ven normales; falta el caso concreto que reporta el usuario).

## Tasks

- **T1** — S1+S2: derivar "Nueva Asignación" a propuestas; route/view acepta `?lote=`. — inline — [x] `17b552b`
- **T2** — S3: badge "Encargado" en historial de asignaciones y ficha del lote. — inline — [x] `17b552b`
- **T3** — S4: selects con fondo opaco y `color-scheme: light` en `.form-input`. — inline — [x] `0c43dd4`

## Log

- L1 — "hay un par de cosas mas aparte de las que mencionas, todos los select estan rotos, se ven mal al desplegarse, despues en http://localhost:8080/asignaciones-lote al darle el boton de nueva asignacion dispara por defecto a mi entender un panel lateral donde se realiza la asigacnacion manual. no la asignacion automatica, deberiamos arreglar eso, por otro lado en las ultimas modificaciones se agrego que hay que marcar a un empleado como encargado de la cuadrilla y eso creo que actualmente no se ve en el front. Entonces considero que deberias armar un plan de dos fases para corregir esto que menciono mas lo de tu propuesta 1..4"
- L2 — "vamos con tu recomendacion para lo de propuesta asignacion" → S1/S2 con navegación (no generación de borrador).
- L3 — Investigación: `nuevaAsignacion()` (AsignacionesLote.php:211) abre el slide-over manual; la propuesta es el paso previo obligatorio según las reglas del proyecto. El encargado existe en `lote_empleado.es_encargado` y se elige en los dos formularios, pero no se muestra en ninguna vista de lectura. Las vistas de lectura son `asignaciones-lote.blade.php` (historial) y `ficha-lote.blade.php` (recursos). El parte diario queda fuera de este lote: `empleadosFiltrados` (PartesDiarios) no trae el pivot.
- L4 — T1 y T2 implementadas. Dos hallazgos: el `select()` explícito de `AsignacionLoteService::obtenerHistorial()` descartaba las columnas del pivote (el historial no podía ver `es_encargado`) y se quitó; el badge del historial arma la etiqueta en una sola expresión para no partir el nodo de texto con los marcadores de bloque de Livewire. Tests: 69 + 127 pasan. Selects: probado con Playwright/Chromium en `/cargas` (combobox), `/ventas` y `/asignaciones-lote`: el panel del combobox no queda recortado y el select nativo abre normal; se aguarda el síntoma concreto del usuario para T3.
- L5 — T3: el usuario confirmó que el problema es generalizado (dashboard, propuestas, etc.). Causa: el preflight de Tailwind deja los controles de formulario con `background-color: transparent` y `.form-input` no fijaba fondo, así que el desplegable nativo de `<select>` hereda fondo transparente (se ve la página detrás) y, con el SO en modo oscuro, el popup usa la paleta oscura contra el texto oscuro de la app. Fix en `resources/css/app.css`: `background-color: var(--color-blanco)`, `color-scheme: light` y fondo/color explícitos para `option`/`optgroup`. Cubre los 75 `<select class="form-input">` y los `input[type=date]` de una sola vez. No se pudo capturar el popup nativo con Playwright (usa el tema del SO, no falla en headless Linux); la verificación es la regla presente en el CSS compilado y el build OK.
