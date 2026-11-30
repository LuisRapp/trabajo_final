<?php

namespace App\Services;

/**
 * Parametros del motor de propuestas de asignacion: valores por defecto en
 * config/propuestas.php y edicion en runtime desde la pantalla de
 * configuracion (tabla configuracions).
 */
class PropuestasConfiguracionService
{
    private const PREFIJO = 'propuestas_';

    /**
     * Claves editables, en el orden de la pantalla.
     *
     * @var array<int, string>
     */
    public const VALORES = [
        'objetivo_dias',
        'hora_regeneracion',
    ];

    /**
     * @var array<string, mixed>
     */
    private static array $cache = [];

    /**
     * @var array<string, mixed>|null
     */
    private static ?array $plantillasCache = null;

    /**
     * Clave de configuracion con los usuarios que reciben la orden de compra.
     * Se guarda aparte de VALORES porque no es un numero de la pantalla.
     */
    public const CLAVE_DESTINATARIOS = 'propuestas_destinatarios_oc';

    /**
     * IDs de usuario que reciben la orden de compra de una propuesta.
     *
     * @return array<int>
     */
    public function destinatariosOrdenCompra(): array
    {
        $valor = ConfiguracionService::obtener(self::CLAVE_DESTINATARIOS);
        $ids = is_string($valor) ? json_decode($valor, true) : $valor;

        if (! is_array($ids)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    /**
     * @param  array<int|string>  $ids
     */
    public function guardarDestinatariosOrdenCompra(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        ConfiguracionService::establecer(
            self::CLAVE_DESTINATARIOS,
            json_encode($ids),
            'Propuestas de asignación: usuarios que reciben la orden de compra',
            'json'
        );
    }

    /**
     * Clave de configuracion con las plantillas de cuadrilla editadas.
     */
    public const CLAVE_PLANTILLAS = 'propuestas_plantillas';

    /**
     * Plantillas de cuadrilla por tipo de tarea.
     *
     * Si nadie las edito, devuelve las de fábrica de config/propuestas.php.
     *
     * @return array<string, array{dias_por_ha: float, lineas: array<int, array<string, mixed>>}>
     */
    public function plantillas(): array
    {
        if (self::$plantillasCache !== null) {
            return self::$plantillasCache;
        }

        $valor = ConfiguracionService::obtener(self::CLAVE_PLANTILLAS);
        $guardadas = is_string($valor) ? json_decode($valor, true) : $valor;

        if (! is_array($guardadas) || $guardadas === []) {
            return self::$plantillasCache = (array) config('propuestas.plantillas', []);
        }

        return self::$plantillasCache = $guardadas;
    }

    /**
     * @param  array<string, array<string, mixed>>  $plantillas
     */
    public function guardarPlantillas(array $plantillas): void
    {
        ConfiguracionService::establecer(
            self::CLAVE_PLANTILLAS,
            json_encode($plantillas),
            'Propuestas de asignación: plantillas de cuadrilla por tipo de tarea',
            'json'
        );

        self::limpiarCache();
    }

    public function valor(string $clave, $default = null)
    {
        if (array_key_exists($clave, self::$cache)) {
            return self::$cache[$clave];
        }

        return self::$cache[$clave] = ConfiguracionService::obtener(
            self::PREFIJO.$clave,
            $default ?? config('propuestas.'.$clave)
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function valores(): array
    {
        $valores = [];

        foreach (self::VALORES as $clave) {
            $valores[$clave] = $this->valor($clave);
        }

        return $valores;
    }

    /**
     * @param  array<string, mixed>  $valores
     */
    public function guardar(array $valores): void
    {
        foreach (self::VALORES as $clave) {
            if (! array_key_exists($clave, $valores)) {
                continue;
            }

            ConfiguracionService::establecer(
                self::PREFIJO.$clave,
                $valores[$clave],
                'Propuestas de asignación: '.$clave,
                'number'
            );
        }

        self::limpiarCache();
    }

    public function restaurar(): void
    {
        $this->guardar(config('propuestas'));
        $this->guardarPlantillas((array) config('propuestas.plantillas', []));
    }

    public static function limpiarCache(): void
    {
        self::$cache = [];
        self::$plantillasCache = null;
    }
}
