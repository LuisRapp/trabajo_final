<?php

use App\Services\ConfiguracionService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ========== TAREAS PROGRAMADAS (SCHEDULER) ==========

// Las frecuencias de mantenimiento se editan desde la UI y se aplican aca.
// Si la base no esta disponible al arrancar, se usan los valores por defecto.
$cronUmbrales = '30 6 * * *';
$cronProgramados = '0 */4 * * *';
$horaPropuestas = '02:00';

try {
    $cronUmbrales = ConfiguracionService::obtener('mantenimiento_hora_verificacion_umbrales', $cronUmbrales) ?: $cronUmbrales;
    $cronProgramados = ConfiguracionService::obtener('mantenimiento_cron_programados', $cronProgramados) ?: $cronProgramados;
    $horaPropuestas = ConfiguracionService::obtener('propuestas_hora_regeneracion', $horaPropuestas) ?: $horaPropuestas;
} catch (\Throwable $e) {
    // Sin base de datos: valores por defecto.
}

// Verificación de umbrales de mantenimiento - Diariamente a las 06:30 (después de clima:analizar de las 06:00)
Schedule::command('mantenimiento:check-umbrales')
    ->cron($cronUmbrales)
    ->withoutOverlapping(10)
    ->onFailure(function () {
        \Log::error('Tarea de mantenimiento fallida: mantenimiento:check-umbrales');
    })
    ->onSuccess(function () {
        \Log::info('Tarea de mantenimiento completada: mantenimiento:check-umbrales');
    });

// Análisis de decisiones climáticas - Cada 6 horas
Schedule::command('clima:decisiones')
    ->everySixHours()
    ->withoutOverlapping(5)
    ->onFailure(function () {
        \Log::error('Tarea de clima fallida: clima:decisiones');
    })
    ->onSuccess(function () {
        \Log::info('Tarea de clima completada: clima:decisiones');
    });

// Análisis de riesgo climático - Diariamente a las 6:00 AM
Schedule::command('clima:analizar --dias=7')
    ->dailyAt('06:00')
    ->withoutOverlapping(10)
    ->onFailure(function () {
        \Log::error('Tarea de riesgo climático fallida: clima:analizar');
    })
    ->onSuccess(function () {
        \Log::info('Tarea de riesgo climático completada: clima:analizar');
    });

// Sincronizacion de clima real (historico) - Diariamente a las 00:30 AM
Schedule::command('clima:real')
    ->dailyAt('00:30')
    ->withoutOverlapping(10)
    ->onFailure(function () {
        \Log::error('Tarea de clima real fallida: clima:real');
    })
    ->onSuccess(function () {
        \Log::info('Tarea de clima real completada: clima:real');
    });
// Regeneracion nocturna de propuestas de asignacion.
// La hora se edita desde "Parametros de propuestas".
Schedule::command('propuestas:regenerar')
    ->dailyAt($horaPropuestas)
    ->withoutOverlapping(30)
    ->onFailure(function () {
        \Log::error('Tarea de propuestas fallida: propuestas:regenerar');
    })
    ->onSuccess(function () {
        \Log::info('Tarea de propuestas completada: propuestas:regenerar');
    });
// Verificación de mantenimientos programados - Cada 4 horas
Schedule::command('mantenimiento:check-programados')
    ->cron($cronProgramados)
    ->withoutOverlapping(5)
    ->onFailure(function () {
        \Log::error('Tarea de mantenimientos programados fallida: mantenimiento:check-programados');
    })
    ->onSuccess(function () {
        \Log::info('Tarea de mantenimientos programados completada: mantenimiento:check-programados');
    });
