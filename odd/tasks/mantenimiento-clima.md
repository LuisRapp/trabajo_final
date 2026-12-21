# Mantenimiento sugerido por clima

Objetivo: cerrar el loop del proceso de clima: cuando en la ventana hay ≥2 días no operativos y al menos uno es "apto" para mantener máquinas, avisar al usuario con la lista de máquinas ≥90% del umbral (sin orden abierta) y dejar que cree la orden desde ahí, reusando el flujo de mantenimiento existente.

- Rama: `main`
- Entrega: `ask-on-risk`
- Test runner: `php artisan test`

## Specs

- **S1 — Umbral de aviso unificado en 90%**: `mantenimiento_umbral_pct` pasa de 80 a 90 como default. Quedan dos umbrales: 90% (aviso / creación manual) y 100% (orden automática por `mantenimiento:check-umbrales`).
- **S2 — Día "apto" para mantenimiento**: un día no operativo es apto si es por barro/saturación ("Saturación alta + nubosidad + poco viento") o si es por lluvia con precipitación < tope (`mantenimiento_lluvia_max_mm`, default 25 mm) y sin pronóstico de tormenta (código WMO 95/96/97/99). Requiere pedir `weather_code` a Open-Meteo.
- **S3 — Regla unificada de candidatas**: máquinas del lote con `umbral_toneladas` configurado, sin orden abierta, con porcentaje desde el último cierre ≥90%; solo cuando hay ≥2 días no operativos en la ventana y ≥1 apto. Esta única regla alimenta la tarjeta de clima, la decisión REACCION (mantenimiento vs suspensión) y la notificación. Consecuencia: con 1 día no operativo (o 2 sin apto) no se sugiere mantenimiento y REACCION recomienda suspensión.
- **S4 — Notificación**: al cumplirse la condición, enviar a los usuarios configurados en "Umbral" una notificación `mantenimiento_sugerido` por lote, con dedupe (una pendiente por usuario/lote) y marcada accionada al crear la orden o cuando la condición deja de cumplirse.
- **S5 — Creación directa**: la notificación abre una pantalla con la lista (máquina, %, lote, día apto) y un botón "Crear orden" por máquina. El botón crea la orden directo reusando el flujo (fecha = día apto, asignación de personal, verificación de stock, propuesta de compra, notificación y mail), con permiso `crear-mantenimientos`.

## Tasks

- [x] T1 Umbral 90 + tope de lluvia (config/clima.php, ClimaConfiguracionService, ConfiguracionClima + vista)
- [x] T2 `weather_code` + clasificación de día apto (ClimaApiService, ClimaAnalisisService)
- [x] T3 Regla unificada de candidatas (ClimaEstrategiaService)
- [x] T4 Notificación + dedupe + auto-resolución (migración `lote_id`, AnalizarDecisionesClimaticas, UI de notificaciones)
- [x] T5 Pantalla + creación directa (ProcesoMantenimientoService, ruta, Livewire SugerenciasMantenimiento)
- [x] T6 Tests (ClimaEstrategiaTest actualizado, apto, notificación, crearOrdenSugerida)

## Log

- L1 (2026-12-21): "sobre el punto 2 que ahora lo explicaste en criollo okey. confirmo lo del punto 1 y me parece lo mas logico y lo del openmeteo implementalo porque hay veces que no llueve mucho pero es fea la tormenta y no podes trabahar" — autorización para implementar la regla unificada, el tope de 25 mm y el `weather_code` de tormenta.
- L2 (2026-12-21): Implementado T1–T6. Suite completa: 1017 passed, 9 skipped. Nuevos tests: `ClimaMantenimientoAptoTest` (4), `ClimaMantenimientoSugeridoTest` (2), gate en `ClimaEstrategiaTest` (2), `crearOrdenSugerida` en `CheckMantenimientoUmbralesTest` (2). Migración `2026_12_21_000001_add_lote_id_to_notificaciones_sistema_table`.
