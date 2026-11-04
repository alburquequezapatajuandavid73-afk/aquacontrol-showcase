<?php

use App\Models\ClienteDireccion;
use App\Models\ZonaReparto;
use App\Services\VerificacionTerritorialService;
use Tests\TestCase;

uses(TestCase::class);

function zonaParaVerificacionTerritorial(array $atributos = []): ZonaReparto
{
    return new ZonaReparto([
        'latitud' => 0,
        'longitud' => 0,
        'radio_cobertura_km' => 1,
        ...$atributos,
    ]);
}

it('clasifica coordenadas dentro cerca y fuera del radio orientativo', function (): void {
    $servicio = app(VerificacionTerritorialService::class);
    $zona = zonaParaVerificacionTerritorial();

    $coherente = $servicio->evaluar(0.004, 0, $zona);
    $limite = $servicio->evaluar(0.009, 0, $zona);
    $fuera = $servicio->evaluar(0.020, 0, $zona);

    expect($coherente['estado'])->toBe(ClienteDireccion::VERIFICACION_COHERENTE)
        ->and($coherente['requiere_revision'])->toBeFalse()
        ->and($coherente['revision_obligatoria'])->toBeFalse()
        ->and($coherente['distancia_km'])->toBeGreaterThan(0.4)
        ->and($limite['estado'])->toBe(ClienteDireccion::VERIFICACION_CERCA_LIMITE)
        ->and($limite['requiere_revision'])->toBeTrue()
        ->and($limite['revision_obligatoria'])->toBeFalse()
        ->and($fuera['estado'])->toBe(ClienteDireccion::VERIFICACION_FUERA_ZONA)
        ->and($fuera['requiere_revision'])->toBeTrue()
        ->and($fuera['revision_obligatoria'])->toBeTrue();
});

it('distingue destinos sin coordenadas sin zona y zonas sin geometria', function (): void {
    $servicio = app(VerificacionTerritorialService::class);

    expect($servicio->evaluar(null, null, zonaParaVerificacionTerritorial())['estado'])
        ->toBe(ClienteDireccion::VERIFICACION_SIN_UBICACION)
        ->and($servicio->evaluar(0, 0, null)['estado'])
        ->toBe(ClienteDireccion::VERIFICACION_SIN_ZONA)
        ->and($servicio->evaluar(0, 0, zonaParaVerificacionTerritorial([
            'latitud' => null,
            'longitud' => null,
            'radio_cobertura_km' => null,
        ]))['estado'])
        ->toBe(ClienteDireccion::VERIFICACION_PENDIENTE);
});
