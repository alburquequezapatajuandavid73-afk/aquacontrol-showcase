<?php

use App\Http\Controllers\AjusteInventarioController;
use App\Http\Controllers\AparienciaController;
use App\Http\Controllers\AsistenciaController;
use App\Http\Controllers\CategoriaController;
use App\Http\Controllers\CategoriaInsumoController;
use App\Http\Controllers\ClienteActivationController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\CompraController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeudaClienteController;
use App\Http\Controllers\EmpresaController;
use App\Http\Controllers\EmpresaTerritorioController;
use App\Http\Controllers\InventarioController;
use App\Http\Controllers\KardexController;
use App\Http\Controllers\LoteProductoController;
use App\Http\Controllers\MermaController;
use App\Http\Controllers\PedidoController;
use App\Http\Controllers\Plataforma\AparienciaController as PlataformaAparienciaController;
use App\Http\Controllers\Plataforma\DashboardController as PlataformaDashboardController;
use App\Http\Controllers\Plataforma\EmpresasController as PlataformaEmpresasController;
use App\Http\Controllers\Plataforma\EquipoController as PlataformaEquipoController;
use App\Http\Controllers\PrecioProductoController;
use App\Http\Controllers\ProduccionController;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\RepartoMapaController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\SedeOperativaController;
use App\Http\Controllers\ActividadController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VentaController;
use App\Http\Middleware\ResolverEmpresaActual;
use App\Http\Middleware\ResolveSedeOperativa;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Support\Facades\Route;

// Entrada pública única: la pantalla de acceso ya utiliza layouts/guest.blade.php.
Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::get('/activar-cuenta/{token}', [ClienteActivationController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{64}')
    ->middleware('throttle:30,1')
    ->name('cliente.activacion.show');
Route::post('/activar-cuenta', [ClienteActivationController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('cliente.activacion.store');

// 🚀 GRUPO GLOBAL: Requiere estar Autenticado Y tener la Cuenta Activa
Route::middleware(['auth', 'check.estado', ResolverEmpresaActual::class, ResolveSedeOperativa::class])->group(function () {

    // 🌐 PLATAFORMA: alta y soporte de empresas (solo personal de plataforma)
    Route::prefix('plataforma')->name('plataforma.')->middleware('role:'.User::ROL_PLATAFORMA)->group(function (): void {
        Route::get('/', PlataformaDashboardController::class)->name('dashboard');
        Route::get('/empresas', [PlataformaEmpresasController::class, 'index'])->name('empresas.index');
        Route::get('/empresas/crear', [PlataformaEmpresasController::class, 'create'])->name('empresas.create');
        Route::post('/empresas', [PlataformaEmpresasController::class, 'store'])->name('empresas.store');
        Route::get('/empresas/{empresa}/editar', [PlataformaEmpresasController::class, 'edit'])->name('empresas.edit');
        Route::put('/empresas/{empresa}', [PlataformaEmpresasController::class, 'update'])->name('empresas.update');
        Route::patch('/empresas/{empresa}/estado', [PlataformaEmpresasController::class, 'cambiarEstado'])->name('empresas.estado');
        Route::post('/empresas/{empresa}/entrar', [PlataformaEmpresasController::class, 'entrar'])->name('empresas.entrar');
        Route::delete('/contexto', [PlataformaEmpresasController::class, 'salir'])->name('contexto.salir');
        Route::get('/apariencia', [PlataformaAparienciaController::class, 'edit'])->name('apariencia.edit');
        Route::put('/apariencia', [PlataformaAparienciaController::class, 'update'])->name('apariencia.update');
        Route::get('/apariencia/empresas/{empresa}', [PlataformaAparienciaController::class, 'editEmpresa'])->name('apariencia.empresa.edit');
        Route::put('/apariencia/empresas/{empresa}', [PlataformaAparienciaController::class, 'updateEmpresa'])->name('apariencia.empresa.update');
        Route::delete('/apariencia/empresas/{empresa}', [PlataformaAparienciaController::class, 'restablecerEmpresa'])->name('apariencia.empresa.restablecer');
        Route::get('/apariencia/empresas/{empresa}/sucursales/{sede}', [PlataformaAparienciaController::class, 'editSucursal'])->whereNumber('sede')->name('apariencia.sucursal.edit');
        Route::put('/apariencia/empresas/{empresa}/sucursales/{sede}', [PlataformaAparienciaController::class, 'updateSucursal'])->whereNumber('sede')->name('apariencia.sucursal.update');
        Route::delete('/apariencia/empresas/{empresa}/sucursales/{sede}', [PlataformaAparienciaController::class, 'restablecerSucursal'])->whereNumber('sede')->name('apariencia.sucursal.restablecer');
        Route::get('/equipo', [PlataformaEquipoController::class, 'index'])->name('equipo.index');
        Route::post('/equipo', [PlataformaEquipoController::class, 'store'])->name('equipo.store');
        Route::patch('/equipo/{usuario}/estado', [PlataformaEquipoController::class, 'cambiarEstado'])->name('equipo.estado');
    });

    Route::patch('/contexto-operativo/sede', [SedeOperativaController::class, 'update'])->name('contexto.sede.update');
    Route::delete('/contexto-operativo/sede', [SedeOperativaController::class, 'destroy'])->name('contexto.sede.destroy');

    // 📈 DASHBOARD CENTRAL
    Route::middleware(['permission:modulo dashboard'])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/ventas/grafico-mensual', [DashboardController::class, 'getVentasMensuales'])->name('ventas.grafico-mensual');
    });

    // 🏢 MÓDULO DE EMPRESA Y DATOS FISCALES
    Route::middleware(['permission:modulo empresa'])->group(function () {
        Route::get('/empresa/configuracion', [EmpresaController::class, 'edit'])->name('empresa.edit');
        Route::put('/empresa/configuracion', [EmpresaController::class, 'update'])->name('empresa.update');
        Route::get('/empresa/medios-cobro', [EmpresaController::class, 'editMediosCobro'])->name('empresa.medios-cobro.edit');
        Route::put('/empresa/medios-cobro', [EmpresaController::class, 'updateMediosCobro'])->name('empresa.medios-cobro.update');
        Route::get('/empresa/medios-cobro/{medioPago}/qr', [EmpresaController::class, 'verQr'])->name('empresa.medios-cobro.qr');
        Route::get('/empresa/apariencia', [AparienciaController::class, 'edit'])->name('apariencia.edit');
        Route::put('/empresa/apariencia', [AparienciaController::class, 'update'])->name('apariencia.update');
        Route::get('/empresa/apariencia/sucursales/{sede}', [AparienciaController::class, 'editSucursal'])->name('apariencia.sucursal.edit');
        Route::put('/empresa/apariencia/sucursales/{sede}', [AparienciaController::class, 'updateSucursal'])->name('apariencia.sucursal.update');
        Route::delete('/empresa/apariencia/sucursales/{sede}', [AparienciaController::class, 'destroySucursal'])->name('apariencia.sucursal.destroy');
    });

    // 🏬 Sucursales y zonas: el territorio de la empresa se define aquí, no en Reparto.
    // Se admite "modulo delivery" para no bloquear a los perfiles que ya lo gestionaban.
    Route::middleware(['permission:modulo empresa|modulo delivery'])->group(function (): void {
        Route::get('/empresa/sucursales', [EmpresaTerritorioController::class, 'index'])->name('empresa.sedes.index');
        Route::post('/empresa/sucursales', [EmpresaTerritorioController::class, 'storeSede'])->name('empresa.sedes.store');
        Route::get('/empresa/sucursales/{sede}/zonas', [EmpresaTerritorioController::class, 'showSede'])->whereNumber('sede')->name('empresa.sedes.zonas');
        Route::put('/empresa/sucursales/{sede}', [EmpresaTerritorioController::class, 'updateSede'])->whereNumber('sede')->name('empresa.sedes.update');
        Route::patch('/empresa/sucursales/{sede}/estado', [EmpresaTerritorioController::class, 'toggleSede'])->whereNumber('sede')->name('empresa.sedes.estado');
        Route::post('/empresa/zonas', [EmpresaTerritorioController::class, 'storeZona'])->name('empresa.zonas.store');
        Route::put('/empresa/zonas/{zona}', [EmpresaTerritorioController::class, 'updateZona'])->whereNumber('zona')->name('empresa.zonas.update');
        Route::patch('/empresa/zonas/{zona}/estado', [EmpresaTerritorioController::class, 'toggleZona'])->whereNumber('zona')->name('empresa.zonas.estado');
    });

    // Grupo protegido para el Administrador (Asistencias)
    Route::middleware(['permission:modulo asistencia'])->group(function () {
        Route::get('/asistencias/admin', [AsistenciaController::class, 'index'])->name('asistencias.index');
        Route::post('/asistencias/guardar', [AsistenciaController::class, 'storeOrUpdate'])->name('asistencias.store');
    });

    // Grupo protegido para el Fichaje de Trabajadores
    Route::middleware(['permission:modulo fichaje'])->group(function () {
        Route::get('/asistencia/fichaje', [AsistenciaController::class, 'fichajeIndex'])->name('asistencia.fichar');
        Route::post('/asistencia/marcar-entrada', [AsistenciaController::class, 'marcarEntrada'])->name('asistencia.marcar.entrada');
        Route::post('/asistencia/marcar-salida', [AsistenciaController::class, 'marcarSalida'])->name('asistencia.marcar.salida');
    });

    // 🛒 MÓDULO DE VENTAS (Punto de Despacho)
    Route::middleware(['permission:modulo ventas'])->group(function () {
        Route::get('/ventas', [VentaController::class, 'index'])->name('ventas.index');
        Route::get('/ventas/crear', [VentaController::class, 'create'])->name('ventas.create');
        Route::post('/ventas', [VentaController::class, 'store'])->name('ventas.store');
        Route::post('/ventas/cierre-caja', [VentaController::class, 'procesarCierre'])->name('ventas.cierreCaja');
        Route::post('/ventas/abrir-caja', [VentaController::class, 'abrirCaja'])->name('ventas.abrirCaja');
        Route::get('/ventas/caja-activa/resumen', [VentaController::class, 'resumenCajaActiva'])->name('ventas.cajaActiva.resumen');
        Route::post('/ventas/deudas/{id}/abonos', [VentaController::class, 'registrarAbono'])->name('ventas.deudas.abonos');
        Route::get('/cobranzas', [DeudaClienteController::class, 'index'])->name('cobranzas.index');
        Route::post('/ventas/{id}/anular', [VentaController::class, 'anular'])->name('ventas.anular');
        Route::get('/ventas/cierre/{id}/pdf', [VentaController::class, 'descargarPdfCierre'])->name('ventas.cierrePdf');
        Route::get('/ventas/cierres/diario/pdf', [VentaController::class, 'descargarPdfCierreDiario'])->name('ventas.cierreDiarioPdf');
        Route::get('/ventas/{id}/ticket', [VentaController::class, 'ticket'])->name('ventas.ticket');
    });

    // 💰 MÓDULO DE FINANZAS / CONFIGURACIÓN DE PRECIOS Y TARIFAS
    Route::middleware(['permission:modulo administrativo'])->group(function () {
        Route::get('/configuracion-precios', [PrecioProductoController::class, 'index'])->name('precios.index');
        Route::post('/configuracion-precios', [PrecioProductoController::class, 'store'])->name('precios.store');
        Route::post('/configuracion-precios/borradores', [PrecioProductoController::class, 'crearBorrador'])->name('precios.borradores.store');
        Route::put('/configuracion-precios/{configuracion}/borrador', [PrecioProductoController::class, 'guardarBorrador'])->name('precios.borradores.update');
        Route::delete('/configuracion-precios/{configuracion}/borrador', [PrecioProductoController::class, 'descartarBorrador'])->name('precios.borradores.destroy');
        Route::post('/configuracion-precios/{configuracion}/publicar', [PrecioProductoController::class, 'publicar'])->name('precios.publicar');
        Route::post('/configuracion-precios/{id}/activar', [PrecioProductoController::class, 'activar'])->name('precios.activar');
        Route::post('/configuracion-precios/{id}/clonar', [PrecioProductoController::class, 'clonar'])->name('precios.clonar');
    });

    // 📦 MÓDULO DE INVENTARIO CENTRAL (Consulta y Despacho en Racks)
    Route::middleware('permission:modulo inventario')->group(function () {
        Route::get('/inventarios/racks', [InventarioController::class, 'index'])->name('inventarios.index');
        Route::get('/inventarios/alertas', [InventarioController::class, 'alertas'])->name('inventarios.alertas');
        Route::get('/inventarios/historial', [KardexController::class, 'index'])->name('inventarios.historial');
        Route::get('/inventarios/kardex/feed', [KardexController::class, 'feed'])->name('kardex.feed');
        Route::get('/inventarios/kardex/movimientos/{movimiento}/pdf', [KardexController::class, 'movimientoPdf'])->name('kardex.movimientos.pdf');
        Route::get('/inventarios/kardex/reportes/diario', [KardexController::class, 'diarioPdf'])->name('kardex.reportes.diario');
        Route::post('/inventarios/ajustes', [AjusteInventarioController::class, 'store'])->middleware('permission:ajustar inventario')->name('inventarios.ajustes.store');
    });

    Route::middleware(['permission:modulo compras'])->group(function () {
        Route::get('/compras', [CompraController::class, 'index'])->name('compras.index');
        Route::get('/compras/crear', [CompraController::class, 'create'])->name('compras.create');
        Route::post('/compras', [CompraController::class, 'store'])->name('compras.store');
        Route::get('/compras/{compra}/editar', [CompraController::class, 'edit'])->name('compras.edit');
        Route::put('/compras/{compra}', [CompraController::class, 'update'])->name('compras.update');
        Route::post('/compras/{compra}/recepcionar', [CompraController::class, 'recepcionar'])->name('compras.recepcionar');
        Route::post('/compras/{compra}/anular', [CompraController::class, 'anular'])->name('compras.anular');
        Route::get('/proveedores', [ProveedorController::class, 'index'])->name('proveedores.index');
        Route::post('/proveedores', [ProveedorController::class, 'store'])->name('proveedores.store');
        Route::get('/proveedores/{proveedor}', [ProveedorController::class, 'show'])->name('proveedores.show');
        Route::put('/proveedores/{proveedor}', [ProveedorController::class, 'update'])->name('proveedores.update');
    });

    // 🏭 MÓDULO DE PRODUCCIÓN (Operación de Planta y Transformación)
    Route::middleware('permission:modulo produccion')->group(function () {
        Route::post('/inventarios/ingresar-lote', [InventarioController::class, 'ingresarLote'])->name('inventarios.ingresarLote');
        Route::post('/inventarios/configurar-stock-inicial', [ProduccionController::class, 'configurarStockInicial'])
            ->middleware('permission:ajustar inventario')
            ->name('inventarios.configurarStockInicial');
        Route::post('/inventarios/devolver-envases', [InventarioController::class, 'devolverEnvases'])->name('inventarios.devolverEnvases');

        Route::get('/produccion/materia-prima', [ProduccionController::class, 'materiaPrimaIndex'])->name('produccion.materiaprima');
        Route::get('/produccion/materia-prima/{inventario}/lotes', [ProduccionController::class, 'lotes'])->name('inventarios.lotes');
        Route::post('/produccion/materia-prima/{inventario}/lotes/{lote}/baja', [ProduccionController::class, 'darDeBajaLote'])->name('inventarios.lotes.baja');
        Route::post('/produccion/materia-prima/comprar', [ProduccionController::class, 'comprarLote'])->name('inventarios.comprar');
        Route::post('/produccion/materia-prima/nuevo-insumo', [ProduccionController::class, 'storeInsumo'])->name('inventarios.storeInsumo');
        Route::post('/produccion/categorias-insumo', [CategoriaInsumoController::class, 'store'])->name('inventarios.categoriasInsumo.store');
        Route::put('/produccion/categorias-insumo/{categoria}', [CategoriaInsumoController::class, 'update'])->name('inventarios.categoriasInsumo.update');
        Route::patch('/produccion/categorias-insumo/{categoria}/estado', [CategoriaInsumoController::class, 'toggleEstado'])->name('inventarios.categoriasInsumo.estado');
        Route::post('/produccion/tipos-envase', [ProduccionController::class, 'storeTipoEnvase'])->name('inventarios.tiposEnvase.store');
        Route::put('/produccion/tipos-envase/{id}', [ProduccionController::class, 'updateTipoEnvase'])->name('inventarios.tiposEnvase.update');
        Route::put('/produccion/materia-prima/insumo/{id}', [ProduccionController::class, 'updateInsumo'])->name('inventarios.updateInsumo');
        Route::delete('/produccion/materia-prima/insumo/{id}', [ProduccionController::class, 'destroyInsumo'])->name('inventarios.destroyInsumo');

        Route::get('/produccion/recetas', [ProductoController::class, 'index'])->name('produccion.recetas.index');
        Route::post('/produccion/recetas', [ProductoController::class, 'store'])->name('produccion.recetas.store');
        Route::get('/produccion/recetas/{id}/editar', [ProductoController::class, 'edit'])->name('produccion.recetas.edit');
        Route::put('/produccion/recetas/{id}', [ProductoController::class, 'update'])->name('produccion.recetas.update');

        Route::get('/produccion/categorias', [CategoriaController::class, 'index'])->name('produccion.categorias.index');
        Route::post('/produccion/categorias', [CategoriaController::class, 'store'])->name('produccion.categorias.store');
        Route::put('/produccion/categorias/{id}', [CategoriaController::class, 'update'])->name('produccion.categorias.update');
        Route::patch('/produccion/categorias/{id}/estado', [CategoriaController::class, 'toggleEstado'])->name('produccion.categorias.estado');

        Route::get('/produccion/llenado', [ProduccionController::class, 'index'])->name('produccion.index');
        Route::post('/produccion/llenado/abastecer', [ProduccionController::class, 'abastecer'])->name('inventarios.abastecer');

        // Fase 4 (P1-3): reporte y trazabilidad de lotes de producto terminado.
        Route::get('/produccion/lotes-producto', [LoteProductoController::class, 'index'])->name('produccion.lotesProducto.index');
        Route::get('/produccion/lotes-producto/{lote}/baja', [LoteProductoController::class, 'darDeBajaForm'])
            ->whereNumber('lote')
            ->name('produccion.lotesProducto.baja');
        Route::post('/produccion/lotes-producto/{lote}/baja', [LoteProductoController::class, 'darDeBaja'])
            ->whereNumber('lote')
            ->name('produccion.lotesProducto.darDeBaja');
        Route::get('/produccion/lotes-producto/{lote}', [LoteProductoController::class, 'show'])
            ->whereNumber('lote')
            ->name('produccion.lotesProducto.show');

        Route::get('/produccion/mermas', [MermaController::class, 'index'])->name('produccion.mermas');
        Route::post('/produccion/mermas', [MermaController::class, 'store'])->name('produccion.mermas.store');
    });

    // 🛵 MÓDULO DE DELIVERY / PEDIDOS
    Route::middleware(['permission:modulo delivery'])->group(function () { // <--- Cambiado a 'modulo delivery'
        Route::get('/pedidos', [PedidoController::class, 'index'])->name('pedidos.index');
        Route::get('/pedidos/panel', [PedidoController::class, 'panel'])->name('pedidos.panel');
        Route::get('/pedidos/incidencias', [PedidoController::class, 'incidencias'])->name('pedidos.incidencias');
        Route::get('/pedidos/mapa/rutas-activas', RepartoMapaController::class)->name('pedidos.mapa');
        Route::post('/pedidos/asignar-lote', [PedidoController::class, 'asignarLote'])->name('pedidos.asignarLote');
        Route::get('/pedidos/{pedido}/comprobante-pago', [PedidoController::class, 'verComprobantePago'])->name('pedidos.comprobantePago');
        Route::patch('/pedidos/{pedido}/confirmar-comprobante-pago', [PedidoController::class, 'confirmarComprobantePago'])->name('pedidos.confirmarComprobantePago');
        Route::patch('/pedidos/{pedido}/cobertura', [PedidoController::class, 'actualizarCobertura'])->name('pedidos.cobertura');
        Route::patch('/pedidos/{pedido}/cancelar', [PedidoController::class, 'cancelar'])->name('pedidos.cancelar');
        // Alias de compatibilidad: el CRUD territorial ahora vive en el módulo Empresa.
        Route::redirect('/reparto/configuracion', '/empresa/sucursales')->name('reparto.configuracion');
        Route::get('/reparto/sedes/{sede}/zonas', fn (Sede $sede) => redirect()->route('empresa.sedes.zonas', $sede))->name('reparto.sedes.zonas');
        Route::post('/reparto/sedes', [EmpresaTerritorioController::class, 'storeSede'])->name('reparto.sedes.store');
        Route::put('/reparto/sedes/{sede}', [EmpresaTerritorioController::class, 'updateSede'])->name('reparto.sedes.update');
        Route::patch('/reparto/sedes/{sede}/estado', [EmpresaTerritorioController::class, 'toggleSede'])->name('reparto.sedes.estado');
        Route::post('/reparto/zonas', [EmpresaTerritorioController::class, 'storeZona'])->name('reparto.zonas.store');
        Route::put('/reparto/zonas/{zona}', [EmpresaTerritorioController::class, 'updateZona'])->name('reparto.zonas.update');
        Route::patch('/reparto/zonas/{zona}/estado', [EmpresaTerritorioController::class, 'toggleZona'])->name('reparto.zonas.estado');
    });

    // 🤝 MÓDULO DE CLIENTES
    Route::get('/clientes/buscar-activos', [ClienteController::class, 'buscarActivosApi'])
        ->middleware('permission:modulo clientes|modulo ventas')
        ->name('clientes.buscarActivosApi');
    Route::middleware('permission:modulo clientes')->group(function (): void {
        Route::post('/clientes/{cliente}/reenviar-activacion', [ClienteController::class, 'reenviarActivacion'])
            ->middleware('throttle:5,1')
            ->name('clientes.activacion.reenviar');
        Route::post('/clientes/{cliente}/direcciones', [ClienteController::class, 'storeDireccion'])->name('clientes.direcciones.store');
        Route::put('/clientes/{cliente}/direcciones/{direccion}', [ClienteController::class, 'updateDireccion'])->name('clientes.direcciones.update');
        Route::patch('/clientes/{cliente}/direcciones/{direccion}/predeterminada', [ClienteController::class, 'predeterminarDireccion'])->name('clientes.direcciones.predeterminada');
        Route::delete('/clientes/{cliente}/direcciones/{direccion}', [ClienteController::class, 'destroyDireccion'])->name('clientes.direcciones.destroy');
        Route::patch('/clientes/{cliente}/direcciones/{direccion}/activar', [ClienteController::class, 'activarDireccion'])->name('clientes.direcciones.activar');
    });
    Route::resource('clientes', ClienteController::class)->except(['create', 'edit'])->middleware('permission:modulo clientes');

    // 🛡️ RECURSOS DE SEGURIDAD (Spatie)
    // Los roles son un catálogo compartido por todas las empresas: solo la plataforma los administra.
    Route::resource('roles', RolController::class)->middleware(['permission:modulo roles', 'role:'.User::ROL_PLATAFORMA]);

    // 👥 GESTIÓN DE USUARIOS Y PERSONAL
    Route::resource('usuarios', UserController::class)->except(['show'])->middleware('permission:modulo usuarios');
    Route::get('/actividades', [ActividadController::class, 'index'])
        ->name('actividades.index')
        ->middleware('permission:modulo usuarios');

    // 👤 PERFIL DE USUARIO LOGUEADO
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // comprobantes de pago (La ruta real está dentro del middleware de ventas)
    // Route::get('/ventas/{id}/ticket', [VentaController::class, 'ticket'])->name('ventas.ticket');
});

// Rutas de autenticación nativas
require __DIR__.'/auth.php';
