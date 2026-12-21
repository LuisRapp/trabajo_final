<?php

use App\Models\Mantenimiento;
use App\Models\Maquinaria;
use App\Models\NotificacionSistema;
use App\Models\Usuario;
use App\Notifications\MantenimientoProgramadoRecordatorio;
use App\Services\ConfiguracionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

test('check-programados marca vencido el mantenimiento no confirmado y notifica a los usuarios configurados', function () {
    $usuario = Usuario::factory()->create();
    DB::table('configuracion_notificaciones_mantenimiento')->insert([
        'user_id' => $usuario->id,
        'tipo_notificacion' => 'recordatorio',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $maquinaria = Maquinaria::factory()->create(['estado' => 'disponible']);
    $mantenimiento = Mantenimiento::factory()->programado()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'fecha_programada' => now()->subDay()->toDateString(),
    ]);

    $this->artisan('mantenimiento:check-programados')->assertExitCode(0);

    expect($mantenimiento->fresh()->estado)->toBe('vencido');

    expect(
        NotificacionSistema::query()
            ->where('user_id', $usuario->id)
            ->where('tipo', 'mantenimiento_vencido')
            ->count()
    )->toBe(1);
});

test('check-programados marca vencido aunque falle la notificacion y registra el contexto', function () {
    $usuario = Usuario::factory()->create();
    DB::table('configuracion_notificaciones_mantenimiento')->insert([
        'user_id' => $usuario->id,
        'tipo_notificacion' => 'recordatorio',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $maquinaria = Maquinaria::factory()->create(['estado' => 'disponible']);
    $mantenimiento = Mantenimiento::factory()->programado()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'fecha_programada' => now()->subDay()->toDateString(),
    ]);

    Log::spy();
    Event::listen('eloquent.creating: '.NotificacionSistema::class, function () {
        throw new RuntimeException('fallo simulado de notificacion');
    });

    $this->artisan('mantenimiento:check-programados')->assertExitCode(0);

    expect($mantenimiento->fresh()->estado)->toBe('vencido')
        ->and(
            NotificacionSistema::query()->where('tipo', 'mantenimiento_vencido')->count()
        )->toBe(0);

    Log::shouldHaveReceived('error')
        ->withArgs(function (string $mensaje, array $contexto = []) use ($mantenimiento, $maquinaria) {
            return ($contexto['id_mantenimiento'] ?? null) === $mantenimiento->id_mantenimiento
                && ($contexto['id_maquinaria'] ?? null) === $maquinaria->id_maquinaria
                && str_contains((string) ($contexto['error'] ?? ''), 'fallo simulado');
        })
        ->once();
});

test('check-programados no marca vencidos los mantenimientos confirmados en curso', function () {
    $maquinaria = Maquinaria::factory()->create(['estado' => 'disponible']);
    $mantenimiento = Mantenimiento::factory()->enCurso()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'fecha_programada' => now()->subDay()->toDateString(),
    ]);

    $this->artisan('mantenimiento:check-programados')->assertExitCode(0);

    expect($mantenimiento->fresh()->estado)->toBe('en curso');
});

test('check-programados re-avisa las vencidas acumuladas una vez por dia', function () {
    ConfiguracionService::establecer('mantenimiento_hora_recordatorio', '00:00');
    Notification::fake();

    $usuario = Usuario::factory()->create();
    DB::table('configuracion_notificaciones_mantenimiento')->insert([
        'user_id' => $usuario->id,
        'tipo_notificacion' => 'recordatorio',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $maquinaria = Maquinaria::factory()->create(['estado' => 'disponible']);
    $vencida = Mantenimiento::factory()->vencido()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
    ]);

    $this->artisan('mantenimiento:check-programados')->assertExitCode(0);

    expect(
        NotificacionSistema::query()
            ->where('user_id', $usuario->id)
            ->where('tipo', 'mantenimiento_vencido')
            ->where('mantenimiento_id', $vencida->id_mantenimiento)
            ->count()
    )->toBe(1);

    Notification::assertSentTo($usuario, MantenimientoProgramadoRecordatorio::class, function ($notification) use ($usuario, $vencida) {
        $mail = $notification->toMail($usuario);
        $lineas = implode(' ', array_merge($mail->introLines, $mail->outroLines));

        return str_contains($lineas, 'VENCIDOS')
            && str_contains($lineas, "Orden #{$vencida->id_mantenimiento}");
    });

    $this->artisan('mantenimiento:check-programados')->assertExitCode(0);

    expect(
        NotificacionSistema::query()
            ->where('user_id', $usuario->id)
            ->where('tipo', 'mantenimiento_vencido')
            ->where('mantenimiento_id', $vencida->id_mantenimiento)
            ->count()
    )->toBe(1);

    Notification::assertSentToTimes($usuario, MantenimientoProgramadoRecordatorio::class, 1);
});

test('check-programados no duplica el aviso interno el dia que la orden vence', function () {
    ConfiguracionService::establecer('mantenimiento_hora_recordatorio', '00:00');
    Notification::fake();

    $usuario = Usuario::factory()->create();
    DB::table('configuracion_notificaciones_mantenimiento')->insert([
        'user_id' => $usuario->id,
        'tipo_notificacion' => 'recordatorio',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $maquinaria = Maquinaria::factory()->create(['estado' => 'disponible']);
    $mantenimiento = Mantenimiento::factory()->programado()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'fecha_programada' => now()->subDay()->toDateString(),
    ]);

    $this->artisan('mantenimiento:check-programados')->assertExitCode(0);

    expect($mantenimiento->fresh()->estado)->toBe('vencido');

    expect(
        NotificacionSistema::query()
            ->where('tipo', 'mantenimiento_vencido')
            ->where('mantenimiento_id', $mantenimiento->id_mantenimiento)
            ->count()
    )->toBe(1);

    Notification::assertNothingSent();
});

test('check-programados avisa vencidas aunque no haya mantenimientos para hoy', function () {
    ConfiguracionService::establecer('mantenimiento_hora_recordatorio', '00:00');
    Notification::fake();

    $usuario = Usuario::factory()->create();
    DB::table('configuracion_notificaciones_mantenimiento')->insert([
        'user_id' => $usuario->id,
        'tipo_notificacion' => 'recordatorio',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $maquinaria = Maquinaria::factory()->create(['estado' => 'disponible']);
    Mantenimiento::factory()->vencido()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
    ]);

    $this->artisan('mantenimiento:check-programados')->assertExitCode(0);

    Notification::assertSentTo($usuario, MantenimientoProgramadoRecordatorio::class);
});
