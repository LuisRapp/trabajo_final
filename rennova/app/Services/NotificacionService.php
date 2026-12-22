<?php

namespace App\Services;

use App\Models\Empleado;
use App\Models\Lote;
use App\Models\Maquinaria;
use App\Models\NotificacionSistema;
use Illuminate\Support\Facades\DB;

class NotificacionService
{
    /**
     * Marca una notificación como leída.
     *
     * Establece leida=true y registra la marca de hora. No opera si ya estaba leída.
     *
     * @param  \App\Models\NotificacionSistema  $notificacion  Notificación a marcar como leída
     */
    public static function marcarComoLeida(NotificacionSistema $notificacion): void
    {
        if (! $notificacion->leida) {
            $notificacion->update([
                'leida' => true,
                'leida_at' => now(),
            ]);
        }
    }

    /**
     * Marca una notificación como accionada (resuelta).
     *
     * Establece accionada=true y registra la marca de hora. También la marca como leída si no lo estaba.
     * No opera si ya estaba accionada.
     *
     * @param  \App\Models\NotificacionSistema  $notificacion  Notificación a marcar como accionada
     */
    public static function marcarComoAccionada(NotificacionSistema $notificacion): void
    {
        if (! $notificacion->accionada) {
            $notificacion->update([
                'accionada' => true,
                'accionada_at' => now(),
                'leida' => true,
                'leida_at' => $notificacion->leida_at ?? now(),
            ]);
        }
    }

    /**
     * Carga la configuración de notificaciones de mantenimiento.
     *
     * Lee la tabla configuracion_notificaciones_mantenimiento y devuelve
     * los identificadores de usuario agrupados por tipo de notificación.
     *
     * @return array{umbral: array<int>, recordatorio: array<int>, stock: array<int>}
     */
    public function cargarConfiguracionMantenimiento(): array
    {
        $config = DB::table('configuracion_notificaciones_mantenimiento')->get();

        return [
            'umbral' => $config->where('tipo_notificacion', 'umbral')->pluck('user_id')->toArray(),
            'recordatorio' => $config->where('tipo_notificacion', 'recordatorio')->pluck('user_id')->toArray(),
            'stock' => $config->where('tipo_notificacion', 'stock')->pluck('user_id')->toArray(),
        ];
    }

    /**
     * Resuelve los destinatarios de un aviso de mantenimiento para una maquina.
     *
     * Cadena de destinatarios:
     *  1. maquina -> su lote -> encargado -> usuario del encargado (vía usuarios.id_empleado)
     *  2. si no hay encargado: empleados administrativos activos con usuario vinculado
     *  3. si nada: usuarios configurados en configuracion_notificaciones_mantenimiento
     *
     * El fallback final (configurados) conserva el comportamiento actual.
     *
     * @param  \App\Models\Maquinaria  $maquinaria  Maquinaria a la cual pertenece el aviso
     * @return array{usuarios: array<int>, origen: string}
     */
    public function destinatariosMantenimiento(Maquinaria $maquinaria): array
    {
        // 1. maquina -> su lote -> encargado -> usuario del encargado
        $lote = Lote::query()
            ->whereIn('estado', ['activo', 'en_proceso'])
            ->whereHas('maquinarias', function ($q) use ($maquinaria) {
                $q->where('maquinarias.id_maquinaria', $maquinaria->id_maquinaria);
            })
            ->first();

        if ($lote) {
            $encargado = $lote->empleados()
                ->wherePivot('es_encargado', true)
                ->with('usuario')
                ->first();

            if ($encargado?->usuario) {
                return [
                    'usuarios' => [(int) $encargado->usuario->id],
                    'origen' => 'encargado',
                ];
            }
        }

        // 2. empleados administrativos activos con usuario vinculado
        $administrativos = Empleado::query()
            ->where(function ($q) {
                $q->whereNull('fecha_fin_actividades')
                    ->orWhereDate('fecha_fin_actividades', '>', now()->toDateString());
            })
            ->whereHas('rolLaboral', function ($q) {
                $q->whereLike('nombre', '%administrativo%');
            })
            ->whereHas('usuario')
            ->get();

        if ($administrativos->isNotEmpty()) {
            return [
                'usuarios' => $administrativos->pluck('usuario.id')->toArray(),
                'origen' => 'administrativo',
            ];
        }

        // 3. usuarios configurados (fallback: comportamiento actual)
        $config = $this->cargarConfiguracionMantenimiento();
        $idsUsuarios = array_unique(array_merge(
            $config['umbral'],
            $config['recordatorio'],
            $config['stock']
        ));

        return [
            'usuarios' => array_values($idsUsuarios),
            'origen' => 'configurados',
        ];
    }

    /**
     * Guarda la configuración de notificaciones de mantenimiento.
     *
     * Reemplaza toda la tabla configuracion_notificaciones_mantenimiento
     * con los usuarios provistos por tipo de notificación, dentro de una transacción.
     *
     * @param  array<int>  $usuariosUmbral  Usuarios para notificaciones de umbral
     * @param  array<int>  $usuariosRecordatorio  Usuarios para notificaciones de recordatorio
     * @param  array<int>  $usuariosStock  Usuarios para notificaciones de stock
     */
    public function guardarConfiguracionMantenimiento(array $usuariosUmbral, array $usuariosRecordatorio, array $usuariosStock): void
    {
        DB::transaction(function () use ($usuariosUmbral, $usuariosRecordatorio, $usuariosStock) {
            DB::table('configuracion_notificaciones_mantenimiento')->delete();

            $this->insertarConfiguracion($usuariosUmbral, 'umbral');
            $this->insertarConfiguracion($usuariosRecordatorio, 'recordatorio');
            $this->insertarConfiguracion($usuariosStock, 'stock');
        });
    }

    /**
     * Inserta las filas de configuración para un tipo de notificación.
     *
     * @param  array<int>  $userIds
     */
    private function insertarConfiguracion(array $userIds, string $tipoNotificacion): void
    {
        foreach ($userIds as $userId) {
            DB::table('configuracion_notificaciones_mantenimiento')->insert([
                'user_id' => $userId,
                'tipo_notificacion' => $tipoNotificacion,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
