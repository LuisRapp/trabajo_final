<?php

/**
 * Configuración del motor de propuestas de asignación.
 *
 * El objetivo en días se ajusta en runtime desde "Parámetros de propuestas".
 * Las plantillas de cuadrilla viven acá hasta que exista la pantalla para
 * editarlas.
 */
return [
    // Hora a la que se regeneran las propuestas cada noche.
    'hora_regeneracion' => env('PROPUESTAS_HORA_REGENERACION', '02:00'),

    // Días objetivo para terminar una tarea. Define cuántas cuadrillas se
    // proponen: las necesarias para cumplirlo, con tope en lo disponible.
    'objetivo_dias' => (int) env('PROPUESTAS_OBJETIVO_DIAS', 30),

    /*
    |--------------------------------------------------------------------------
    | Plantillas de cuadrilla por tipo de tarea
    |--------------------------------------------------------------------------
    |
    | Cada plantilla describe UNA cuadrilla y su rendimiento:
    |   dias_por_ha  -> lo que tarda esa cuadrilla en hacer una hectárea
    |   lineas       -> qué capacidad hace falta, cuántas y con qué se cubre
    |                   (maquina | persona). `respaldo` se usa cuando la
    |                   capacidad principal no tiene máquina disponible.
    |
    | El transporte no va en la cuadrilla: el camión es de la venta.
    */
    'plantillas' => [
        'tala_rasa' => [
            'dias_por_ha' => 5,
            'lineas' => [
                ['capacidad' => 'extraccion', 'cantidad' => 1, 'provision' => 'maquina'],
                ['capacidad' => 'carga', 'cantidad' => 1, 'provision' => 'maquina'],
                [
                    'capacidad' => 'corte_mecanico',
                    'cantidad' => 1,
                    'provision' => 'maquina',
                    'respaldo' => ['capacidad' => 'corte_manual', 'cantidad' => 1, 'provision' => 'persona'],
                ],
                ['capacidad' => 'apoyo', 'cantidad' => 2, 'provision' => 'persona'],
            ],
        ],
        'raleo' => [
            'dias_por_ha' => 5,
            'lineas' => [
                ['capacidad' => 'extraccion', 'cantidad' => 1, 'provision' => 'maquina'],
                ['capacidad' => 'carga', 'cantidad' => 1, 'provision' => 'maquina'],
                [
                    'capacidad' => 'corte_mecanico',
                    'cantidad' => 1,
                    'provision' => 'maquina',
                    'respaldo' => ['capacidad' => 'corte_manual', 'cantidad' => 1, 'provision' => 'persona'],
                ],
                ['capacidad' => 'apoyo', 'cantidad' => 2, 'provision' => 'persona'],
            ],
        ],
        'poda' => [
            'dias_por_ha' => 3,
            'lineas' => [
                [
                    'capacidad' => 'corte_mecanico',
                    'cantidad' => 1,
                    'provision' => 'maquina',
                    'respaldo' => ['capacidad' => 'corte_manual', 'cantidad' => 1, 'provision' => 'persona'],
                ],
                ['capacidad' => 'apoyo', 'cantidad' => 1, 'provision' => 'persona'],
            ],
        ],
        'limpieza' => [
            'dias_por_ha' => 3,
            'lineas' => [
                ['capacidad' => 'apoyo', 'cantidad' => 2, 'provision' => 'persona'],
            ],
        ],
    ],
];
