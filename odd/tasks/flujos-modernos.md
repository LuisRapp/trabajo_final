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

## Tasks

- T1 — Componente `x-ui.slide-over` + `nuevo()`/`cerrarPanel()` en `Clientes`. — [x] commit `826b3d8`
- T2 — Migrar `clientes` (prueba del patrón). — [x] commit `826b3d8`
- T3 — Migrar `proveedores`. — [ ]
- T4 — Lote simple: insumos, empleados, choferes, usuarios, maquinarias, adelantos, recibos. — [ ]
- T5 — Lote catálogos: roles laborales, histórico de roles, categorías de madera, unidades de medida, lista de precios, tipos de maquinaria, tipos de mantenimiento. — [ ]
- T6 — Lote flujos largos (drawer ancho o wizard): lotes, mantenimientos, cargas, kits, asignaciones por lote. — [ ]
- T7 — Patrones de dominio: repetir último registro, cálculo en vivo en cargas, borrador con autoguardado. — [ ]

## Log

- **L1 (verbatim):** "listo. ahora necesito seguir con el trabajo de diseno de front. vi que unificaste y aplicaste estandares. ahora necesito mejorar flujos de trabajo, presta atencion a como lo hace venta, en lugar de abrir otra pestana abre un panel lateral,parte diario y liquidaciones tambien tiene un flujo mas o menos moderno. necesito eso que estudies los flujos de trabajo para modernizarlos donde se pueda. la idea es que el sistema utilice la manera que tiene la industria actual, nose si me explico"
- **L2 (verbatim):** "tampoco hace falta que te quedes con el patron de esos 3, si ves que hay patrones mejors o patrones especificos para este ambito que podes aplicar te creo"
- **L3 — Diagnóstico:** 22 de 25 pantallas con `x-tab-nav` usan la pestaña "Nuevo" que reemplaza el listado. Solo `ventas` y `gestion-stock` usan panel lateral.
- **L4 — Prueba del patrón en `clientes`:** creado `x-ui.slide-over` (backdrop `bg-tinta/40` + `backdrop-blur`, panel derecho `inset-y-0`, header con `card-header`, body `overflow-y-auto`, footer por slot, cierre por X, backdrop y `Escape`). La migración de `clientes` quedó casi entera en Blade porque el componente ya tenía el estado necesario: `guardar()` pone `tab_activo='listado'` y `editar()` lo pone en `'nuevo'`. Se agregaron solo dos métodos de UI: `nuevo()` (limpia y abre) y `cerrarPanel()` (cierra, limpia y limpia errores). **No se tocó `authorize`, ni `guardar`, ni el servicio**. Se quitó el `x-tab-nav` de "Nuevo/Listado": ahora el listado queda siempre visible y el alta/edición entra por la derecha. Tres tests nuevos: el panel arranca vacío tras editar otro registro, cerrar limpia el formulario, y ante error de validación el panel sigue abierto. Verificación: `view:cache` OK, `npm run build` OK (las clases del panel ya existían en el CSS por `ventas` y `gestion-stock`, el hash no cambió), `ClientesTest` 8/8 y suite completa **855 passed / 9 skipped / exit=0**.
