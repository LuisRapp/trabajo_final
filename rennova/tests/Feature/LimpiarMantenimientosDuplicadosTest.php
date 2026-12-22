<?php

use App\Models\Mantenimiento;
use App\Models\Maquinaria;

test('limpiar-duplicados deja una sola orden abierta por maquinaria con prioridad en curso', function () {
    $maquinaria = Maquinaria::factory()->create();
    Mantenimiento::factory()->vencido()->create(['id_maquinaria' => $maquinaria->id_maquinaria]);
    Mantenimiento::factory()->programado()->create(['id_maquinaria' => $maquinaria->id_maquinaria]);
    $enCurso = Mantenimiento::factory()->enCurso()->create(['id_maquinaria' => $maquinaria->id_maquinaria]);

    $this->artisan('mantenimiento:limpiar-duplicados')->assertExitCode(0);

    $abiertas = Mantenimiento::query()->where('id_maquinaria', $maquinaria->id_maquinaria)->get();

    expect($abiertas)->toHaveCount(1)
        ->and($abiertas->first()->id_mantenimiento)->toBe($enCurso->id_mantenimiento)
        ->and(Mantenimiento::withTrashed()->count())->toBe(3);
});

test('limpiar-duplicados conserva la vencida mas antigua cuando no hay ordenes activas', function () {
    $maquinaria = Maquinaria::factory()->create();
    $vieja = Mantenimiento::factory()->vencido()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'fecha_programada' => now()->subDays(10)->toDateString(),
    ]);
    $nueva = Mantenimiento::factory()->vencido()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'fecha_programada' => now()->subDays(2)->toDateString(),
    ]);

    $this->artisan('mantenimiento:limpiar-duplicados')->assertExitCode(0);

    $abiertas = Mantenimiento::query()->where('id_maquinaria', $maquinaria->id_maquinaria)->get();

    expect($abiertas)->toHaveCount(1)
        ->and($abiertas->first()->id_mantenimiento)->toBe($vieja->id_mantenimiento)
        ->and(Mantenimiento::withTrashed()->find($nueva->id_mantenimiento)->deleted_at)->not->toBeNull();
});

test('limpiar-duplicados no toca completadas ni maquinarias sin duplicados', function () {
    $maquinaria = Maquinaria::factory()->create();
    Mantenimiento::factory()->completado()->create(['id_maquinaria' => $maquinaria->id_maquinaria]);
    Mantenimiento::factory()->programado()->create(['id_maquinaria' => $maquinaria->id_maquinaria]);

    $this->artisan('mantenimiento:limpiar-duplicados')->assertExitCode(0);

    expect(Mantenimiento::query()->count())->toBe(2)
        ->and(Mantenimiento::withTrashed()->count())->toBe(2);
});

test('limpiar-duplicados es idempotente', function () {
    $maquinaria = Maquinaria::factory()->create();
    Mantenimiento::factory()->vencido()->create(['id_maquinaria' => $maquinaria->id_maquinaria]);
    Mantenimiento::factory()->vencido()->create(['id_maquinaria' => $maquinaria->id_maquinaria]);

    $this->artisan('mantenimiento:limpiar-duplicados')->assertExitCode(0);
    $this->artisan('mantenimiento:limpiar-duplicados')->assertExitCode(0);

    expect(Mantenimiento::query()->count())->toBe(1)
        ->and(Mantenimiento::withTrashed()->count())->toBe(2);
});
