<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogoController;
use App\Http\Controllers\Api\ClienteAuthController;
use App\Http\Controllers\Api\ClienteDireccionController;
use App\Http\Controllers\Api\ClienteDispositivoController;
use App\Http\Controllers\Api\CoberturaRepartoController;
use App\Http\Controllers\Api\FirebaseTokenController;
use App\Http\Controllers\Api\IdentidadEmpresaController;
use App\Http\Controllers\Api\MediosCobroController;
use App\Http\Controllers\Api\MobilePasswordResetController;
use App\Http\Controllers\Api\RepartidorController;
use App\Http\Controllers\Api\RepartidorUbicacionController;
use App\Http\Controllers\PedidoController;
use App\Http\Controllers\VentaController;
use Illuminate\Support\Facades\Route;

// Rutas públicas de la app: la empresa llega por cabecera X-Empresa o parámetro "empresa".
Route::middleware('empresa.contexto')->group(function (): void {
    Route::post('/clientes', [ClienteAuthController::class, 'store'])->middleware('throttle:10,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/consultar-documento/{numero}', [ClienteAuthController::class, 'consultarDocumento'])->middleware('throttle:20,1');
    Route::get('/catalogo', [CatalogoController::class, 'index']);
    // Catálogo territorial público: permite elegir una zona activa durante el registro.
    // No expone coordenadas internas, repartidores ni carga operativa.
    Route::get('/reparto/cobertura', CoberturaRepartoController::class)->middleware('throttle:60,1');
    Route::get('/empresa/identidad', IdentidadEmpresaController::class)->middleware('throttle:60,1');
    Route::post('/password/forgot', [MobilePasswordResetController::class, 'requestCode'])->middleware('throttle:5,1');
    Route::post('/password/reset', [MobilePasswordResetController::class, 'reset'])->middleware('throttle:10,1');
    Route::post('/cliente/activacion/reenviar', [ClienteAuthController::class, 'reenviarActivacion'])->middleware('throttle:5,1');
});

Route::middleware(['auth:sanctum', 'throttle:120,1', 'empresa.contexto'])->group(function (): void {
    Route::get('/perfil', [AuthController::class, 'perfil'])->middleware('api.role:cliente,repartidor');
    Route::patch('/perfil', [AuthController::class, 'actualizarPerfil'])->middleware('api.role:cliente,repartidor');
    Route::patch('/perfil/password', [AuthController::class, 'actualizarPassword'])->middleware(['api.role:cliente,repartidor', 'throttle:6,1']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::middleware('api.role:cliente')->group(function (): void {
        Route::get('/medios-cobro', [MediosCobroController::class, 'index']);
        Route::get('/medios-cobro/{medioPago}/qr', [MediosCobroController::class, 'qr'])->name('api.medios-cobro.qr');
        Route::get('/cliente/direcciones', [ClienteDireccionController::class, 'index']);
        Route::post('/cliente/direcciones', [ClienteDireccionController::class, 'store']);
        Route::put('/cliente/direcciones/{direccion}', [ClienteDireccionController::class, 'update']);
        Route::patch('/cliente/direcciones/{direccion}/predeterminada', [ClienteDireccionController::class, 'predeterminada']);
        Route::delete('/cliente/direcciones/{direccion}', [ClienteDireccionController::class, 'destroy']);
        Route::post('/pedidos/crear', [PedidoController::class, 'store']);
        Route::get('/mis-pedidos', [PedidoController::class, 'misPedidos']);
        Route::get('/pedidos/{id}/tracking', [PedidoController::class, 'tracking']);
        Route::post('/firebase/custom-token', FirebaseTokenController::class)->middleware('throttle:20,1');
        Route::post('/dispositivos/token', [ClienteDispositivoController::class, 'store'])->middleware('throttle:20,1');
        Route::delete('/dispositivos/token', [ClienteDispositivoController::class, 'destroy'])->middleware('throttle:20,1');
        Route::get('/mis-comprobantes', [VentaController::class, 'misComprobantes']);
        Route::get('/ventas/pdf/{id}', [VentaController::class, 'descargarPdf']);
    });

    Route::prefix('repartidor')->middleware('api.role:repartidor')->group(function (): void {
        Route::get('/lotes', [RepartidorController::class, 'lotes']);
        Route::get('/historial', [RepartidorController::class, 'historial']);
        Route::get('/resumen', [RepartidorController::class, 'resumen']);
        Route::post('/lotes/{lote}/iniciar', [RepartidorController::class, 'iniciar']);
        Route::post('/lotes/{lote}/ubicaciones', [RepartidorUbicacionController::class, 'store'])->middleware('throttle:30,1');
        Route::patch('/pedidos/{pedido}/estado', [RepartidorController::class, 'actualizar']);
        Route::post('/pedidos/{pedido}/incidencias', [RepartidorController::class, 'incidencia']);
    });

});
