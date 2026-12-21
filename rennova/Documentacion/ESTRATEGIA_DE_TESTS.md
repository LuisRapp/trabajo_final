# Estrategia de Tests

Última medición: 14 de diciembre de 2026, sobre `rennova/`.

Este documento describe qué tests existen, cómo están escritos, qué cubren y
qué queda afuera. Los números son observados, no estimados: salen de correr la
suite completa.

---

## 1. Resumen ejecutivo

| Métrica | SQLite (default) | PostgreSQL |
|---|---:|---:|
| Framework de tests | Pest 3.8 sobre PHPUnit 11 | igual |
| Archivos de test | 114 | igual |
| Tests totales | 1013 | 1013 |
| Pasan | 1004 | **1006** |
| Salteados | 9 | **7** |
| Assertions | 2.350 | 2.353 |
| Duración | ~273 s | ~374 s |
| Cobertura de `app/` | **75,6 % statements** (8.449/11.177) | — |
| CI | GitHub Actions en `push` y `pull_request` a `develop`/`main` | igual |

La diferencia entre motores son los 2 tests de `ILIKE`, que solo corren en
PostgreSQL. La suite es la misma; cambia el motor contra el que se ejecuta.

Comando principal:

```bash
cd rennova
php artisan test
```

Contra PostgreSQL (lo que corre en CI):

```bash
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 \
DB_DATABASE=rennova_test DB_USERNAME=postgres DB_PASSWORD=postgres \
php artisan test
```

> Local: usá la contraseña de tu `.env` (no `postgres`). El valor `postgres` es
> el que define el contenedor de PostgreSQL en CI.

La suite creció con el proyecto: al cierre de F8 el mismo documento de deuda
técnica registraba **711 passed, 9 skipped**; hoy son **1004 passed**. La
diferencia son los tests agregados en las fases posteriores (compras, stock,
propuestas, reportes).

---

## 2. Stack y configuración

- **Runner**: Pest 3 (`pestphp/pest` + `pest-plugin-laravel`). Pest corre sobre
  PHPUnit, así que conviven los dos estilos de test (ver §4).
- **Entorno**: `phpunit.xml` fija un entorno aislado para toda la suite:

  | Variable | Valor | Efecto |
  |---|---|---|
  | `APP_ENV` | `testing` | Configuración de testing |
  | `DB_CONNECTION` | `sqlite` | Base liviana y descartable |
  | `DB_DATABASE` | `:memory:` | Cada proceso arranca con base vacía |
  | `CACHE_STORE` | `array` | Sin cache persistente entre tests |
  | `QUEUE_CONNECTION` | `sync` | Las colas se ejecutan en el acto |
  | `MAIL_MAILER` | `array` | Los mails no salen, se inspeccionan |
  | `SESSION_DRIVER` | `array` | Sesión en memoria |
  | `BCRYPT_ROUNDS` | `4` | Hashing rápido para tests |

- **Aislamiento**: `tests/Pest.php` aplica `RefreshDatabase` a todo
  `tests/Feature`. Cada test corre sobre una base migrada y limpia. Los tests
  de clase (PHPUnit) declaran el trait explícitamente.
- **Fixtures**: 30 factories en `database/factories`. Los tests crean datos con
  `factory()` (~900 usos) en lugar de insertar filas a mano.
- **Autenticación**: `actingAs()` (~630 usos) y `Livewire::actingAs()`.
- **Helper propio**: `usuarioConPermisos(array $permisos)` en `tests/Pest.php`
  crea un usuario y le asigna permisos Spatie, limpiando el cache de permisos
  antes de asignar. Es la base de todos los tests de autorización.

---

## 3. Cómo se corre

```bash
cd rennova

# Suite completa (recomendado: limpia config antes)
php artisan test
# o, equivalente
./vendor/bin/pest

# Un área
./vendor/bin/pest tests/Feature/Services
./vendor/bin/pest tests/Feature/Livewire

# Un archivo o un test puntual
./vendor/bin/pest tests/Feature/Services/InventarioServiceFifoTest.php
./vendor/bin/pest --filter=Inventario

# Formato de código (gate del CI)
vendor/bin/pint --test

# Capas complementarias (ver §12)
npm run test:e2e                                   # E2E de navegador (Playwright)
npm run test:load                                  # carga autenticada (ab)
bash tests/Concurrency/run.sh                      # concurrencia real (PostgreSQL + pcntl)
XDEBUG_MODE=coverage ./vendor/bin/pest --mutate --class='App\Services\InsumoService' --min=0
```

Pest trae `paratest` instalado como dependencia. El proyecto **no** lo usa: la
suite corre en un solo proceso, tanto local como en CI.

### CI (GitHub Actions)

| Workflow | Qué hace |
|---|---|
| `tests.yml` → job `ci` | PHP 8.4 + Node 22, `npm run build`, `composer install`, `pest --coverage` y sube el clover como artefacto |
| `tests.yml` → job `pgsql` | La misma suite contra PostgreSQL 15 (el motor de producción) |
| `lint.yml` | `composer audit` (advisories en el lock) y `vendor/bin/pint --test` |
| `docker.yml` | Construye la imagen de producción y valida que contenga código, vendor y assets |

Los tres corren en `push`/`pull_request` contra `develop` y `main`. Un PR no se
considera verde si la suite o Pint fallan. El job `pgsql` es el que detecta lo
que SQLite oculta (ver §10).

> Nota de entorno: el CI usa PHP 8.4; el entorno local medido corre PHP 8.2.36.
> `composer.json` acepta ambos rangos, pero conviene alinear la versión local
> con el CI para evitar diferencias difíciles de reproducir.

---

## 4. Organización de la suite

La suite está separada por **tipo de pieza**, no por módulo de negocio. Cada
archivo cubre una pieza (un servicio, un componente Livewire).

| Carpeta | Tests | Assertions | Qué cubre |
|---|---:|---:|---|
| `tests/Unit` | 12 | 35 | Lógica pura sin base de datos y mensajes de error |
| `tests/Feature/Services` | 141 | 349 | Reglas de negocio de los servicios, con base real |
| `tests/Feature/Livewire` | 599 | 1.446 | Componentes Livewire: render, acciones, validación, permisos |
| `tests/Feature/Ui` | 30 | 148 | Componentes de UI reutilizables (combobox, diálogos, pestañas) |
| `tests/Feature/Auth` | 18 | 36 | Login, registro, verificación, reset, 2FA |
| `tests/Feature/Settings` | 11 | 21 | Perfil, password y 2FA |
| `tests/Feature/Seeders` | 8 | 18 | Roles/permisos y catálogo de cuadrillas |
| `tests/Feature/Commands` | 4 | 8 | Comando Artisan (análisis de riesgo climático) |
| `tests/Feature/Notifications` | 3 | 6 | Notificación por mail (mantenimiento creado) |
| `tests/Feature` (raíz) | 187 | 283 | Comandos, controladores, smoke de pantallas, esquema, PDFs, reportes |
| **Total** | **1013** | **2.350** | |

Los tests de `Feature` (raíz) incluyen piezas transversales:

- `PantallasSmokeTest`: cada ruta principal responde 200 con un admin.
- `VerPermisoRutasTest`: matriz de 26 rutas × permiso `ver-*`; bloquea sin
  permiso y permite con permiso (dataset).
- `CheckMantenimientoUmbralesTest` / `CheckMantenimientosProgramadosTest`:
  comandos Artisan del scheduler.
- `CargasSchemaMigrationTest`: invariantes del esquema y la migración.
- `ReciboPdfTest` / `VentaComprobanteTest`: generación de comprobantes.
- `SystemWhiteBoxTest`: reglas de negocio de punta a punta a nivel servicio
  (lote, mantenimiento, pagos, clima, estadísticas).
- `AuditoriasTest`, `EstadoProcesosTest`, `CarbonLocaleTest`: trazabilidad,
  estado de procesos y locale.

---

## 5. Metodología

No hay una práctica TDD estricta registrada en el repositorio. Lo que sí es
observable y consistente es un enfoque de **red de seguridad por feature**: a
medida que se implementa cada módulo, se agrega el test que fija su
comportamiento. Los patrones concretos:

### 5.1 Dos estilos conviviendo

- **Pest funcional** (87 archivos): `it('...', function () { ... })` o
  `test('...', function () { ... })`. Es el estilo de servicios, comandos y
  tests transversales. Usa `expect()` y `assertDatabaseHas()`.
- **PHPUnit clásico** (16 archivos): `class XTest extends TestCase` con
  `public function test_...`. Es el estilo heredado del starter kit y se
  mantiene en Livewire, Auth y Settings. Usa `$this->assert...`.

La convivencia es intencional: no se reescribieron los tests heredados.

### 5.2 Servicios

Se llama al servicio directamente y se verifican **tres cosas**:

1. El valor de retorno (`expect($resultado['lote'])->toBeInstanceOf(...)`).
2. El efecto en base de datos (`$this->assertDatabaseHas('lotes_inventario', ...)`).
3. Los casos borde (sin stock, recurso ya asignado, tope de adelantos, etc.).

Ejemplo: `InventarioServiceFifoTest` prueba entrada de stock, cálculo de
disponible y consumo FIFO. En SQLite usa el fallback manual de costo FIFO; la
función PostgreSQL se usa en producción.

### 5.3 Componentes Livewire

Se usa `Livewire::test(Componente::class)` con `Livewire::actingAs($usuario)`
y se ejercita el componente como lo haría el usuario:

- `->assertStatus(200)` y `->assertSee(...)` para render.
- `->set('campo', ...)` + `->call('accion')` para interacción.
- `->assertHasErrors(...)` para validación.
- `Queue::fake()` / `Mail::fake()` / `Notification::fake()` para aislar efectos
  externos.

Los tests de Livewire son la mayor parte de la suite porque los componentes son
la superficie real de la aplicación: cada pantalla y cada modal tiene su archivo.

### 5.4 Autorización

Patrón repetido en todos los módulos:

```php
$usuario = usuarioConPermisos(['crear-lotes', 'editar-lotes']);
Livewire::actingAs($usuario)->test(Lotes::class)->call('guardar');
```

Se prueba el usuario sin permiso (403 / acción bloqueada) y con permiso (flujo
completo). A nivel ruta, `VerPermisoRutasTest` centraliza la matriz.

### 5.5 Datasets

Pest permite parametrizar un test con una tabla de casos. Se usa para matrices
que crecerían en copia-pega:

- Rutas × permiso (`VerPermisoRutasTest`).
- Estados de lote (`AsignacionLoteServiceTest`).
- Pantallas con panel/wizard (`Ui/PestanasTest`).

### 5.6 Comandos y scheduler

Los comandos se invocan con `$this->artisan('mantenimiento:check-umbrales')` y
se verifica la orden generada, el stock descontado y la notificación. Esto cubre
los tres procesos automatizados del sistema (mantenimiento por umbral, clima y
propuestas).

### 5.7 Smoke tests

`PantallasSmokeTest` recorre las rutas principales y exige un 200. No valida
reglas, pero detecta rápido un error de arranque (vista rota, ruta mal
registrada, seeder faltante) en cada PR.

---

## 6. Tests salteados (9 en SQLite, 7 en PostgreSQL)

Todos tienen motivo explícito y no son fallas:

| Motivo | Cantidad | Detalle |
|---|---:|---|
| 2FA no habilitado | 7 | `Features::canManageTwoFactorAuthentication()` es `false` en el starter kit; los tests de desafío/gestión 2FA se saltean solos |
| `ILIKE` no soportado en SQLite | 2 | `MantenimientosTest` busca por texto con `ILIKE` (PostgreSQL). En SQLite se saltea; en PostgreSQL corre y pasa |

Si se habilitara 2FA, esos tests pasarían a ejecutarse sin cambios. Los 2 de
`ILIKE` ya se ejecutan en el job `pgsql`.

---

## 7. Cobertura y límites

### Lo que la suite cubre bien

- Reglas de negocio de los servicios con test dedicado (inventario/FIFO,
  mantenimiento, propuestas, órdenes de compra, estadísticas, pagos).
- Integridad de la venta (pivot `venta_cargas` y paso de la carga a
  `facturada`), liberación de cargas/jornales al dar de baja un recibo y
  validación de proveedor en insumos.
- Todos los componentes Livewire con pantalla propia (46 de 50 archivos bajo el
  namespace `Livewire`; los otros 4 son 3 traits y `Logout`, sin test directo).
- Autorización por componente y por ruta.
- Los tres procesos automatizados y sus comandos.
- Smoke de todas las pantallas principales.

### Lo que no está cubierto

- **Cobertura medida, sin umbral.** El job `ci` corre con `--coverage` y sube el
  clover: hoy **73,6 % de statements** (8.228/11.177) y 71,8 % de elements. No
  hay `--min` ni gate: el número informa, no bloquea el build.
- **No hay tests E2E de navegador** (Dusk, Playwright). La interacción se prueba
  a nivel Livewire, no en un navegador real.
- **No hay análisis estático** (PHPStan/Larastan) en CI. El gate de calidad es
  Pint (formato) + `composer audit` (dependencias).
- **21 de 53 servicios no tienen referencia directa en tests.** Muchos quedan
  cubiertos de forma indirecta a través de los tests de Livewire, pero sin un
  test propio de sus casos borde. Los principales:
  `ClienteService`, `ProveedorService`, `MaquinariaService`,
  `EmpleadoService`, `ListaPrecioService`,
  `NotificacionService`, `MailMantenimientoService`,
  `KitMantenimientoPreventivoService`, `TipoMantenimientoService`,
  `HistoricoCostosMaquinariaService`, `HistoricoRolLaboralService`.
- **SQLite ≠ PostgreSQL (cubierto en CI).** El job `pgsql` corre la misma suite
  contra PostgreSQL 15, el motor de producción. Ahí sí se ejercitan
  `calcular_costo_fifo`, `obtener_precio_promedio` e `ILIKE`. Localmente, correr
  con las variables `DB_*` de §1 reproduce ese entorno.
- **Sin pruebas de concurrencia real.** `lockForUpdate` y las carreras entre
  asignaciones no se ejercitan con transacciones concurrentes.

---

## 8. Convenciones para agregar tests

1. **Ubicación**: el test va junto al tipo de pieza.
   - Servicio → `tests/Feature/Services/<Servicio>Test.php`.
   - Componente Livewire → `tests/Feature/Livewire/<Componente>Test.php`.
   - Lógica sin base de datos → `tests/Unit/`.
   - Comando → `tests/Feature/<Comando>Test.php`.
2. **Nombre**: en español, describiendo la regla, no el método.
   `it('no permite adelantar más del 50% del promedio de liquidaciones')`.
3. **Datos**: siempre con factories. No insertar filas a mano salvo que se esté
   probando el esquema.
4. **Permisos**: crear el usuario con `usuarioConPermisos([...])`; probar el
   caso sin permiso además del caso con permiso.
5. **Efectos externos**: `Queue::fake()`, `Mail::fake()`,
   `Notification::fake()`, `Http::fake()`.
6. **Matrices**: si el mismo test se repite por valores, usar `->with([...])`.
7. **Cada test nuevo debe poder correr solo**: no depende del orden ni de datos
   que dejó otro test.

---

## 9. Comandos de referencia

```bash
cd rennova

php artisan test                                   # suite completa
php artisan test --filter=Propuesta                # por nombre
./vendor/bin/pest tests/Feature/Services            # por carpeta
./vendor/bin/pest --display-skipped                 # ver los salteados y su motivo
vendor/bin/pint --test                             # formato (gate de CI)
composer audit                                     # advisories de dependencias
```

---

## 10. Anexo: hallazgos al correr contra PostgreSQL

La primera corrida contra PostgreSQL (15.20) dio **14 tests en rojo** que en
SQLite pasaban. No eran 14 bugs de producción: eran 2 bugs reales y 12 tests no
portables. Se corrigieron todos.

### Bugs reales de producción

| Hallazgo | Por qué | Corrección |
|---|---|---|
| `TipoMantenimientoService` no validaba `max` | La columna es `varchar(20)`; sin `max`, un nombre de 21+ caracteres en PostgreSQL lanzaba un 500 en vez de un error de validación. SQLite no impone el largo y lo ocultaba. | `max:20` en las reglas + mensaje en el componente |
| `RolLaboralService` no validaba `max` | Igual que el anterior, con `varchar(50)`. | `max:50` en las reglas + mensaje |
| `InventarioService::precioPromedio()` | La función PostgreSQL devuelve `numeric`, que llega como string; el fallback de SQLite devuelve float. El tipo de retorno cambiaba según el motor. | Cast explícito a `float` |

### Tests no portables

| Test | Causa | Corrección |
|---|---|---|
| `CargasSchemaMigrationTest` (3) | Usaba `PRAGMA table_info` (solo SQLite) | `Schema::getColumnListing` / `Schema::getColumns` (portable) |
| `TipoMantenimientoFactory::correctivo()` | Generaba "Correctivo Hidraulico" (21) y la columna es `varchar(20)` | Nombre de 19 caracteres |
| `RolLaboralFactory` | `faker->jobTitle()` supera los 50 caracteres | Lista corta de roles reales |
| `MovimientoStockFactory` | Dejaba `costo_total_movimiento` en `null`; PostgreSQL tiene `NOT NULL` y `CHECK` | Se calcula en `definition()` como `cantidad × precio` |
| `SystemWhiteBoxTest` (2) | Creaba `MovimientoStock` directo sin precio ni costo | Se agregaron los campos |
| `SugerenciaInsumosTest` (2) | Sobrescribía `cantidad` después del factory y el costo quedaba desfasado (viola `chk_costo_calculado`) | El helper recalcula el costo |
| `PartesDiariosTest` | `DB::table('cargas')->insertGetId([...])` sin nombre de PK; PostgreSQL hace `returning "id"` | Se pasa `'id_carga'` como segundo argumento |

### Lección

SQLite en memoria es rápido y aísla bien, pero **no impone `NOT NULL` con
largo, `CHECK`, `varchar(n)` ni funciones del motor**. Por eso el job `pgsql`
existe: un verde solo en SQLite no prueba que la app funcione en producción.

---

## 11. Alcance: hasta dónde tienen que ir los tests

El objetivo no es 100 %. Es cubrir **cada regla observable** y cada borde que el
negocio nombra. Ese es el límite.

### Entra (obligatorio)

- Cada **servicio con regla de negocio**: camino feliz + los bordes que la regla
  nombra (topes, estados, validaciones).
- Cada **componente Livewire con acciones**: render, acción principal,
  validación y permiso.
- Cada **comando del scheduler**: el efecto en los datos.
- Cada **ruta con `ver-*`**: la matriz sin permiso y con permiso.
- Cada **bug corregido**: su test de regresión.
- La suite verde en **SQLite y PostgreSQL**, y Pint sin cambios.
- **E2E**: los flujos críticos (login, panel, navegación) en un navegador real.
- **Carga**: una corrida autenticada sobre `/dashboard` con métricas de latencia.
- **Concurrencia**: los invariantes de stock bajo procesos paralelos.
- **Mutación**: acotada a los servicios con plata o estado, para medir si los
  tests detectan cambios.

### No entra (fuera de alcance)

- **100 % de cobertura.** Se apunta a ~76 % de statements; perseguir el resto
  llena la suite de tests de getters y CRUD sin regla.
- **Mutación de todo el código.** Es lenta; se corre acotada por clase.
- **Análisis estático** (Larastan). Es otra herramienta, no tests.

### Criterio de "terminado" por feature

Una feature está terminada cuando:

1. el camino feliz está cubierto,
2. los bordes que su regla nombra están cubiertos,
3. el permiso y la validación están cubiertos,
4. la suite pasa en ambos motores y Pint no cambia nada.

Si falta un borde que la regla nombra, la feature **no** está terminada aunque
el resto esté verde.

### Estado actual frente a ese alcance

- 1013 tests, verdes en ambos motores.
- 75,6 % de statements.
- 3 flujos E2E, prueba de carga, prueba de concurrencia (5 corridas) y mutación
  acotada (ver §12).
- 21 de 53 servicios sin test directo: casi todos CRUD finos cubiertos vía
  Livewire. El hueco real de regla es
  `MaquinariaService::recalcularPartesDeMaquina`.

---

## 12. Capas complementarias

Estas capas no suben la cobertura PHP: cubren riesgos que un test unitario no
ve.

### 12.1 E2E de navegador (Playwright)

`playwright.config.js` + `e2e/smoke.spec.js`. Levanta el servidor con
`e2e/serve.sh` (SQLite descartable, migrada y con admin), abre Chromium y
recorre:

1. login y panel de control,
2. navegación a `/lotes` con la sesión iniciada,
3. credenciales inválidas: no deja entrar y muestra el error.

```bash
npm run test:e2e
```

Se eligió Playwright (y no Dusk) porque descarga su propio Chromium y no
requiere Chrome ni sudo en la máquina. En CI el job `e2e` corre lo mismo.

### 12.2 Carga (ApacheBench)

`load/run.sh` arranca el servidor, inicia sesión por HTTP (Fortify POST `/login`
con CSRF) y mide `/dashboard` autenticado con `ab`:

```bash
LOAD_REQUESTS=200 LOAD_CONCURRENCY=10 npm run test:load
```

Salida: requests por segundo, latencia media/p99, non-2xx y errores. La corrida
local con 60 requests y 5 concurrentes dio 0 fallos y ~4 req/s; ese número es
del servidor de desarrollo (`php artisan serve`, un solo proceso), no del
despliegue con php-fpm. Sirve como línea base y para detectar regresiones
groseras.

### 12.3 Concurrencia real (PostgreSQL + pcntl)

`tests/Concurrency/stock_concurrente.php` crea una base PostgreSQL descartable,
carga un insumo con stock 10 y lanza 5 procesos (`pcntl_fork`) que intentan
consumir 3 unidades cada uno. Al terminar verifica:

- que solo 3 salidas hayan tenido éxito,
- que el stock final nunca sea negativo.

```bash
bash tests/Concurrency/run.sh
```

Corrido 5 veces seguidas: 3 salidas exitosas y stock final 1 en todas. El job
`concurrency` de CI lo repite contra PostgreSQL 15.

### 12.4 Mutación (Pest `--mutate`)

Pest incluye el plugin `pest-plugin-mutate`. Se corre acotado a una clase para
que sea viable:

```bash
XDEBUG_MODE=coverage ./vendor/bin/pest --mutate \
  --class='App\Services\InsumoService' --min=0
```

Genera mutantes del código (operadores, condiciones, retornos) y cuenta cuántos
detectan los tests (MSI). Es lento: al correr sobre una clase ejecuta la suite
con cobertura; por eso queda como job manual (`workflow_dispatch`) y no en cada
PR. El comando con `--min` permite fijar un piso si se quiere gate.

Primera corrida (`InsumoService`): 54 mutantes, 10 muertos, 10 supervivientes
en código cubierto y 34 en líneas sin cubrir (sobre todo `listar` con `ILIKE`,
que no se ejercita en SQLite). MSI total **18,5 %**; sobre código cubierto
**50 %**.

Segunda corrida (`VentaService`): 104 mutantes, 39 muertos, 62 supervivientes
en código cubierto y 3 sin cubrir. MSI total **37,5 %**.

Lectura: la cobertura de 75,6 % dice que los tests **ejecutan** el código; el
MSI dice cuántos cambios detectan. Un 37,5 % en un servicio cubierto al 90,5 %
muestra que las aserciones todavía pueden endurecerse (valores exactos, bordes,
estados). Por eso la mutación queda como diagnóstico y no como gate del
proyecto.

La corrida también destapó una dependencia de orden en la suite:
`tests/Unit/MensajesErrorUsuarioTest.php` mockeaba la facade `Log` sin declarar
el `TestCase` de Laravel. En serie pasaba por el `app` residual de otros tests;
en paralelo fallaba. Ahora declara `uses(Tests\TestCase::class)`.

La corrida local sobre una clase tarda ~3 minutos porque primero ejecuta la
suite con cobertura; el job manual de CI (`mutation`) publica el score en su
log.

---

_Medición final: SQLite 1004 passed / 9 skipped / 2.350 assertions / ~273 s;
PostgreSQL 1006 passed / 7 skipped / 2.353 assertions / ~374 s; cobertura
75,59 % de statements._
