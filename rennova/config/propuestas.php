<?php

/**
 * Valores por defecto del motor de propuestas de asignación.
 *
 * Se usan cuando no hay histórico suficiente (o no hay ninguno). Se pueden
 * ajustar en runtime desde la pantalla "Parámetros de propuestas"; estos son
 * los valores de fábrica.
 */
return [
    // Persona-día por hectárea cuando no hay histórico.
    'personas_por_ha' => (float) env('PROPUESTAS_PERSONAS_POR_HA', 5),

    // Máquina-día por hectárea cuando no hay histórico.
    'maquinarias_por_ha' => (float) env('PROPUESTAS_MAQUINARIAS_POR_HA', 5),

    // Duración estimada por hectárea cuando no hay histórico.
    'dias_por_ha' => (float) env('PROPUESTAS_DIAS_POR_HA', 5),

    // Equipo sugerido (personas por día) cuando no hay histórico.
    'equipo_sugerido' => (int) env('PROPUESTAS_EQUIPO_SUGERIDO', 3),

    // Máquinas sugeridas cuando no hay histórico. Con histórico manda el dato
    // real: si la tarea se hizo a mano, la sugerencia es 0.
    'maquinarias_sugeridas' => (int) env('PROPUESTAS_MAQUINARIAS_SUGERIDAS', 2),
];
