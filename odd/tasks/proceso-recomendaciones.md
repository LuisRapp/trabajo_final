# Proceso de recomendaciones (propuestas de asignación)

Objetivo: reparar el proceso de propuestas de asignación automática (RF-19 / PA-03) sin cambiar su diseño: un solo disparador, `applied` inmutable, la orden de compra no puede romper un confirmar exitoso y el motor estima de forma coherente.
Rama: `fix/proceso-recomendaciones` · Entrega: `ask-on-risk` · Runner: `./vendor/bin/pest` (host, php 8.2)

## Specs

- **S1 — Un solo disparador.** Las propuestas se generan al guardar la planificación de tareas (`UC-65` paso 6) y con el botón manual "Generar sugerencias". Crear un lote o cambiar su estado/especie/superficie/tarea principal no genera nada. El proceso es obligatorio en el flujo real porque el parte diario consume el personal y la maquinaria asignados.
- **S2 — `applied` es terminal.** Una propuesta aplicada nunca vuelve a `closed` por confirmar otra propuesta ni por guardar asignaciones manuales del lote. `applied_at` sobrevive. Reconfirmar una propuesta aplicada informa "ya aplicada" sin reportar error ni éxito falso.
- **S3 — La orden de compra no rompe el confirmar.** Si el envío del email falla, la propuesta sigue aplicada y el usuario ve un resultado correcto. El envío corre fuera de la transacción y en cola.
- **S4 — Sin destinatarios inventados.** Los destinatarios de la orden de compra se eligen como **usuarios** en Parámetros de propuestas; si no hay ninguno, se usa `PURCHASE_ORDER_EMAILS`, después el capataz seleccionado y por último `MAIL_ADMIN_EMAIL`. Sin ninguno de esos, no se envía nada. Nunca a `admin@example.com`.
- **S5 — Máquinas coherentes.** `suggested_machinery_count` puede ser 0 cuando el histórico no usó máquinas. Sin máquinas sugeridas no se proponen operarios ni filas de maquinaria. Sin histórico **no se deja en cero**: se usan los parámetros configurables de S14.
- **S6 — La baja confianza se ve.** Si `meta.review_required`, el detalle muestra una advertencia de estimación por defecto con el fallback usado. Sin variables muertas en `confirmar()`.
- **S7 — Superficie del lote por defecto.** La superficie se carga al crear el lote. En la planificación de tareas es **opcional**: si no se rectifica, la tarea usa la superficie del lote (`meta.area_source = 'lote_total'`) y eso **no** marca la propuesta como dudosa.
- **S8 — Insumos son candidatos.** Los insumos sugeridos se persisten con `selected = false`; el usuario elige. No inflan la orden de compra por defecto.
- **S9 — El ranking mide rendimiento.** Empleados y maquinarias se ordenan por **toneladas por día** del histórico (tn = `SUM(COALESCE(peso_neto, peso_bruto - tara, 0)) / 1000 / días`), con días de historial como desempate. El valor visible es tn/día cuando existe.
- **S10 — El ranking usa las dos fuentes.** Si el histórico a nivel carga no alcanza, se completa con los registros a nivel parte diario, igual que ya hace el cálculo de estimaciones.
- **S11 — Una máquina por tipo.** La selección cubre primero un tipo de cada uno (arrastre, corte, carga) y **nunca repite un tipo conocido**: la grúa carga al camión y el skidder saca los árboles del monte; dos grúas o dos skidders no aportan. Con una sola máquina manda la grúa (es la que carga).
- **S12 — Insumos dados de baja no aparecen.**
- **S15 — Capacidad compartida.** Tipos de maquinaria y roles laborales comparten el enum `CapacidadCuadrilla` (`extraccion`, `carga`, `corte_mecanico`, `corte_manual`, `transporte`, `apoyo`). Se declara en el catálogo, no se adivina por el nombre. **Corte mecánico ≠ corte manual**: procesadora + operario de corte contra motosierrista sin máquina; una máquina no puede declararse `corte_manual` ni `apoyo`. **Un operario por máquina**, con el rol de la misma capacidad (lo usa el parte diario).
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
| U17 | S15 | inline | hecho | enum `CapacidadCuadrilla` + columna en tipo de maquinaria y rol laboral |
| U18 | S15 | inline | hecho | la selección de maquinaria lee `tipo_maquinarias.categoria`; el nombre es solo respaldo |
| U19 | S16 | inline | hecho | plantillas de cuadrilla en config + `AsignacionCuadrillaService` (cuadrillas por objetivo) |
| U20 | S16 | inline | hecho | disponibilidad por capacidad (`AsignacionDisponibilidadService`) como única fuente de la regla de ocupación |
| U21 | S16 | inline | hecho | candidatos desde el plan (pool por capacidad, operarios 1:1) y detalle explicando cuadrillas y faltantes |
| U22 | S16 | inline | hecho | pantalla de plantillas en Parámetros de propuestas (etapa 3) |
| U23 | S17 | inline | hecho | medición de aceptación (`seleccion_inicial` / `aplicacion`) y resumen en el listado |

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

- **L15** (2026-11-29, verbatim): "pasa que el corte puede ser un motosierrista o una procesadora, si no tenes procesadora o ese trabajo no demanda de una se mandan procesadora. por eso considero que el tipo de rol laboral tambien deberia tener un comportamiento, porque hay operarios de maquinaria,  operario de carga, operario de transporte, operario de corte, operario de extraccion, operarrio de motosierra, peon general. que va en relacion de cada maquinaria. encima no es obligatorio lo de que sea excatamente la cuadrilla podes tener armados de 2 skidder y 1 grua. o mas de un motosierrista. nose como modelar eso. y que los dias objetivos sean globales"
- **L16** (2026-11-29, verbatim): "no, la procesadora tiene un operario de corte. el motosierrista es el loco que solo usa una motosierra. es un operario por maquina si, es importante que esten igual porque despues uso sus datos para el parte diario."
- **L17** (2026-11-29). Modelo acordado para la etapa 2: la cuadrilla es una **plantilla con cantidades** y su rendimiento (`dias_por_ha`) es propiedad de la plantilla, no del tipo de tarea. Líneas con capacidad, cantidad y provisión (máquina / persona / ambas, p. ej. corte = procesadora o motosierrista). Cuadrillas = `max(1, min(ceil(base / dias_objetivo_global), disponibles))`; disponibles = mínimo por capacidad requerida. Operarios derivados 1:1 por máquina. El sistema no sustituye el piso: si falta un tipo, avisa y decide la persona.
- **L18** (2026-11-29). Etapa 1 implementada: `CapacidadCuadrilla`, columnas `tipo_maquinarias.categoria` y `roles_laborales.comportamiento`, selects y badges en ambos catálogos, validación `in:` y tests. No cambia todavía la selección de candidatos.
- **L19** (2026-11-29). Suite: 899 passed, 9 skipped.

- **L20** (2026-11-29, verbatim): "no hdp. hiciste mal. capacidad corte mecanico maquina procesadora persona operario corte. capacidad corte manual maquina - persona motosierrista"
- **L21** (2026-11-29). Corrección sobre el commit `a7a3154` (enmendado): `corte` se separa en `corte_mecanico` (procesadora + operario de corte) y `corte_manual` (motosierrista, sin máquina). `CapacidadCuadrilla::admiteMaquina()` impide que un tipo de maquinaria declare `corte_manual` o `apoyo`; el select y la validación usan esa lista. Las plantillas de la etapa 2 declaran la capacidad exacta y, si falta la procesadora, el respaldo es una línea `corte_manual`.

- **L22** (2026-11-30, verbatim): "por que ahora se pueden asignar cero maquinas? por si hay tareas que no las necesitan?. que seria insumos sin tildar?. como voy a configurar los destinatarios de las ordenes de compra y de las asignaciones? no entiendo lo de maquinas sin historico. la superficie de la tarea que sea asi, cuando yo creo un lote tengo que cargar una tarea, si no rectifico superficie que tome la del lote completo, para algo la cargue cuando estaba creando el lote. ranking que tome el peso neto para hacer el tn/dia."
- **L23** (2026-11-30, verbatim): "3. Destinatarios de las ordenes de compra- me gusta tu propuesta. Punto 7, dejalo como capacidad en la cuadrilla"
- **L24** (2026-11-30). Ajustes aplicados: superficie de tarea opcional con caída a la del lote y sin `review_required` por ese motivo; ranking con `peso_neto` y sin el fallback `bruto - tara`; destinatarios de la orden de compra como usuarios configurables (clave `propuestas_destinatarios_oc`), con la cascada anterior como respaldo. El label queda "Capacidad en la cuadrilla".

- **L25** (2026-11-30). Etapa 2.a: `categoriaMaquinaria()` lee `tipo_maquinarias.categoria` y solo cae al nombre si el tipo no está categorizado. Las tres consultas de maquinaria traen `tipo_categoria`. Test: un tipo "Tractor común" declarado `carga` gana la carga aunque su nombre no diga grúa, y un tipo "Grúa" declarado `extraccion` no la ocupa.
- **L26** (2026-11-30). Pendiente etapa 2.b: plantilla de cuadrilla (días/ha por plantilla, líneas con cantidad y provisión, respaldo `corte_mecanico` → `corte_manual`), cálculo de cuadrillas por `objetivo_dias` global con tope por disponibilidad, y personal propuesto por `roles_laborales.comportamiento` (con respaldo por nombre).

- **L27** (2026-11-30, verbatim): "arranca con la 2b si"
- **L28** (2026-11-30). Etapa 2.b: `config/propuestas.php` con `objetivo_dias` y una plantilla por tipo de tarea (`dias_por_ha` + líneas con capacidad, cantidad, provisión y respaldo). `AsignacionCuadrillaService` calcula cuadrillas = `max(1, min(ceil(base/objetivo), disponibles))`, resuelve respaldos y devuelve requerimientos. `AsignacionDisponibilidadService` es la única fuente de la regla de ocupación. Los candidatos salen del plan (pool por capacidad con tn/día, operarios 1:1).
- **L29** (2026-11-30). La pantalla de Parámetros queda con **días objetivo** + destinatarios. Se retiran `personas_por_ha`, `maquinarias_por_ha`, `dias_por_ha`, `equipo_sugerido` y `maquinarias_sugeridas`: ahora son consecuencia de la plantilla y las cuadrillas. Las plantillas se editan en config hasta la etapa 3.
- **L30** (2026-11-30). Suite: 910 passed. SQL de las consultas nuevas validado contra Postgres 15 en una transacción con rollback (la base de desarrollo no tiene la migración nueva porque el contenedor corre la imagen de producción).

- **L31** (2026-11-30). Etapa 3: las plantillas se editan en Parámetros de propuestas (rendimiento, líneas con capacidad/cantidad/provisión y respaldo, agregar y quitar líneas). Se persisten en `configuracions` bajo la clave `propuestas_plantillas`; el planificador las lee de ahí y, si no hay override, usa las de `config/propuestas.php`. `restaurar` devuelve las de fábrica.

- **L32** (2026-11-30). Medición de aceptación: `meta.seleccion_inicial` al generar, `meta.aplicacion` al confirmar (ids aplicados, `modificada`, cambios por recurso). `PropuestaAsignacionService::resumenAceptacion()` cuenta solo las propuestas con medición y el listado muestra el porcentaje confirmado sin cambios de los últimos 90 días. Cierra el plan original del audit.

- **L33** (2026-11-30, verbatim): "para tipo maquinaria. seria interesante dejar una sin definir o otra categoria porque capaz hay que registrar maquinas que no son de las 4 categorias que ya tenemos."
- **L34** (2026-11-30). Se agrega `otra` a `CapacidadCuadrilla`: una máquina (o rol) que no participa de la cuadrilla. Vacío sigue siendo "sin definir" (el sistema infiere por nombre); `otra` lo desactiva a propósito. Las plantillas solo ofrecen capacidades de cuadrilla (`valuesCuadrilla()`: sin transporte ni otra) y el respaldo solo `corte_manual`/`apoyo`. El seeder ya no asume `apoyo` para roles desconocidos: los deja en `otra`. Además la propuesta solo lista candidatos de las capacidades que pide la cuadrilla.

- **L35** (2026-11-30, verbatim): "pero esas cantidades de los insumos no deberian cargarse manualmente, deberian ser una sugerencia automatica basada en el consumo de lotes anteriores de esa tarea. esos datos nacen del parte diario, ademas revisar si hay en stock y en caso de exisitir en stock que la orden informe que hay y que se puede retirar."
- **L36** (2026-11-30). Insumos: la cantidad de semana 1 sale de la mediana del consumo diario **imputado al parte diario** para esa tarea (`movimiento_stocks.id_parte_diario`) × 7 días, calculada en PHP (portable, ya no depende de `percentile_cont`). Respaldo: reparto ponderado viejo y después consumo global. Se agregan `stock_disponible` y `cantidad_a_comprar` al pivote: la orden informa necesita / hay / comprar, avisa "retirar, no comprar" si el stock alcanza, y el costo es solo de lo comprado. Se calcula al generar, así el detalle lo muestra antes de confirmar. Se quitaron los fallbacks de destinatarios por email de empleados: la orden va a usuarios configurados → `PURCHASE_ORDER_EMAILS` → admin.
- **L37** (2026-11-30). Corregido el layout del detalle: la alerta de baja confianza había quedado dentro del grid de dos columnas.

- **L38** (2026-11-30, verbatim): "vamos con la a pero me gustaria que estudies esto ... Recepción parcial ... Ingreso sin orden ... Cierre manual ... Origen como texto ... Total_real calculado, no guardado."
- **L39** (2026-11-30). Órdenes de compra reales (`ordenes_compra` + `orden_compra_items` + `movimiento_stocks.id_orden_compra`). Decisiones: precio real = promedio ponderado derivado; cantidades recibidas y totales derivados; estado derivado con `fecha_cierre` como única decisión almacenada; `origen_tipo` + `origen_id`; ingreso sin orden permitido con `id_orden_compra` nulo. Pantalla `Órdenes de compra` (`ver-ordenes-compra`, `gestionar-ordenes-compra`) para recibir y cerrar. La propuesta guarda `meta.orden_compra` y el detalle muestra el número. La orden se crea al confirmar la propuesta, antes de enviar el mail.

- **L40** (2026-11-30, verbatim): "pasa que el punto 4 dejalo como esta. una recepcion mal cargada se ajusta con un movmiento tal cual esta porque deja trazabilidad o sino cualquiera pueda tocar. y sacar lo de sobrante a que te refereis?"
- **L41** (2026-11-30). Regla de corrección: las recepciones no se editan ni se borran; se ajustan con un movimiento de stock con su trazabilidad. La orden solo deriva de entradas imputadas, así que un ajuste no la altera. Se reemplazó el test de anulación por uno de ajuste. El sobrante se mantiene visible (era el pedido original).
