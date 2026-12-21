# Proceso climático automatizado

Objetivo: cerrar el loop del proceso climático (medir acierto, hacer visible el valor) y mejorar su eficiencia de fondo sin cambiar su diseño: fallo-open, caché, persistencia con fuente, y los comandos `clima:real` (00:30), `clima:decisiones` (cada 6h) y `clima:analizar` (06:00, a retirar por redundante).
Rama: `fix/proceso-clima` · Entrega: `ask-on-risk` · Runner: `php artisan test`

## Specs

- **S1 — Retirar `clima:analizar`.** El comando es redundante con `clima:decisiones`: hace su propia llamada a Open-Meteo (`daily=precipitation_sum`), no persiste nada y su notificación está comentada. Se elimina el comando, sus tests, su registro en `routes/console.php` y su fila en `EstadoProcesosService::procesos()`. Se elimina la constante `UMBRAL_LLUVIA` duplicada (D9). `mantenimiento:check-umbrales` no consume su salida, así que nada se rompe.
- **S2 — Métrica de precisión del pronóstico.** `ClimaAnalisisService::tasaAcierto($lote, $dias = 30)` compara `estado_pronostico` contra `estado_real` ya persistidos, normalizando a "trabajable" (`OPERATIVO`/`OPERATIVO_CONDICIONAL`) vs "no trabajable" (`INACTIVO`), excluyendo fines de semana. Devuelve `{aciertos, total, porcentaje}`; con `total === 0` devuelve `porcentaje = null`. La tarjeta muestra la línea *"Precisión del pronóstico (30 días): 82% · N días comparados"* en la cabecera del bloque de pronóstico; sin muestra muestra *"sin muestra todavía"*.
- **S3 — Costo de un día caído visible.** La tarjeta muestra "Costo de un día caído: $X en jornales" como pie del tile "Días no operativos" (el costo es el valor unitario de ese indicador), usando `ClimaAnalisisService::calcularCostoEstructuralDiario($lote)` = **solo mano de obra (jornales)**, que se paga igual aunque no se trabaje. La maquinaria alquilada **no** cuenta: se paga por tonelada producida y en un día caído no hay producción. No se inventa ahorro ni toneladas recuperadas.
- **S4 — Fallo-open claro y consistente.** Si la API falla, la tarjeta del dashboard no desaparece: muestra "Sin datos de clima — se asume operativo" con la fuente `fallback`, alineada con el parte diario. El fallo-open (no bloquear) se mantiene; lo que cambia es que se avisa.
- **S5 — Mantenimiento y clima con la misma regla (D13).** `ProcesoMantenimientoService::resolverFechaProgramadaPorClima` deja de re-derivar la lluvia con `ClimaAnalisisService::UMBRAL_LLUVIA` hardcodeado y `str_contains($razon, 'lluvia')`. Consume el `estado` que ya calculó `mapearDiasInactivos` (INACTIVO = lluvia/barro) y el umbral configurable `umbral_lluvia_mm`.

## Tasks

| ID | Specs | Ruta | Estado | Evidencia |
|---|---|---|---|---|
| T1 | S1 | inline | hecho | `724ea41` |
| T2 | S2 | inline | hecho | `178046d` |
| T3 | S3 | inline | hecho | `056be4b` |
| T4 | S4 | inline | hecho | `056be4b` |
| T5 | S5 | inline | hecho | `b81c6f7` |
| T6 | S2–S4 (diseño) | inline | hecho | `ffaaa5a` |
| T7 | deuda (D8/D10/D13/SelectorLote) | inline | hecho | `fec60b7` |
| T8 | S2–S3 (integración al diseño) | inline | hecho | — |

## Log

- **L1** (2026-12-21, verbatim): "podrias correr vos tu auditoria? me interesa que se note realmente el valor de este proceso y mejorar su eficiencia de fondo porque nose cuanto mas puede crecer el sistema, el proceso necesita cerrrar ese loop. lo de medir aciertos es discutible nose cuanto conviene agregarlo, en el punto 2 de costo evitado/tn recuperadas tenes razon y lo del ultimo punto 3, fijate si realmente vale la pena y le mandamos."
- **L2** (2026-12-21, verbatim): "podrias leer lo que te falto? y despues hacemos juntos el plan de correccion?"
- **L3** (2026-12-21, verbatim): "Mandale, hagamos ese plan"
- **L4** (2026-12-21). Plan acordado en 4 bloques, orden 1→2→3→4: (1) retirar `clima:analizar` + D9; (2) métrica de acierto (solo por estado, datos ya guardados); (3) costo estructural visible + fail-open claro; (4) D13 (mantenimiento consume la regla canónica de clima). Postergado: botones de acción, snapshot por lead-time, rate-limit/backoff. La frecuencia de `clima:decisiones` queda como decisión pendiente, no se toca.
- **L5** (2026-12-21). T1: retirado `AnalizarRiesgoClimatico` (comando + 4 tests), registro en `routes/console.php` y fila en `EstadoProcesosService::procesos()`. `EjecucionAutomatizacionTest` reusó `clima:decisiones --lote=1` como ejemplo. Docs alineados (`TAREAS_PROGRAMADAS_SCHEDULER.md`, `DEUDA_TECNICA.md` D9 resuelta/D8/D10, `GUIA_DESPLIEGUE_PRODUCCION.md`). Los docs de diseño congelados (`2.-Análisis`, `3.-Diseño`) quedan sin tocar por ser entregables históricos. Verificado: 153 passed, 2 skipped en clima/mantenimiento/procesos.
- **L6** (2026-12-21). T2: `ClimaAnalisisService::tasaAcierto($lote, $dias = 30)` compara `estado_pronostico` vs `estado_real` normalizando a trabajable/no trabajable y excluyendo fines de semana. La tarjeta muestra "Precisión del pronóstico (30 días): X%" solo con muestra. Test `ClimaPrecisionTest` (4 casos). Verificado: 40 passed en filter `Clima`.
- **L7** (2026-12-21, verbatim): "hay algo, una maquina alquilada no representa costo en un dia caido porque el alquiler es por tn producida osea pago x plata por cada tn que produzco no es x plata por cada dia"
- **L8** (2026-12-21). Corrección de S3 (L7): `calcularCostoEstructuralDiario` sumaba `meta_diaria × costo_por_tonelada` de maquinaria alquilada, pero el alquiler es por tonelada (0 tn en un día caído = $0). Se retira la maquinaria; el costo de un día caído queda = jornales. T3 (costo visible en la tarjeta) y T4 (fail-open claro: "SIN DATOS — se asume operativo" en vez de ocultar la tarjeta) implementados con tests (`ClimaMetaTest` reescrito, `SelectorLoteTest` +1 caso).
- **L9** (2026-12-21). T5 (D13): `resolverFechaProgramadaPorClima` consume el `estado` de `mapearDiasInactivos()` (INACTIVO con `!isWeekend()`, para no confundir el no-laboral) en vez de re-derivar `UMBRAL_LLUVIA` + `str_contains($razon, 'lluvia')`. Además usa el umbral configurable vía el `estado` ya calculado. `CheckMantenimientoUmbralesTest` actualizado (assert fecha = día de lluvia). Verificado: 165 passed, 2 skipped en clima/mantenimiento/procesos.
- **L10** (2026-12-21, verbatim): "necesito que lo que cambiaste en el front lo sometas a un analis de diseno, para mi solo agregaste cosas y no es asi, tiene que integrarse en el diseno. lo de la frecuencia dejalo como esta y lo de lo pendiente de la deduda tecnica solucionalo"
- **L11** (2026-12-21). T6 (diseño): la precisión y el costo de un día caído pasaron de dos `<p>` sueltos bajo el header a un footer integrado (`rounded-lg border-arena` + `type-caption` + valor `text-sm font-medium text-tinta`), siguiendo `rediseno-front-uniforme`. T7 (deuda): D8 batcheado (un solo `whereIn` de jornales en `calcularCostoEstructuralDiario`); D10 (`AnalizarDecisionesClimaticas::handle` extraído a `analizarLote`); D13 completo (`obtenerTipoPreventivo` ya usaba `comportamiento`); `SelectorLote` → `SelectorLoteService`. La frecuencia de `clima:decisiones` queda como está (no regulable por el usuario).
- **L12** (2026-12-21, verbatim): "che la tarjeta del costo de un dia caido quedo re fea ahi [Image 1] ademas. no veo nada de los otros cambios en el front"
- **L13** (2026-12-21). T8: se elimina el footer de dos tiles sueltos. El costo pasa a pie del tile "Días no operativos" ("Costo de un día caído: $X en jornales") y la precisión a subtítulo de la cabecera de "Pronóstico operativo (7 días)" ("Precisión del pronóstico (30 días): X% · N días comparados", o "sin muestra todavía" si no hay datos). Ambos se calculan también en el camino de fallback (no dependen del pronóstico de hoy). `SelectorLoteTest` suma un caso que verifica ambos textos. Diagnóstico de "no veo los otros cambios": `clima_dias_lote` no tenía ningún `estado_real` en la base de dev, así que `tasaAcierto` devolvía `porcentaje = null` y la línea se ocultaba; se corrió `clima:real` para los días hábiles con pronóstico del lote 16 (5 días: 80%).
