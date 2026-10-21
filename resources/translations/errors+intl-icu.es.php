<?php

declare(strict_types=1);

/**
 * Derafu: Console - Symfony Console integration for the Derafu Kernel.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

return [
    'The console application factory must return an instance of {interface}; {type} given.' =>
        'La fábrica de la aplicación de consola debe devolver una instancia de {interface}; se recibió {type}.',
    'The console command IDs parameter must be an array; {type} given.' =>
        'El parámetro de identificadores de comandos de consola debe ser un arreglo; se recibió {type}.',
    'Each console command ID must be a string; {type} given.' =>
        'Cada identificador de comando de consola debe ser un string; se recibió {type}.',
    'The console service {id} must be a Command; {type} given.' =>
        'El servicio de consola {id} debe ser un Command; se recibió {type}.',
    'The console parameter {name} must be a string; {type} given.' =>
        'El parámetro de consola {name} debe ser un string; se recibió {type}.',
];
