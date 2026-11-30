# Proceso de recomendaciones (propuestas de asignación)

Objetivo: reparar el proceso de propuestas de asignación automática (RF-19 / PA-03) sin cambiar su diseño: un solo disparador, `applied` inmutable, la orden de compra no puede romper un confirmar exitoso y el motor estima de forma coherente.
Rama: `fix/proceso-recomendaciones` · Entrega: `ask-on-risk` · Runner: `./vendor/bin/pest` (host, php 8.2)

## Specs

- **S1 — Un solo disparador.** Las propuestas se generan al guardar la planificación de tareas (`UC-65` paso 6) y con el botón manual "Generar sugerencias". Crear un lote o cambiar su estado/especie/superficie/tarea principal no genera nada. El proceso es obligatorio en el flujo real porque el parte diario consume el personal y la maquinaria asignados.
- **S2 — `applied` es terminal.** Una propuesta aplicada nunca vuelve a `closed` por confirmar otra propuesta ni por guardar asignaciones manuales del lote. `applied_at` sobrevive. Reconfirmar una propuesta aplicada informa "ya aplicada" sin reportar error ni éxito falso.
- **S3 — La orden de compra no rompe el confirmar.** Si el envío del email falla, la propuesta sigue aplicada y el usuario ve un resultado correcto. El envío corre fuera de la transacción y en cola.
- **S4 — Sin destinatarios inventados.** Sin `PURCHASE_ORDER_EMAILS` ni `MAIL_ADMIN_EMAIL` configurados y sin emails en los seleccionados, no se envía nada. Nunca a `admin@example.com`.
- **S5 — Máquinas coherentes.** `suggested_machinery_count` puede ser 0 cuando el histórico no usó máquinas. Sin máquinas sugeridas no se proponen operarios ni filas de maquinaria. Sin histórico **no se deja en cero**: se usan los parámetros configurables de S14.
- **S6 — La baja confianza se ve.** Si `meta.review_required`, el detalle muestra una advertencia de estimación por defecto con el fallback usado. Sin variables muertas en `confirmar()`.
- **S7 — Superficie explícita.** La planificación exige `superficie_afectada_ha`. Si una tarea legada no la tiene, `meta.area_source = 'lote_total'` y `review_required = true`.
- **S8 — Insumos son candidatos.** Los insumos sugeridos se persisten con `selected = false`; el usuario elige. No inflan la orden de compra por defecto.
- **S9 — El ranking mide rendimiento.** Empleados y maquinarias se ordenan por **toneladas por día** del histórico (tn = `SUM(COALESCE(peso_neto, peso_bruto - tara, 0)) / 1000 / días`), con días de historial como desempate. El valor visible es tn/día cuando existe.
- **S10 — El ranking usa las dos fuentes.** Si el histórico a nivel carga no alcanza, se completa con los registros a nivel parte diario, igual que ya hace el cálculo de estimaciones.
- **S11 — Una máquina por tipo.** La selección cubre primero un tipo de cada uno (arrastre, corte, carga) y **nunca repite un tipo conocido**: la grúa carga al camión y el skidder saca los árboles del monte; dos grúas o dos skidders no aportan. Con una sola máquina manda la grúa (es la que carga).
- **S12 — Insumos dados de baja no aparecen.**
- **S14 — Defaults configurables.** Los valores sin histórico (equipo sugerido, máquinas sugeridas, persona-día/ha, máquina-día/ha, días/ha) se editan en *Parámetros de propuestas* (`configurar-propuestas`), igual que los parámetros climáticos, con valores de fábrica en `config/propuestas.php`. El proceso nunca genera "cero" por falta de configuración.
- **S13 — Documentación alineada.** RF-19 y PA-03 declaran un disparador; se retiran `LoteObserver` y `ProcessAllocationProposal` de las referencias.

## Tasks

| ID | Specs | Ruta | Estado | Evidencia |
|---|---|---|---|---|
| U1 | S2 | inline | hecho | `67cc2fc`/`8db7e2c` (applied terminal, reconfirmar informa) |
| U2 | S3 | inline | hecho | `8db7e2c` (OC fuera del try) |
| U3 | S4 | inline | hecho | `8db7e2c` (`MAIL_ADMIN_EMAIL` sin default) |
| U4 | S1, S13 | inline | hecho | `67cc2fc` (observer y job duplicado eliminados) |
| U5 | S5 | inline | hecho | `89b964a` (maquinaria 0, maquina-dia null) |
| U6 | S6 | inline | hecho | `89b964a` (aviso de estimación por defecto) |
| U7 | S7 | inline | hecho | `89b964a` (superficie requerida + area_source) |
| U8 | S8 | inline | hecho | `89b964a` (insumos sin tildar) |
| U9 | S9 | inline | hecho | ranking por kg/día (repo + pivots) |
| U10 | S10 | inline | hecho | completar con histórico a nivel parte |
| U11 | S11 | inline | hecho | `puntajeMaquinaria` como desempate |
| U12 | S12 | inline | hecho | insumos borrados fuera del top |
| U13 | S13 | inline | hecho | RF-19, PA-03, Diseño y scheduler actualizados |
| U14 | S5, S14 | inline | hecho | parámetros configurables + pantalla `configurar-propuestas` |
| U15 | S9 | inline | hecho | ranking en toneladas por día |
| U16 | S11 | inline | hecho | selección de una máquina por tipo |

## Log

- **L1** (2026-11-29, verbatim): "necesito una auditoria sobre el proceso automatizado de recomendaciones. que tan util es, se esta aplicando lo que se esperaba, como funcionan los rankings y todo eso, para determinar si es solido y util o pura cascara"
- **L2** (2026-11-29, verbatim): "1- Es un error de la documentacion, es un monton 3 disparadores, con uno como esta es lo mas comodo, ademas es obligatorio usarlo porque con el diseno que tiene en el parte diario llama a la maquinaria y personal asignado. Y despues considero que para que quede bien deberiamos hacer un plan par arreglar todos los bugs, es parte del core del sistema ese proceso"
- **L3** (2026-11-29, verbatim): "mandale"
- **L4** (2026-11-29). Corrección de la auditoría: existen los tres disparadores; `app/LoteObserver.php` está registrado en `AppServiceProvider:39` y encola `ProcessAllocationProposal` en create/estado/especie/superficie/main_task_type. Se elimina el observer por decisión del usuario (L2).
- **L5** (2026-11-29). Datos observados en base de desarrollo: 31 propuestas, 31/31 `fallback_used=global`, 31/31 `confidence=low`, `runs=0`; 5 filas con `applied_at` y `status=closed`. Las filas históricas no se reparan (no se puede saber cuál sigue vigente).

- **L6** (2026-11-29). U1-U4 implementadas con tests: `DisparadoresPropuestasTest` (3), `AllocationProposalsTest` (+5). El correo de OC ya no puede convertir un aplicar exitoso en error; `applied` sobrevive a competidoras y a `liberarRecursos`.
- **L7** (2026-11-29). U5-U8: `suggestFromRuns` acepta mínimo 0 para maquinaria; default `machine_days_per_ha` null; `area_source` en meta; insumos `selected=false`. Tests: `AsignacionMetricasServiceTest` (5), `GenerarPropuestasAsignacionTest` (3).
- **L8** (2026-11-29). U9-U12: ranking por kg/día (`SUM(COALESCE(peso_neto, peso_bruto - tara, 0)) / días`) con días como desempate; nueva columna `rendimiento_kg_dia` en los dos pivotes; fallback a histórico a nivel parte diario; bonus de grúa/skid reducido a desempate (<1 día); insumos con `deleted_at` filtrado. Tests: `RankingPropuestasTest` (5).
- **L9** (2026-11-29). Suite completa en verde: 889 passed, 9 skipped. Pint aplicado. U13: RF-19, PA-03, `3.-Diseño.doc.md` y `TAREAS_PROGRAMADAS_SCHEDULER.md` alineados a un disparador.
- **L10** (2026-11-29). Pendiente fuera de alcance: instrumentar aceptación/edición de candidatos y comparar estimado vs real al cerrar el lote (medir utilidad). Las 5 filas históricas con `applied_at` y `status=closed` no se reparan.

- **L11** (2026-11-29, verbatim): "89b964a- no podemos dejar en cero amigo. de ultima hagamos lo que hicimos con clima que es poder dejar que el usuario ajuste los parametros por defecto. eaefa8e- tiene que ser por tn no por kilos. lo del desempate es porque creo que hay que asegurarse que en cada lote haya una maquina de cada tipo, osea la grua sirve para cargar en el camion y el skidder para sacar los arboles de adentro, no me sirve dos gruas o dos skidders. los datos que esten ahora en el sistema no importa porque son de prueba"
- **L12** (2026-11-29). U14: `config/propuestas.php` + `PropuestasConfiguracionService` (mismo patrón que `ClimaConfiguracionService`) + pantalla `ConfiguracionPropuestas` con permiso `configurar-propuestas`, ruta, link en el sidebar y permiso en el seeder. Sin histórico las estimaciones usan los parámetros; el 0 queda reservado al dato real (tarea hecha a mano).
- **L13** (2026-11-29). U15/U16: `rendimiento_kg_dia` pasa a `rendimiento_tn_dia` (la migración todavía no estaba desplegada, se renombró el archivo). El bonus de grúa/skid se elimina: la variedad de tipos la resuelve la selección (una por categoría, nunca repetida), y dentro de cada tipo el orden es tn/día.
- **L14** (2026-11-29). Suite completa: 896 passed, 9 skipped.
