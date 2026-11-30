
# Reglas de Negocio Estrictas de Rennova

> Documento único de reglas de negocio (F7). Lo que el sistema ya aplica y lo
> implementado en F7 está acá; lo que sigue sin definirse se marca como deuda.

## Ciclo de vida de lotes

- Estados: `activo`, `en_proceso`, `inactivo`, `cerrado`, `baja`.
- **`activo` → `en_proceso`**: un lote pasa a `en_proceso` cuando se le asignan
  recursos (empleados o maquinarias), por asignación manual o por confirmación
  de una propuesta. `en_proceso` significa "hay recursos asignados, operando".
- **`en_proceso` → `cerrado`**: pasa por `finalizar` (liberar), que desvincula
  recursos y cierra las propuestas del lote.
- **Cerrar o dar de baja** (por `finalizar` o por el formulario de edición)
  desvincula los recursos y cierra las propuestas del lote: un lote cerrado no
  puede quedar con recursos colgados.
- Un recurso (empleado o maquinaria) no puede estar asignado a dos lotes
  activos/en_proceso a la vez.

## Propuestas de asignación (RF-19 / PA-03)

- Se generan al guardar la planificación de tareas del lote. Es el único
  disparador automático; el botón de la pantalla es una acción manual.
- El parte diario consume el personal y la maquinaria **asignados**: la
  propuesta es el paso previo obligatorio, no un extra.
- La propuesta nunca asigna sola: queda en borrador y la confirma una persona.
- Una propuesta aplicada es terminal: no se cierra ni se reemplaza por otra.
- Una propuesta es una **foto** del momento. Se regenera **todas las noches**
  para los lotes activos con tareas planificadas (`propuestas:regenerar`); la
  hora se configura en `configurar-propuestas` (por defecto 02:00). También a
  mano desde el detalle ("Volver a generar") y al guardar la planificación.
- La propuesta arma **cuadrillas** desde la plantilla del tipo de tarea
  (editable en `configurar-propuestas`; valores de fábrica en
  `config/propuestas.php`): cada cuadrilla lleva una unidad de cada capacidad y
  su propio rendimiento (días por hectárea). Con más cuadrillas se repite la
  composición.
- La cantidad de cuadrillas sale de los **días objetivo** configurados en
  `configurar-propuestas`: las necesarias para cumplirlo, con tope en lo
  disponible. Si no alcanza, usa todo y lo informa (`meta.cuadrilla.faltantes`).
- El corte usa **corte mecánico** (procesadora + operario de corte) y cae a
  **corte manual** (motosierrista) cuando no hay procesadora disponible.
- **Superficie**: se carga al crear el lote. En la tarea es opcional; si no se
  rectifica, la tarea usa la superficie del lote y eso no es un error.
- **Destinatarios de la orden de compra**: usuarios elegidos en Parámetros de
  propuestas. Sin ninguno, cae al capataz seleccionado y después al admin del
  servidor.
- El ranking de candidatos se ordena por **toneladas por día** del histórico
  (`peso_neto`), con los días de historial como desempate.
- **Una máquina por capacidad y por cuadrilla**: la grúa carga al camión y el
  skidder saca los árboles del monte. Nunca se propone una segunda unidad de una
  capacidad mientras falte cubrir otra; con una sola máquina manda la grúa.
- **Capacidad compartida**: tipo de maquinaria y rol laboral declaran la misma
  capacidad (`extraccion`, `carga`, `corte_mecanico`, `corte_manual`,
  `transporte`, `apoyo`, `otra`). Se identifica por capacidad, nunca por nombre.
  `otra` significa "no participa de la cuadrilla"; dejar la capacidad vacía
  significa "sin definir" y el sistema infiere por el nombre.
- **Transporte y "otra" no entran en una plantilla de cuadrilla**: el camión es
  de la venta y `otra` no participa.
- **Corte mecánico no es corte manual**: la procesadora es `corte_mecanico` y la
  maneja un operario de corte; el motosierrista es `corte_manual` y no lleva
  máquina. Una máquina no puede declararse `corte_manual` ni `apoyo`.
- **Un operario por máquina**, con el rol de la misma capacidad. El parte diario
  cruza personal y maquinaria por esa correspondencia.
- Los insumos sugeridos son candidatos sin tildar: el usuario elige y solo lo
  tildado entra en la orden de compra.
- La **cantidad de insumo para la semana 1** se estima sola: mediana del consumo
  diario de esa tarea según los movimientos imputados al parte diario × 7 días.
  Sin histórico, se carga a mano desde el panel lateral "Cantidades de insumos"
  de la propuesta, que recalcula stock, a comprar y costo.
- La orden compara con el **stock**: informa cuánto hay, cuánto comprar y avisa
  cuando alcanza con retirar del depósito. El costo es solo de lo que se compra.

## Órdenes de compra

- La orden es un **documento**: número, proveedor (opcional), fecha de envío y
  fecha de cierre. Se genera al confirmar la propuesta con lo que falta comprar.
- **Estado, cantidades recibidas y totales se derivan** de los ítems y de los
  movimientos de stock imputados: no se guardan y no pueden desincronizarse.
- **Precio real = promedio ponderado** por cantidad de todas las recepciones.
  El último precio miente cuando la entrega final es un saldo chico.
- La orden lleva **solo cantidades**: el precio se conoce al recibir, no al
  pedir. No hay precio estimado ni total estimado.
- Se puede recibir en **varias entregas**; cada una crea el ingreso de stock con
  `id_orden_compra` y su precio real.
- **Cierre**: cuando llega todo lo pedido la orden se cierra **sola** (no hay
  nada que decidir). El cierre manual queda solo para las **parciales**: es la
  decisión de no esperar más mercadería. Cerrada o completa, no acepta más
  recepciones; la mercadería extra se registra sin orden.
- La recepción se carga en **Stock → Registrar movimiento**. La orden se elige
  con un **buscador** (por número o proveedor); si se elige, se precargan sus
  pendientes y el ingreso se imputa a ella.
  Los insumos se agregan con un **buscador** (no un select); cada línea pide
  cantidad y precio, sin valores precargados. Una compra puede traer varias
  líneas (un movimiento por insumo, en una transacción) o una sola. La pestaña
  Órdenes es consulta y cierre.
- El listado de órdenes se puede **filtrar por estado** (el estado es derivado,
  así que el filtro se aplica en PHP).
- El stock muestra la **orden de compra** de cada lote y se puede filtrar por
  orden, incluyendo "sin orden" para auditar compras urgentes.
- Un ingreso **sin orden** está permitido (compra urgente) y queda con
  `id_orden_compra` nulo para poder auditarlo.
- **Recibir de más se permite**: la orden queda en "Recibida" y lo recibido se
  ve en su columna. "Recibida" exige que todos los ítems tengan al menos lo
  pedido.
- **Una recepción no se edita ni se borra**: se corrige con un movimiento de
  ajuste, que queda con su propia trazabilidad. La orden conserva lo declarado
  recibido y solo deriva de entradas imputadas.
- **Se mide la aceptación**: al generar se guarda `meta.seleccion_inicial` (qué
  propuso el sistema) y al confirmar `meta.aplicacion` (qué se aplicó y si hubo
  cambios). El listado de propuestas muestra el porcentaje confirmado sin
  cambios de los últimos 90 días.

## Inventario
- Nunca stock negativo: toda salida valida disponibilidad antes de confirmar.
- Costo FIFO: `calcular_costo_fifo()` en PostgreSQL, cálculo manual en SQLite.
- Todo movimiento registra fecha/hora, origen, destino y usuario responsable.
- **Insumos críticos**: los necesarios para los kits de mantenimiento preventivo
  y todo insumo combustible (identificado hoy por nombre: `combustible`,
  `diesel`, `nafta`).

## Mantenimiento

- La maquinaria acumula toneladas; al superar `umbral_toneladas` se genera la
  orden preventiva (`mantenimiento:check-umbrales`).
- El tipo preventivo se identifica por su `comportamiento`, no por el nombre:
  renombrar la etiqueta no cambia el comportamiento ni rompe el proceso.
- **Las órdenes se programan en días de lluvia** (ventana de 72 h): el
  mantenimiento aprovecha el día no productivo. Si no hay lluvia en la ventana,
  se agenda al día siguiente.
- Estados: `programado` → `en curso` → `completado`; `vencido` si no se
  confirma a tiempo.
- Al aprobar, se verifica el stock del kit; si falta, se genera propuesta de
  compra.
- Notificaciones (umbral, recordatorio, stock): best-effort, fuera de la
  transacción; el invariante es la orden, no el aviso.

## Pagos y adelantos

- **El total de adelantos pendientes + el nuevo no puede superar el 50% del
  promedio de liquidaciones del empleado** (LCT art. 130). Sin liquidaciones, el
  tope es 0: no se puede adelantar.
- La liquidación descuenta los adelantos pendientes; el monto neto no puede
  quedar negativo.

## Ventas

- Al registrar una venta, la carga pasa a `facturada`; al darla de baja, la
  carga vuelve a `pendiente`.

## Indicadores financieros

- Costo/tn = `costo_total_dia ÷ toneladas` (una sola definición en todo el
  sistema).
- Punto de equilibrio = jornales de días caídos (costo fijo) ÷ margen de
  contribución, en tn/día.
- tn/día operativo = toneladas ÷ días con al menos una carga.
- Tendencia mes vs mes compara **solo meses cerrados**; el mes en curso se marca
  parcial.

## Permisos

- `ver-<modulo>` bloquea la página a nivel ruta (no solo oculta el link del
  sidebar).
- Las rutas de formulario legadas de Cargas y Choferes (`create`/`edit`/
  `store`/`update`/`destroy`) se gatearon con `ver-`/`crear-`/`editar-`/
  `eliminar-<modulo>`. La UI real usa los componentes Livewire, ya cubiertos por
  los `authorize()` de F3.

## Deuda explícita (pendiente de definición)

- _(ninguna al cierre de F7 — ver `odd/tasks/cierre-produccion.md` F7)_
# AGENTS.md - Estándares de Desarrollo Rennova

## Tecnologías

* PHP 8.4 (mínimo 8.2.35)
* Laravel 12
* Livewire 3
* PostgreSQL

---

## Idioma

* Utilizar nombres de clases, métodos, variables, servicios y eventos en español.
* Mantener únicamente en inglés:

  * Métodos nativos de PHP.
  * Convenciones oficiales de Laravel.
  * Convenciones oficiales de Livewire.
  * Métodos mágicos y atributos del framework.

---

## Arquitectura

### Componentes Livewire

Responsabilidades permitidas:

* Interacción con el usuario.
* Validación básica.
* Comunicación con Servicios.

Responsabilidades prohibidas:

* Reglas de negocio.
* Consultas directas a base de datos.
* Cálculos complejos.

### Servicios

Responsables de:

* Reglas de negocio.
* Procesos operativos.
* Cálculos.
* Casos de uso del sistema.

### Modelos

Responsables únicamente de:

* Relaciones.
* Casts.
* Scopes.
* Accessors y mutators simples.

No incorporar lógica de negocio compleja.

### Migraciones

* Solo definición de estructura de datos.
* No incluir lógica de negocio.

---

## Integridad de Datos

* Toda operación que afecte múltiples entidades debe ejecutarse dentro de una transacción.
* Utilizar `DB::transaction()`.
* Garantizar consistencia de datos ante excepciones.

### Borrado de Datos
* Toda tabla con información histórica o auditabilidad debe implementar SoftDeletes.
* El borrado debe ser lógico, no físico, excepto en tablas claramente transitorias.
* Al recuperar listados, considerar explícitamente si deben incluirse registros eliminados.

### Consistencia de Inventario

* Nunca generar stock negativo.
* Toda salida de stock debe validar existencia disponible antes de confirmar la operación.
* Todo movimiento de inventario debe registrar:

  * fecha y hora
  * origen
  * destino
  * usuario responsable

---

## Validaciones

* Todo dato proveniente del usuario debe validarse.
* No confiar únicamente en validaciones del frontend.
* Las reglas críticas deben validarse también en la capa de Servicios.

---

## Rendimiento

* Utilizar eager loading cuando existan relaciones.
* Evitar consultas N+1.
* No cargar colecciones completas para luego filtrarlas en memoria.
* Priorizar Eloquent y Query Builder.

---

## Prohibiciones Arquitectónicas (ERROR)

* Uso de `->delete()` sin SoftDeletes.
* Uso de `forceDelete()` sin justificación explícita.
* Uso de `DB::raw`.
* Uso de `DB::statement`.
* Uso de `DB::select` con SQL crudo.
* Uso de comandos específicos del motor de base de datos en migraciones.
* Lógica de negocio compleja dentro de modelos.
* Consultas directas a base de datos desde componentes Livewire.
* Uso de `::where()`, `::find()`, `DB::` o equivalentes dentro de componentes Livewire.
* Uso de prefijos en inglés (`get`, `set`, `find`, `save`) para métodos personalizados.
* Generación de stock negativo.
* Duplicación de reglas de negocio en múltiples capas.

---

## Excepciones Justificadas

### Uso de Funciones PostgreSQL

Se permite el uso de `DB::selectOne()` o `DB::select()` para invocar **funciones PostgreSQL existentes** cuando se cumplan TODAS estas condiciones:

1. La función PostgreSQL ya existe en la base de datos y está optimizada.
2. La lógica implementada es compleja (ej: cálculos FIFO, algoritmos de optimización).
3. Migrar a Eloquent/Query Builder resultaría en:
   - Múltiples consultas en lugar de una sola.
   - Lógica compleja en PHP que debería estar en la base de datos.
   - Degradación significativa de rendimiento.
4. La llamada se realiza desde un **Servicio**, nunca desde Livewire o Modelos.
5. La función está documentada en el código con su propósito.

**Ejemplo válido:**
```php
// InventarioService.php
$resultado = DB::selectOne('SELECT * FROM calcular_costo_fifo(?, ?)', [$idInsumo, $cantidad]);
```

**Ejemplo inválido:**
```php
// Livewire component (PROHIBIDO)
$resultado = DB::selectOne('SELECT * FROM calcular_costo_fifo(?, ?)', [$idInsumo, $cantidad]);
```

---

## Advertencias de Deuda Técnica (WARNING)

* Modelos que superen las 300 líneas.
* Métodos que superen las 80 líneas.
* Componentes Livewire que superen los 30 KB.
* Servicios con múltiples responsabilidades claramente diferenciadas.
* Componentes Livewire que acumulen lógica de negocio.

---

## Proceso Antes de Modificar Código

Antes de implementar cualquier cambio:

1. Analizar modelos relacionados.
2. Analizar servicios relacionados.
3. Analizar migraciones existentes.
4. Analizar componentes Livewire afectados.
5. Verificar impacto en inventario.
6. Mantener consistencia con la arquitectura existente.

No crear nuevas abstracciones si ya existe una solución equivalente dentro del proyecto.

---

## Criterio General

Ante cualquier duda:

1. Priorizar claridad sobre complejidad.
2. Priorizar mantenibilidad sobre optimización prematura.
3. Mantener las reglas de negocio centralizadas en Servicios.
4. Favorecer soluciones nativas de Laravel antes que implementaciones personalizadas.
5. Preservar la integridad y trazabilidad de los datos.

