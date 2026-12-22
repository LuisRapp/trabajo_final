<?php

use App\Models\Empleado;
use App\Models\Lote;
use App\Models\Maquinaria;
use App\Models\RolLaboral;
use App\Models\TipoMaquinaria;
use App\Models\Usuario;
use App\Services\NotificacionService;
use Illuminate\Support\Facades\DB;

test('resuelve primero al usuario del encargado del lote', function () {
    $tipoMaquinaria = TipoMaquinaria::factory()->create([
        'nombre' => 'Skidder forestal',
        'categoria' => 'extraccion',
    ]);

    $maquinaria = Maquinaria::factory()->create([
        'id_tipo_maquinaria' => $tipoMaquinaria->id_tipo_maquinaria,
    ]);

    $lote = Lote::factory()->activo()->create();
    $lote->maquinarias()->attach($maquinaria->id_maquinaria);

    $rol = RolLaboral::factory()->create([
        'nombre' => 'Operario de extracción',
        'comportamiento' => 'extraccion',
    ]);

    $encargado = Empleado::factory()->create([
        'id_rol_laboral' => $rol->id_rol_laboral,
    ]);

    $usuarioEncargado = Usuario::factory()->create([
        'id_empleado' => $encargado->id_empleado,
    ]);

    $lote->empleados()->attach($encargado->id_empleado, ['es_encargado' => true]);

    $resultado = app(NotificacionService::class)->destinatariosMantenimiento($maquinaria);

    expect($resultado['origen'])->toBe('encargado');
    expect($resultado['usuarios'])->toBe([$usuarioEncargado->id]);
});

test('sin encargado devuelve empleados administrativos con usuario vinculado', function () {
    $tipoMaquinaria = TipoMaquinaria::factory()->create([
        'nombre' => 'Skidder forestal',
        'categoria' => 'extraccion',
    ]);

    $maquinaria = Maquinaria::factory()->create([
        'id_tipo_maquinaria' => $tipoMaquinaria->id_tipo_maquinaria,
    ]);

    $lote = Lote::factory()->activo()->create();
    $lote->maquinarias()->attach($maquinaria->id_maquinaria);
    // Sin encargado designado.

    $rolAdmin = RolLaboral::factory()->create([
        'nombre' => 'Administrativo',
        'comportamiento' => 'apoyo',
    ]);

    $empleadoAdmin = Empleado::factory()->create([
        'id_rol_laboral' => $rolAdmin->id_rol_laboral,
    ]);

    $usuarioAdmin = Usuario::factory()->create([
        'id_empleado' => $empleadoAdmin->id_empleado,
    ]);

    $resultado = app(NotificacionService::class)->destinatariosMantenimiento($maquinaria);

    expect($resultado['origen'])->toBe('administrativo');
    expect($resultado['usuarios'])->toContain($usuarioAdmin->id);
});

test('sin nada devuelve usuarios configurados en la tabla DB', function () {
    $tipoMaquinaria = TipoMaquinaria::factory()->create([
        'nombre' => 'Skidder forestal',
        'categoria' => 'extraccion',
    ]);

    $maquinaria = Maquinaria::factory()->create([
        'id_tipo_maquinaria' => $tipoMaquinaria->id_tipo_maquinaria,
    ]);
    // Sin lote, sin encargado, sin empleados administrativos.

    $usuarioConfigurado = Usuario::factory()->create();
    DB::table('configuracion_notificaciones_mantenimiento')->insert([
        'user_id' => $usuarioConfigurado->id,
        'tipo_notificacion' => 'recordatorio',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $resultado = app(NotificacionService::class)->destinatariosMantenimiento($maquinaria);

    expect($resultado['origen'])->toBe('configurados');
    expect($resultado['usuarios'])->toContain($usuarioConfigurado->id);
});
