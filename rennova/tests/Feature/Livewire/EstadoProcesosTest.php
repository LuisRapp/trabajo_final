<?php

use App\Http\Livewire\EstadoProcesos;
use App\Models\EjecucionAutomatizacion;
use App\Models\Usuario;
use App\Services\EjecucionAutomatizacionService;
use Livewire\Livewire;

test('usuario autenticado puede renderizar el estado de procesos', function () {
    Livewire::actingAs(Usuario::factory()->create())
        ->test(EstadoProcesos::class)
        ->assertStatus(200)
        ->assertSet('procesos', fn ($v) => is_array($v))
        ->assertSet('climaPorLote', fn ($v) => is_array($v))
        ->assertSet('cola', fn ($v) => is_array($v));
});

test('el panel muestra atrasado cuando el cron no corrio a tiempo', function () {
    $this->travelTo(now()->setTime(12, 0));

    app(EjecucionAutomatizacionService::class)->registrar('mantenimiento:check-umbrales', 'ok');
    EjecucionAutomatizacion::where('comando', 'mantenimiento:check-umbrales')
        ->update(['ultima_ejecucion_at' => now()->subDays(2)]);

    Livewire::actingAs(Usuario::factory()->create())
        ->test(EstadoProcesos::class)
        ->assertSee('Atrasado');

    $this->travelBack();
});
