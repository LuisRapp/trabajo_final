# Densidad de escritorio (Fase 2 del plan de UX)

Objetivo: bajar la densidad visual de las pantallas más pesadas sin cambiar datos ni navegación.
Rama: `main`. Runner: `php artisan test` + `npm run build`.

## Specs

- **S1** — Panel de Control: los 6 KPIs sueltos con ícono en pill pasan a un solo card con dos grupos (Operación / Económico), igual que Estadísticas Forestales.
- **S2** — Detalle de propuesta de asignación: se eliminan las cards anidadas y las bandas de color (tinta/pino/musgo); títulos en `type-caption` con contador, columnas separadas por borde.
- **S3** — Control de stock: los 4 KPIs pasan a un solo card y la tabla de lotes baja de 11 a 8 columnas (Insumo + Proveedor, Fecha + Tipo, Precio · Valor).
- **S4** — Estado de procesos: las tres tablas usan `.data-table` y `x-ui.table-container`, los títulos `x-ui.card-header`, las píldoras pasan a `x-ui.badge`, y se agrupan columnas (automatizaciones 6 → 4; clima 6 → 5).

## Tasks

- **T1** — S1: dashboard. — inline — [x]
- **T2** — S2: detalle de propuestas. — inline — [x]
- **T3** — S3: control de stock. — inline — [x]
- **T4** — S4: estado de procesos. — inline — [x]
- **T5** — Ventas: revisado, sin cambios. La lista (8 columnas) y el detalle (6) ya están en `data-table` con `layout` normal; no había anidación ni densidad que justifique churn.

## Log

- L1 — "vamos con la fase 2 entonces?" → ejecutar los 4 puntos pendientes del plan de densidad.
- L2 — Ventas se revisó y quedó sin cambios: la tabla principal ya usa 8 columnas con badge solo en estado y el detalle 6; el peso estaba en estado-procesos (clases repetidas `px-4 py-3`, `text-lg`, píldoras inline).
