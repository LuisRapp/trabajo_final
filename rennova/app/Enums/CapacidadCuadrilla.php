<?php

namespace App\Enums;

/**
 * Capacidad de un recurso dentro de una cuadrilla de trabajo.
 *
 * Es el vocabulario compartido entre tipos de maquinaria y roles laborales.
 * Se identifica por comportamiento, no por nombre: renombrar "Grúa" a
 * "Cargadora de trozas" no cambia a qué capacidad pertenece.
 *
 * El corte esta separado en dos capacidades porque no son lo mismo:
 *  - mecanico: lo hace una maquina (procesadora) con su operario de corte.
 *  - manual: lo hace una persona (motosierrista) sin maquina.
 */
enum CapacidadCuadrilla: string
{
    case EXTRACCION = 'extraccion';
    case CARGA = 'carga';
    case CORTE_MECANICO = 'corte_mecanico';
    case CORTE_MANUAL = 'corte_manual';
    case TRANSPORTE = 'transporte';
    case APOYO = 'apoyo';
    case OTRA = 'otra';

    public function label(): string
    {
        return match ($this) {
            self::EXTRACCION => 'Extracción',
            self::CARGA => 'Carga',
            self::CORTE_MECANICO => 'Corte mecánico',
            self::CORTE_MANUAL => 'Corte manual',
            self::TRANSPORTE => 'Transporte',
            self::APOYO => 'Apoyo',
            self::OTRA => 'Otra',
        };
    }

    public function descripcion(): string
    {
        return match ($this) {
            self::EXTRACCION => 'Saca los árboles del monte hacia la carga (skidder, forwarder, operario de extracción).',
            self::CARGA => 'Carga al camión (grúa, cargadora, operario de carga).',
            self::CORTE_MECANICO => 'Corta con procesadora; la maneja un operario de corte.',
            self::CORTE_MANUAL => 'Corta a motosierra; no lleva máquina, la hace el motosierrista.',
            self::TRANSPORTE => 'Traslada la madera fuera del lote (camión, chofer).',
            self::APOYO => 'Trabajo de apoyo sin máquina propia (peón general, capataz).',
            self::OTRA => 'No participa de la cuadrilla (topadora, motoniveladora, administrativo).',
        };
    }

    /**
     * Si la capacidad puede aportarse con una maquina.
     */
    public function admiteMaquina(): bool
    {
        return match ($this) {
            self::EXTRACCION, self::CARGA, self::CORTE_MECANICO, self::TRANSPORTE, self::OTRA => true,
            self::CORTE_MANUAL, self::APOYO => false,
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Capacidades que puede declarar un tipo de maquinaria.
     *
     * @return array<int, string>
     */
    public static function valuesMaquina(): array
    {
        return array_values(array_map(
            fn (self $caso) => $caso->value,
            array_filter(self::cases(), fn (self $caso) => $caso->admiteMaquina())
        ));
    }

    /**
     * Capacidades que puede pedir una línea de cuadrilla.
     *
     * Transporte queda afuera porque el camión es de la venta; "otra" porque
     * justamente no participa de la cuadrilla.
     *
     * @return array<int, string>
     */
    public static function valuesCuadrilla(): array
    {
        return array_values(array_map(
            fn (self $caso) => $caso->value,
            array_filter(self::cases(), fn (self $caso) => ! in_array($caso, [self::TRANSPORTE, self::OTRA], true))
        ));
    }

    public static function etiqueta(?string $valor): string
    {
        $capacidad = self::tryFrom((string) $valor);

        return $capacidad ? $capacidad->label() : 'Sin capacidad';
    }

    /**
     * Capacidad que aporta un tipo de maquinaria, deducida por su nombre.
     *
     * Es solo respaldo para catalogo viejo sin categorizar: la fuente de verdad
     * es `tipo_maquinarias.categoria`.
     */
    public static function inferirMaquina(?string $nombre): ?self
    {
        $nombre = mb_strtolower((string) $nombre);
        if ($nombre === '') {
            return null;
        }

        // El orden importa: gana la primera coincidencia.
        $pistas = [
            self::CARGA->value => ['grua', 'grúa', 'cargadora', 'cargador', 'pala'],
            self::CORTE_MECANICO->value => ['procesador', 'procesadora', 'harvester', 'cosechadora', 'corte'],
            self::EXTRACCION->value => ['skid', 'skk', 'arrastr', 'forwarder', 'forwad', 'tractor'],
            self::TRANSPORTE->value => ['camion', 'camión', 'transporte', 'tractora'],
        ];

        return self::deducir($nombre, $pistas);
    }

    /**
     * Capacidad que aporta un rol laboral, deducida por su nombre.
     *
     * Es solo respaldo: la fuente de verdad es `roles_laborales.comportamiento`.
     */
    public static function inferirPersona(?string $nombre): ?self
    {
        $nombre = mb_strtolower((string) $nombre);
        if ($nombre === '') {
            return null;
        }

        $pistas = [
            self::CORTE_MANUAL->value => ['motosierr', 'motosierra'],
            self::CORTE_MECANICO->value => ['operario de corte', 'procesador', 'harvester'],
            self::CARGA->value => ['operario de carga', 'gruista', 'cargador'],
            self::EXTRACCION->value => ['operario de extraccion', 'operario de extracción', 'skidder', 'arrastre', 'tractorista'],
            self::TRANSPORTE->value => ['chofer', 'transport'],
            self::APOYO->value => ['peon', 'peón', 'ayudante', 'capataz', 'supervisor'],
        ];

        return self::deducir($nombre, $pistas);
    }

    /**
     * @param  array<string, array<int, string>>  $pistas
     */
    private static function deducir(string $nombre, array $pistas): ?self
    {
        foreach ($pistas as $valor => $claves) {
            foreach ($claves as $clave) {
                if (str_contains($nombre, $clave)) {
                    return self::from($valor);
                }
            }
        }

        return null;
    }
}
