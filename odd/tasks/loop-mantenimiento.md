# Loop de mantenimiento (PA-01) — refactor F1-F4

Objetivo: corregir los 6 hallazgos verificados de la auditoría del loop automático de mantenimiento: orden abierta única (vencido cuenta), guard de aprobación, re-aviso diario de vencidas, errores visibles y atraso en el panel, OrdenCompra real desde el faltante de kit + kit crítico obligatorio, encargado de cuadrilla con cadena de destinatarios y exclusión de máquinas con orden abierta de las propuestas de lote, y docs del scheduler corregidas.

- Rama: `refactor/loop-mantenimiento` (base `main@39f7b0c`)
- Entrega: `exception-ok` (L4); push/PR/merge son decisión del usuario
- Test runner: `php artisan test` (Pest v3, sqlite `:memory:`); `vendor/bin/pint --dirty` antes de cerrar cada tarea
- RDD: on (default); assess por commit con `--base-ref <boundary> --committed-only`

## Specs

- **S1 — Orden abierta única (H1)**: "Una sola orden abierta por máquina: vencido cuenta como abierta." Definición única de "abierta" (`programado`, `en curso`, `vencido`) compartida por `check-umbrales`, `crearOrdenSugerida` y la lista de sugerencias de clima (hoy duplican el filtro `['programado','en curso']`). Aceptación: con una vencida, `check-umbrales` no crea otra orden, `crearOrdenSugerida` se rechaza y la lista de sugerencias no muestra esa máquina.
- **S2 — Guard de aprobación (H1)**: "Guard en aprobarMantenimiento(): rechaza si ya hay otra orden abierta de esa máquina." La aprobación de la única orden abierta sigue funcionando igual.
- **S3 — Re-aviso de vencidas (H1)**: "Re-aviso periódico de vencidas (interna + email) hasta que se reprograme o complete." Cadencia decidida (L2): **diaria**, dentro del gate diario que `check-programados` ya tiene (caché + `mantenimiento_hora_recordatorio`).
- **S4 — Errores visibles (H3)**: "Errores de check-umbrales visibles: hoy catch → continue, siempre devuelve SUCCESS y el panel muestra OK verde aunque fallen máquinas." Matiz verificado (L3): `Log::error` por máquina YA existe; lo que falta es exit no-cero y/o estado de falla visible en el panel cuando alguna máquina falla (incluye el camino sin tipo preventivo).
- **S5 — Atraso en el panel (H4)**: "Panel detecta atraso: hoy muestra estado/ultima_at pero no lo compara contra la cadencia del cron; si muere el cron queda OK con fecha vieja." Comparar `ultima_at` contra la cadencia configurada de cada proceso y marcar "atrasado" si el cron no corrió a tiempo.
- **S6 — Duplicados existentes (L2)**: comando artisan de una pasada e idempotente que deja **una sola orden abierta por máquina** (prioridad: `en curso` > `programado` > la `vencido` más antigua) y borra lógicamente (SoftDeletes) las abiertas de más. Sin estado nuevo. No toca `completado`. Auditable.
- **S7 — OrdenCompra real (H2)**: "Al generar la propuesta de compra de mantenimiento, crear una OrdenCompra real. La tabla ya tiene origen_tipo/origen_id polimórficos y OrdenCompraService::crearDesdePropuesta() es el precedente." "Ítems = faltantes del kit. La OC hereda el flujo existente: aparece en Órdenes, se recibe desde Stock con id_orden_compra, se cierra sola cuando llega todo, 'atendida' se deriva del estado (no se guarda)."
- **S8 — Kit crítico obligatorio (H2)**: "no permitir completar la orden de mantenimiento sin cargar el kit crítico (validación en servicio, y que la UI no deje borrar esas líneas)."
- **S9 — Encargado de cuadrilla (H5)**: "Encargado: es un cargo de cuadrilla (se le agrega a un miembro, puede ser el gruista o el motosierrista; es la cabeza del grupo), no un rol laboral. Uno por lote, y ese encargado tiene usuario para cargar el parte diario." Modelado: "lote_empleado.es_encargado (boolean, uno por lote). usuarios.id_empleado (nullable, único). Selector de encargado en la pantalla de asignaciones del lote (manual) y en la confirmación de propuesta; campo 'Empleado' en Usuarios. Si el encargado se desvincula de la cuadrilla, se limpia la marca."
- **S10 — Asignación del preventivo (H5)**: "Preventivo: lo hacen los maquinistas en el día no productivo (lluvia/barro). Ese día la cuadrilla no produce: comparten personas para cuidar sus máquinas. No hay conflicto. El correctivo no aplica a esta regla." "Fallback a día laborable: se avisa, no se auto-asigna un maquinista que está produciendo." "Se elimina el auto-asignado 'cualquiera activo'; la orden guarda al encargado como responsable."
- **S11 — Destinatarios del aviso (H5)**: "Destinatario del aviso: máquina → su lote → encargado (notificación interna a su usuario + email). Sin encargado → empleados administrativos. Sin nada → usuarios configurados como hoy."
- **S12 — Máquinas en propuestas de lote (H5)**: "Máquina: se excluye de las propuestas de lote toda máquina con orden abierta (programado, en curso, vencido). La que ya está en su lote sigue en su lote; no se saca."
- **S13 — Docs del scheduler (H6)**: "Documentacion/TAREAS_PROGRAMADAS_SCHEDULER.md (líneas 29, 39 y 154-156) dice que evita la ventana de lluvia, cuando el código programa sobre el día de lluvia (y coincide con AGENTS.md). El código está bien; se corrige el doc." Extra verificado: la línea 156 (`dailyAt('06:30')`) también está stale; el cron de `check-umbrales` es configurable.
- **S14 — Estilo del front**: "todo lo que se agregue al front debe seguir el estilo que ya tiene el sistema nada de texto suelto mal puesto". Contrato: `odd/tasks/rediseno-front-uniforme.md` — `x-ui.page-header`/`x-ui.card`/`x-ui.card-header`/`x-ui.modal`, tokens forest (pino/tinta/arena/musgo/tierra/resina), tipografía `type-*`, forms `form-input` + label + `@error`, numéricos `tabular-nums` a la derecha.

## Tasks

- [x] T1 (S1, S2) Gate de orden abierta única con `vencido` (definición compartida con clima) + guard en `aprobarMantenimiento`. Ruta: inline. RED: 6 fallos esperados → GREEN: 6/6; suite completa 1023 passed / 9 skipped; pint limpio. Commit: e71d6b1; assess medium/under_budget.
- [x] T2 (S3) Re-aviso diario de vencidas (interna + email) en `check-programados`. Ruta: inline. RED: 2 fallos esperados → GREEN: 6/6 en el archivo; suite completa 1026 passed / 9 skipped; pint limpio. Commit: ver L6.
- [x] T3 (S4, S5) Errores de `check-umbrales` visibles (exit + estado) + atraso en el panel `EstadoProcesos`. Ruta: inline. RED: 5 fallos esperados → GREEN: 5/5; suite completa 1031 passed / 9 skipped; pint limpio. Commit: ver L7.
- [x] T4 (S6) Comando de limpieza de duplicados por soft-delete. Ruta: inline. RED: 4 fallos (comando inexistente) → GREEN: 4/4; suite completa 1035 passed / 9 skipped; pint aplicó formato a 2 archivos. Commit: ver L8.
- [ ] T5 (S7, S8) OrdenCompra real desde el faltante de mantenimiento + kit crítico obligatorio al completar. Ruta: inline + verificador independiente (toca stock). RED/GREEN: pendiente.
- [ ] T6 (S9) Migraciones `lote_empleado.es_encargado` + `usuarios.id_empleado` (nullable, único) + reglas de servicio (uno por lote, limpieza al desvincular). Ruta: inline. RED/GREEN: pendiente.
- [ ] T7 (S9, S14) Selectores de encargado en AsignacionesLote y confirmación de propuesta; campo "Empleado" en Usuarios. Ruta: inline. RED/GREEN: pendiente.
- [ ] T8 (S10, S11) Asignación del preventivo (maquinistas en día no productivo, aviso en fallback laborable, responsable = encargado, sin "cualquiera activo") + cadena de destinatarios máquina→lote→encargado→administrativos→configurados. Ruta: inline. RED/GREEN: pendiente.
- [ ] T9 (S12) Exclusión de máquinas con orden abierta de las propuestas de lote (la que ya está en su lote sigue). Ruta: inline. RED/GREEN: pendiente.
- [ ] T10 (S13) Corrección de `Documentacion/TAREAS_PROGRAMADAS_SCHEDULER.md`. Ruta: inline (pasivo, readback estructural).

Rutas: todo inline — no hay Writer trigger (unidades secuenciales con superficies superpuestas: F1/F2/F3 tocan `ProcesoMantenimientoService` y `MantenimientoService`). Verificación: focused test + suite por tarea; T5 con verificador independiente por tocar stock; assess nativo por commit (RDD on). Heurística ~400 líneas/tarea solo como planificación, no como criterio de aceptación.

## Log

- L1 (2026-12-21, pedido original verbatim): "Estoy trabajando en el proceso automatico de mantenimiento. corri dos auditorias y me formularon un plan de refactorizacion, queda en vos corregir y ver si realmente son estos hallazgos. algo muy importante es que todo lo que se agregue al front debe seguir el estilo que ya tiene el sistema nada de texto suelto mal puesto
Plan completo — Loop de mantenimiento (PA-01)
Veredicto corto
De los 6 hallazgos de la auditoría: 5 confirmados y 1 mal enfocado (el 1). El 2 estaba bien diagnosticado pero mal resuelto (proponía pantalla nueva). El 5 necesitaba tu decisión de negocio, que ya diste. NO se implementó nada todavía.
Hallazgos
H1 — Vencidas: órdenes duplicadas y silencio (confirmado, pero replanteado)
Lo que hay en el código:
- ProcesoMantenimientoService::tieneOrdenAbierta() solo cuenta programado y en curso. Una orden vencido no bloquea nada.
- toneladas_snapshot se actualiza recién al completar, así que la máquina sigue "sin mantenimiento" y check-umbrales le genera otra orden cada ~2 días (se programa para el día siguiente, vence a las 00:00 del día posterior).
- Cada orden nueva manda notificación + email con PDF. Tenés N órdenes y N PDFs de la misma máquina.
- aprobarMantenimiento() no valida si ya hay otra orden abierta: se pueden aprobar dos de la misma máquina.
- marcarMantenimientosVencidos() avisa una sola vez (en la transición a vencida). check-programados no incluye vencidas en el recordatorio. Después de ese único aviso: silencio.
Veredicto: la auditoría acertó el diagnóstico pero el arreglo de una línea (bloquear nuevas) te dejaba sin avisos. El problema real es ruido + silencio: muchas órdenes sin valor y un solo aviso que nadie repite. Y avisar no fuerza por sí solo: el único lever real es bloquear la máquina (decisión aparte, hoy fuera de alcance).
Arreglo (F1):
1. Una sola orden abierta por máquina: vencido cuenta como abierta.
2. Guard en aprobarMantenimiento(): rechaza si ya hay otra orden abierta de esa máquina.
3. Re-aviso periódico de vencidas (interna + email) hasta que se reprograme o complete.
4. Errores de check-umbrales visibles: hoy catch → continue, siempre devuelve SUCCESS y el panel muestra OK verde aunque fallen máquinas.
5. Panel detecta atraso: hoy muestra estado/ultima_at pero no lo compara contra la cadencia del cron; si muere el cron queda OK con fecha vieja.
H2 — Propuesta de compra huérfana (confirmado; el arreglo de la auditoría estaba mal)
Lo que hay:
- PropuestaCompraMantenimiento guarda en su propia tabla (propuestas_compra_mantenimiento), estado pendiente → enviada, y manda PDF por mail con título "orden de compra". Pero no es una OrdenCompra.
- No aparece en el listado de Órdenes, GestionStock no la puede elegir para imputar la recepción, no se cierra nunca.
- Matiz: el cierre de la orden de mantenimiento no queda bloqueado para siempre, porque CompletarOrdenModal deja borrar líneas del kit y completarMantenimiento() valida solo los insumos enviados. Se puede cerrar sin el kit crítico.
Veredicto: diagnóstico correcto, solución equivocada (crear pantalla nueva). Hay que reusar el módulo OrdenCompra.
Arreglo (F2):
- Al generar la propuesta de compra de mantenimiento, crear una OrdenCompra real. La tabla ya tiene origen_tipo/origen_id polimórficos y OrdenCompraService::crearDesdePropuesta() es el precedente.
- Ítems = faltantes del kit. La OC hereda el flujo existente: aparece en Órdenes, se recibe desde Stock con id_orden_compra, se cierra sola cuando llega todo, "atendida" se deriva del estado (no se guarda).
- Además: no permitir completar la orden de mantenimiento sin cargar el kit crítico (validación en servicio, y que la UI no deje borrar esas líneas).
H3 — Errores tragados (confirmado)
CheckMantenimientoUmbrales procesa máquina por máquina con catch → continue, sin registrar y siempre retorna éxito. Si una máquina falla, nadie se entera. Arreglo: registrar el error por máquina y que el resultado se vea (exit no-cero y/o estado en el panel).
H4 — Panel no detecta atraso (confirmado)
EstadoProcesosService muestra estado y última ejecución, pero no compara contra la cadencia configurada en routes/console.php. Arreglo: comparar ultima_at con la cadencia y marcar "atrasado" si el cron no corrió a tiempo.
H5 — Choque mantenimiento vs lote (real, resuelto con tus reglas)
Lo que hay:
- Mantenimiento evita solo otras órdenes de mantenimiento el mismo día, y auto-asigna: rol mantenimiento → administrativo → cualquier activo (puede agarrar un motosierrista que está en una cuadrilla).
- El motor de propuestas de lote solo mira lote_empleado en lotes activos, sin fecha, y no mira mantenimiento.
- Una máquina con orden abierta que no está en ningún lote activo sí puede entrar a una propuesta nueva.
Tus reglas (quedan fijas):
- Preventivo: lo hacen los maquinistas en el día no productivo (lluvia/barro). Ese día la cuadrilla no produce: comparten personas para cuidar sus máquinas. No hay conflicto. El correctivo no aplica a esta regla.
- Fallback a día laborable: se avisa, no se auto-asigna un maquinista que está produciendo.
- Encargado: es un cargo de cuadrilla (se le agrega a un miembro, puede ser el gruista o el motosierrista; es la cabeza del grupo), no un rol laboral. Uno por lote, y ese encargado tiene usuario para cargar el parte diario.
- Destinatario del aviso: máquina → su lote → encargado (notificación interna a su usuario + email). Sin encargado → empleados administrativos. Sin nada → usuarios configurados como hoy.
- Máquina: se excluye de las propuestas de lote toda máquina con orden abierta (programado, en curso, vencido). La que ya está en su lote sigue en su lote; no se saca.
Lo que falta modelar (hoy no existe la UI de encargados):
- lote_empleado.es_encargado (boolean, uno por lote).
- usuarios.id_empleado (nullable, único).
- Selector de encargado en la pantalla de asignaciones del lote (manual) y en la confirmación de propuesta; campo "Empleado" en Usuarios. Si el encargado se desvincula de la cuadrilla, se limpia la marca.
- Se elimina el auto-asignado "cualquiera activo"; la orden guarda al encargado como responsable.
H6 — Documentación contradictoria (confirmado)
Documentacion/TAREAS_PROGRAMADAS_SCHEDULER.md (líneas 29, 39 y 154-156) dice que evita la ventana de lluvia, cuando el código programa sobre el día de lluvia (y coincide con AGENTS.md). El código está bien; se corrige el doc. Arreglo (F4).
Plan de ejecución
Orden	Fix	Alcance	Riesgo
1	F1	ProcesoMantenimientoService (estados abiertos + re-aviso), MantenimientoService::aprobarMantenimiento (guard), CheckMantenimientoUmbrales (errores visibles), CheckMantenimientosProgramados (re-aviso de vencidas), EstadoProcesosService + panel (atraso)	Bajo
2	F2	Generar OrdenCompra real desde el faltante de mantenimiento (OrdenCompraService), recepción desde GestionStock, cierre automático; validar kit en completarMantenimiento y en CompletarOrdenModal	Medio (toca stock → verificación aparte)
3	F3	Migración lote_empleado.es_encargado + usuarios.id_empleado; selectores en AsignacionesLote / confirmación de propuesta / Usuarios; cadena de destinatario del aviso; excluir máquinas con orden abierta de propuestas de lote; quitar auto-asignado	Medio
4	F4	Corregir TAREAS_PROGRAMADAS_SCHEDULER.md	Ninguno
Pruebas previstas: por cada regla, un test (orden única con vencida, guard de aprobación, re-aviso diario, error visible, atraso en panel; OC real creada/recibida/cerrada y kit obligatorio; encargado único por lote, destinatario y fallbacks, máquina con orden abierta excluida de propuesta). F2 con verificación independiente por tocar stock.
Decisiones que faltan antes de codear esas partes
1. Cadencia del re-aviso de vencidas: diaria (recomendada) o en cada corrida de check-programados (cada 4 h).
2. Vencidas duplicadas que ya existan en la base: qué hacer con las de más (no hay estado "cancelado"). Opciones: limpiar dejando una abierta por máquina, o agregar ese estado. No afecta a los tests, sí a datos productivos.
Lo que no verifiqué
- No corrí la suite de tests.
- La base local está vacía (0 roles, 0 empleados, 2 usuarios, 1 lote): no pude confirmar datos reales de encargados ni roles.
- No revisé el cron ni el envío de mails en producción.
- No miré en detalle la UI de confirmación de propuestas ni ClimaDecisionService.
- No implementé ni modifiqué ningún archivo."
- L2 (2026-12-21, decisiones del usuario): re-aviso de vencidas **diario** (opción "Diaria (recomendada)"); duplicados existentes por **soft-delete** (opción "Soft-delete (recomendada)": una abierta por máquina, prioridad en curso > programado > vencida más antigua, borrado lógico auditable, sin estado nuevo).
- L3 (2026-12-21, verificación contra HEAD 39f7b0c): H1, H2, H4, H5, H6 confirmados con evidencia path:line (explorer + spot-check del padre en `ProcesoMantenimientoService.php:346`). H3 parcial: `Log::error` ya existe en `CheckMantenimientoUmbrales.php:48-51`; falta exit/estado visible. El flujo clima comparte el gate (`crearOrdenSugerida` :190; `ClimaEstrategiaService.php:425-427`). Extra: doc :156 `dailyAt('06:30')` stale (cron configurable). Modelo real `App\Models\Mantenimiento`, SoftDeletes+Auditable, estados programado/en curso/completado/vencido.
- L4 (2026-12-21, ruteo): rama `refactor/loop-mantenimiento` creada desde `main@39f7b0c`. Todo inline (sin Writer trigger: superficies superpuestas). Entrega `exception-ok`: el historial del repo entrega por commits directos a main y push del usuario (evidencia: git log + memoria #201); no hay PR pedido; si se pide PR, aplicar `chained-pr` por tamaño. Forecast ~1500 líneas autoradas (10 tareas). Boundary RDD inicial: `39f7b0c`.
- L5 (2026-12-21, T1): `Mantenimiento::ESTADOS_ABIERTOS` + `scopeAbiertas` como definición única; usados en `tieneOrdenAbierta` (ProcesoMantenimientoService) y en el filtro de candidatas de ClimaEstrategiaService; guard de otra orden abierta en `aprobarMantenimiento` (mensaje nuevo en español). Decisión: `PanelControlService::mantenimientosPendientes` NO se toca — su semántica "pendientes = programado + en curso" está fijada por `PanelControlServiceTest` con comentario explícito; es otra regla, no una duplicación. `idsEmpleadosOcupados` (:537) tampoco se toca: es ocupación por fecha, no el gate de abiertas (se revisa en T8). RED observado: 6 fallos (check-umbrales con vencida, crearOrdenSugerida con vencida, sugerencias clima con vencida, guard de aprobación ×3 estados). GREEN: 6/6. Suite: 1023 passed, 9 skipped, 0 failed (260 s). Pint --dirty: 7 archivos limpios. Diff: +107/-3. Commit e71d6b1; assess nativo: medium, review_due=false (under_budget), boundary sigue en 39f7b0c. Risk: none (consumidores compartidos del gate cubiertos por spec y tests; contador del dashboard preservado).
- L6 (2026-12-21, T2): re-aviso diario dentro del gate existente (caché diaria + `mantenimiento_hora_recordatorio`). `obtenerVencidos()` se consulta ANTES de `marcarMantenimientosVencidos`: las que recién vencen reciben su aviso único de transición y entran al re-aviso al día siguiente (sin duplicación interna el día 1). `reavisarVencidos()` reusa `crearNotificacionVencido` (interna, best-effort). El email reusa `MantenimientoProgramadoRecordatorio` con tercer parámetro opcional `$vencidos` (firma retrocompatible) y sección "VENCIDOS" + asunto propio cuando solo hay vencidas; el gate ahora también dispara con vencidas aunque no haya órdenes para hoy. RED: 2 fallos (re-aviso interno+email, email solo con vencidas); el test de no-duplicación pasa antes y después. GREEN: 6/6 en el archivo. Suite: 1026 passed, 9 skipped, 0 failed (276 s). Pint: 4 archivos limpios. Bug de test corregido en el camino: `MailMessage` usa `introLines`/`outroLines`, no `$lines`. Commit f4c66ce; assess: under_budget (412 líneas acumuladas), boundary sigue en 39f7b0c.
- L7 (2026-12-21, T3): `check-umbrales` cuenta maquinarias con error y devuelve FAILURE si alguna falló (el `Log::error` por máquina ya existía); línea de resumen con el conteo. Verificado en vendor: el scheduler despacha `ScheduledTaskFailed` cuando el comando sale con exit ≠ 0 y pisa el 'ok' del `Finished`; el camino manual (`ConfiguracionMantenimiento::registrarEjecucion`) ya mapea exit ≠ 0 → 'error'. Por eso NO se tocaron listeners: el panel muestra el error solo. Atraso: `EstadoProcesosService` agrega `atrasado` + `ultima_esperada` comparando `ultima_at` contra `getPreviousRunDate` del cron con margen de 15 min (evita falso atraso mientras el scheduler está por correr); sin ejecuciones registradas no se marca atraso. Badge "Atrasado" en la columna Resultado con el patrón existente (`bg-resina-suave text-resina` + `flux:icon.clock`), tooltip con la corrida esperada. RED: 5 fallos (exit FAILURE, atraso ×3, badge). GREEN: 5/5. Suite: 1031 passed, 9 skipped, 0 failed (223 s). Pint: 5 archivos limpios. Commit 2f10c88; assess limpio (con --untracked-scope=exclude): medium, under_budget, 552 líneas acumuladas, boundary sigue en 39f7b0c.
- L8 (2026-12-21, T4): regla de limpieza en `ProcesoMantenimientoService::limpiarOrdenesDuplicadas()` (arquitectura: la regla vive en el servicio); comando nuevo `mantenimiento:limpiar-duplicados` solo presenta el resultado. Prioridad: en curso > programado > vencido; desempate por fecha_programada y luego id (determinístico). Una transacción para toda la corrida; borrado lógico (SoftDeletes + Auditable ya del modelo); nunca toca completadas; idempotente. Conjunto acotado por definición (solo abiertas); prioridad resuelta en PHP sin SQL crudo. RED: 4 fallos (comando inexistente). GREEN: 4/4 (prioridad, vencida más antigua, no toca completadas/sin duplicados, idempotencia). Suite: 1035 passed, 9 skipped, 0 failed (283 s).