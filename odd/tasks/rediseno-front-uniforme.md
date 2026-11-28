# Rediseño front uniforme

Objetivo: unificar el aspecto de todas las pantallas del ERP y establecer una jerarquía tipográfica real, sin tocar la capa de negocio.
Rama: `feat/rediseno-front-uniforme` · Entrega: `ask-on-risk` · Runner: `php artisan test` (SQLite) · Build: `npm run build`

## Specs

- **S1 — Alcance exclusivamente front.** Solo se editan `resources/css/app.css` y `resources/views/**/*.blade.php`. Prohibido editar `app/`, `database/`, `routes/`, `config/`, `tests/`.
  Usuario: "me refiero solo al front end, la capa de negocio no, eso yo ya lo limpie en la sesion anterior porfavor no toques eso porque vas a buguear".
  Aceptación: `git diff --name-only` de cada work unit contiene únicamente `.css` y `.blade.php`.

- **S2 — Escala tipográfica única y monótona.** Un solo juego de clases `type-*`. Ningún nivel puede renderizar más grande que su padre.
  Se elimina el estado actual: `h2` con `text-sm` (12 usos) conviviendo con `h3` con `text-base` (30 usos), y `h5` de card a 18px por encima del título de sección.
  Aceptación: existen `type-page-title` 24px/600, `type-section-title` 16px/600, `type-card-title` 14px/600, `type-caption` 12px/500 uppercase, `type-metric` 24px/600 tabular; ninguna pantalla migrada usa tamaños ad-hoc para títulos.

- **S3 — Un solo encabezado de página.** `<x-ui.page-header>` con `title`, `description` opcional, `icon` opcional y slot `actions`.
  Aceptación: cada pantalla migrada tiene exactamente un `x-ui.page-header` como primer bloque y ningún `h1` suelto.

- **S4 — Un solo patrón de contenedor.** `.page-shell` + `.page-stack`. Sin padding horizontal duplicado: `main-content` ya aplica `1rem`; las pantallas migradas no suman `px-4`.

- **S5 — Solo tokens forestales.** Cero clases `slate|gray|zinc|emerald|blue|red|amber|indigo|green|cyan|neutral` en vistas alcanzables.

- **S6 — Tablas industriales.** Columnas numéricas (montos, toneladas, cantidades) con `tabular-nums`; números alineados a la derecha.

- **S7 — Sin layouts inalcanzables.** Se eliminan `layouts/livewire.blade.php`, `components/layouts/app.blade.php` y `components/layouts/app/*`. Se preserva el árbol `components/layouts/auth*` (usado por `livewire/auth/confirm-password.blade.php` y `two-factor-challenge.blade.php`).

- **S8 — Verificación.** `npm run build` sin errores, suite completa en verde, e invariantes por grep.

## Tasks

- T1 — Fundación CSS: escala `type-*` + `.page-shell`/`.page-stack`. Aditivo, no altera clases existentes. — inline — [x] commit `269f0b3`
- T2 — Componentes `x-ui.page-header` y `x-ui.card-header`. Aditivos. — inline — [x] commit `269f0b3`
- T3 — Piloto `empleados` + `ventas`: encabezado de página y encabezado de card. Solo markup. — inline — [x] commit `ab11c22`
- T4 — Lote 1: `dashboard` + las 5 landings de módulo. Se agrega `x-ui.module-card` (reemplaza 3 variantes de card copiadas) y `.type-support`. — inline — [x] commits `06464ea`, `9a1e316`
- T5 — Lote 2: módulo Operaciones (10 pantallas). `page-header` con slot `badge`; `card-header` reemplaza las bandas `bg-corteza-suave`, `bg-hueso` y `bg-pino`. Props de `module-card` alineadas a inglés. — inline — [x] commits `8069fd2`, `2b57a20`
- T6 — Lote 3: módulo Maquinaria (9 pantallas: maquinarias, mantenimientos, programar-mantenimiento, completar-orden-modal, histórico de costos, tipos de maquinaria, tipos de mantenimiento, configuración de notificaciones, automatización). Elimina el doble `h1` de `programar-mantenimiento`. — inline — [x] commit `dffa32e`

- T7 — Lote 4: módulo Inventario (6 pantallas: insumos, proveedores, control de stock, movimiento-form, configuración de kits, configuración de insumos del kit). — inline — [x] commit `2a95994`

## Oleadas (a expandir como tasks cuando se aborde cada una)

1. Fundación (T1–T3). — hecho
2. Landings de módulo (T4). — hecho
3. Operaciones: `lotes`, `ficha-lote`, `lote-planificacion-tareas`, `asignaciones-lote`, `allocation-proposals`, `cargas`, `carga-form`, `ventas`, `partes-diarios`, `clientes`. — hecho
4. Inventario: `gestion-stock`, `insumos`, `proveedores`, `configuracion-kits`, `configuracion-insumos-kit`. — hecho
5. Maquinaria: `maquinarias`, `mantenimientos`, `programar-mantenimiento`, `completar-orden-modal`, `historico-costos-maquinarias`, `tipos-maquinaria`, `tipos-mantenimiento`, `configuracion-notificaciones`, `configuracion-mantenimiento`. — hecho
6. Personal: `empleados`, `choferes`, `adelantos`, `recibos`, `liquidacion-pagos`, `roles-laborales`, `historico-roles-laborales`.
7. Reportes y administración: `reportes`, `auditorias`, `usuarios`, `roles-permisos`, `estado-procesos`, `configuracion-*`, catálogos (`lista-precios`, `categorias-madera`, `unidades-medida`).
8. Limpieza de layouts muertos (S7) + barrido final de invariantes (S5, S6).

## Log

- **L1 (verbatim):** "necesito realizar un rediseno del sistema. no solo cambio de texto, hay decisiones que tome en su momento que quedaron obsolotas y necesito que se remplazen por la realidad de la industria de hoy en dia. en la ultima sesion actualice algunas vistas como la de ventas y partes diarios. hay poca claridad en la jerarquia de los textos son todos iguales, creo que quedaron cosas pendientes en memoria anotados y me interesaria que el sistema tenga un aspecto uniforme entre todas las pantallas cosas que no pasan porque es como que algunas tienen un estilo y otras otro"
- **L2 (verbatim):** "es muy importante que no toques codigo y cuides de no buguear nada que recien vengo de limpiar todo el sistema y es un dolor de bolas"
- **L3 (verbatim):** "me refiero solo al front end, la capa de negocio no, eso yo ya lo limpie en la sesion anterior porfavor no toques eso porque vas a buguear"
- **L4 (verbatim):** "si toca codigo sino como vas a poder redisenar algo, perdon fue un error mio al expresarme"
- **L5 — Diagnóstico con evidencia:** 11 variantes de `h1`; `h2` a `text-sm` (12) vs `h3` a `text-base` (30); `main-content` con `padding: 1rem` más ~30 pantallas sumando `px-4 py-6`; 3 layouts coexistiendo (1 real, 2 muertos); 4 archivos con colores legacy; 28 cards con la misma banda `bg-corteza-suave` y `h5` en dos tamaños distintos (18px y 14px). Memoria #159 dejó anotado: "Aplicar el mismo sistema de diseño a otros módulos restantes del ERP".
- **L6 — Verificación de la fundación:** `php artisan view:cache` OK (compilan las 159 vistas), `npm run build` OK (7 clases `type-*`/`page-*` presentes en el CSS compilado), `php artisan test` → **852 passed, 9 skipped**. `git diff --name-only` de los dos commits: solo `.css`, `.blade.php` y el `.md` del task (S1 respetada). Sin cambios en `app/`, `database/`, `routes/`, `config/` ni `tests/`.
- **L7 — Lote 1 verificado:** las 5 landings tenían el mismo patrón copiado en 3 variantes (icono 12 + centrado, icono 12 + botón con `inline-flex` redundante, e icono en pill + título a la izquierda). `x-ui.module-card` las unifica: pill `bg-pino-suave` 40px, título `type-section-title`, descripción opcional `type-support`, botón full-width con `mt-auto`. Guardianes por archivo preservados exactos: operaciones 5, inventario 6, maquinaria 6, personal 8, administración 10 (mismo número de `@can`/`@endcan`/`route()` antes y después). `dashboard` pasó a `page-header` + `type-caption` en etiquetas + `type-metric` en valores (7+7 reemplazos, `h1` sueltos = 0). Verificación: `view:cache` OK, `npm run build` OK, `php artisan test` → **852 passed, 9 skipped**.
- **L8 — Lote 2 verificado:** se encontraron **4 variantes** de banda de card en el módulo: `bg-corteza-suave` (lotes, cargas, asignaciones ×2, propuestas ×2, partes), `bg-hueso` (ficha-lote ×2, planificación, clientes) y `bg-pino` (carga-form). Las cuatro pasaron a `x-ui.card-header`, usando `tone="primary"` para la `bg-pino`. Títulos de pantalla que estaban en `h4` (asignaciones, propuestas) o directamente ausentes (propuestas cuando no hay lote) ahora son `page-header`. `ficha-lote` y planificación tienen `page-header` con `:description` compuesto en `@php` y slot `badge` para el estado del lote. `carga-form` valida el `tone="primary"`. Los `h6` de ficha-lote que ya usaban `text-xs font-semibold uppercase tracking-wide text-tinta-suave` pasaron a `type-caption` (2). Se dejaron intactos los `h2 text-lg` de los slide-over de ventas: son el nivel superior de su propia superficie, no violan la monotonía de la página. `view:cache` OK, build OK (CSS sin cambios, el lote fue solo Blade), `php artisan test` → **852 passed, 9 skipped** (una corrida intermedia marcó 1 fallo en `LiquidacionProduccionTest`; pasa aislado y las dos corridas siguientes dieron 852/0 con `exit=0`, era ordenamiento).
- **L9 — Lote 3 verificado:** `programar-mantenimiento` tenía **dos `h1`** en la misma vista (uno por rama de `@if ($notificacionId)`) sobre el mismo padding duplicado. Se colapsaron en un `page-header` con título, descripción e icono condicionales armados en `@php`; es la violación de jerarquía más grave encontrada hasta ahora. Los 5 listados (`maquinarias`, `mantenimientos`, `tipos-maquinaria`, `tipo-mantenimiento`, `historico-costos-maquinarias`) compartían literalmente el mismo bloque de encabezado y el mismo `w-full px-4 py-6 sm:px-6 lg:px-8` que duplicaba el padding de `.main-content`; los 5 quedaron en `page-shell` + `page-header`. Las 6 bandas de formulario/listado pasaron a `card-header`. Se normalizó la tipografía de los dos modales que tienen chrome propio: el de aprobar orden (`hueso`, `h2` → `type-section-title`) y `completar-orden-modal` (CSS `.lw-modal-*` propio, `h5`/`h6` → `type-card-title`, con `text-white` porque el header es `bg-pino`). **Deuda anotada, no tocada:** el módulo tiene dos implementaciones de modal distintas (`.lw-modal-*` con CSS embebido vs `fixed inset-0 bg-black/50` inline); unificarlas es cambio de comportamiento, no de presentación, y queda fuera del alcance de S1. También se corrigieron tildes faltantes: "Notificacion" → "Notificación", "automaticamente" → "automáticamente", "Historico" → "Histórico", y el voseo en "Confirme"/"Programe" → "Confirmá"/"Programá". `view:cache` OK, build OK (solo Blade), `php artisan test` → **852 passed, 9 skipped, `exit=0`**.
- **L10 — Lote 4 verificado:** `insumos` y `proveedores` eran las dos únicas pantallas del sistema que se titulaban con un `h1` **sin ícono** (solo `<h1 class="text-2xl font-bold text-tinta">Nombre</h1>`), y encima con `py-6 px-4` invertido respecto de las demás. `gestion-stock` tenía el encabezado con acciones duplicando la estructura de `page-header`. `configuracion-insumos-kit` titulaba con **`h4 text-xl`** y metía el contexto (tipo de maquinaria) en un `x-ui.badge` dentro de un párrafo. Las cuatro pasaron a `page-header`; el tipo de maquinaria pasó a `:description`. Las 4 métricas de `gestion-stock` usaban el mismo string que produce `type-caption` para las etiquetas y `text-2xl font-bold` para los valores: 4 etiquetas → `type-caption`, 4 valores → `type-metric` conservando los overrides de color (`text-pino`, `text-tierra`/`text-arena-oscura`), que ganan por capa de utilidades. Bandas `bg-hueso` y `bg-pino` → `card-header` (con `tone="primary"` en `movimiento-form` y en "Añadir Insumo al Kit"). Se dejaron intactos los dos footers de modal `bg-hueso px-5 py-3` de `gestion-stock`: son chrome de modal, igual que en Maquinaria. `view:cache` OK, build OK (solo Blade), `php artisan test` → **852 passed, 9 skipped, `exit=0`**.
