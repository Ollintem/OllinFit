<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\RoleController; // Controlador de Roles
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\CashRegisterController;
use App\Http\Controllers\DashboardController;


// Ruta principal: redirige directamente al inicio de sesión
Route::get('/', function () {
    return view('auth.login');
});

// Todas las rutas del sistema se agrupan bajo autenticación y verificación de usuario activo
Route::middleware(['auth', 'active'])->group(function () {

    // Dashboard principal con métricas dinámicas
    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('permission:ver_dashboard')->name('dashboard');

    // Perfil del usuario: cada usuario edita el propio (sin permiso de módulo)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Integraciones (correo, WhatsApp): solo Administrador
    Route::middleware('role:Administrador')->group(function () {
        Route::get('/integraciones', [\App\Http\Controllers\IntegracionesController::class, 'index'])->name('integraciones.index');
        Route::put('/integraciones/correo', [\App\Http\Controllers\IntegracionesController::class, 'guardarCorreo'])->name('integraciones.correo');
        Route::post('/integraciones/correo/prueba', [\App\Http\Controllers\IntegracionesController::class, 'probarCorreo'])->name('integraciones.correo.prueba');
        Route::get('/integraciones/whatsapp/estado', [\App\Http\Controllers\IntegracionesController::class, 'estadoWhatsapp'])->name('integraciones.whatsapp.estado');
        Route::put('/integraciones/whatsapp', [\App\Http\Controllers\IntegracionesController::class, 'activarWhatsapp'])->name('integraciones.whatsapp');
        Route::post('/integraciones/whatsapp/prueba', [\App\Http\Controllers\IntegracionesController::class, 'probarWhatsapp'])->name('integraciones.whatsapp.prueba');
        Route::post('/integraciones/whatsapp/desvincular', [\App\Http\Controllers\IntegracionesController::class, 'desvincularWhatsapp'])->name('integraciones.whatsapp.desvincular');
    });

    // MÓDULOS CON PROTECCIÓN GRANULAR (RBAC)
    // =========================================================

    // MÓDULO: EMPLEADOS (Alias: usuarios)
    // Listado (mostrar)
    Route::get('empleados', [EmployeeController::class, 'index'])
        ->name('empleados.index')
        ->middleware('permission:ver_empleados');

    // Alta (alta)
    Route::get('empleados/create', [EmployeeController::class, 'create'])
        ->name('empleados.create')
        ->middleware('permission:crear_empleados');

    Route::post('empleados', [EmployeeController::class, 'store'])
        ->name('empleados.store')
        ->middleware('permission:crear_empleados');

    // Edición (editar)
    Route::get('empleados/{empleado}/edit', [EmployeeController::class, 'edit'])
        ->name('empleados.edit')
        ->middleware('permission:editar_empleados');

    Route::put('empleados/{empleado}', [EmployeeController::class, 'update'])
        ->name('empleados.update')
        ->middleware('permission:editar_empleados');

    // Eliminación (eliminar)
    Route::delete('empleados/{empleado}', [EmployeeController::class, 'destroy'])
        ->name('empleados.destroy')
        ->middleware('permission:eliminar_empleados');


    // ========================================================================
    // MÓDULO: ROLES Y PERMISOS
    // Acceso restringido al rol Administrador con el permiso 'gestionar_roles'.
    // ========================================================================
    Route::middleware(['permission:gestionar_roles', 'role:Administrador'])->group(function () {
        // Alta (crear y guardar)
        Route::get('roles/create', [RoleController::class, 'create'])->name('roles.create');
        Route::post('roles', [RoleController::class, 'store'])->name('roles.store');

        // Edición y Actualización
        Route::get('roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
        Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');

        // Eliminación
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
    });


    // =========================================================
    // MÓDULO: PLANES Y MEMBRESÍAS
    // =========================================================

    // MÓDULO: PLANES Y MEMBRESÍAS
    Route::get('planes', [PlanController::class, 'index'])->name('planes.index')->middleware('permission:ver_planes');
    Route::get('planes/create', [PlanController::class, 'create'])->name('planes.create')->middleware('permission:crear_planes');
    Route::post('planes', [PlanController::class, 'store'])->name('planes.store')->middleware('permission:crear_planes');
    Route::get('planes/{plan}/edit', [PlanController::class, 'edit'])->name('planes.edit')->middleware('permission:editar_planes');
    Route::put('planes/{plan}', [PlanController::class, 'update'])->name('planes.update')->middleware('permission:editar_planes');
    Route::delete('planes/{plan}', [PlanController::class, 'destroy'])->name('planes.destroy')->middleware('permission:eliminar_planes');


   // =========================================================
    // RUTAS PROTEGIDAS POR CAJA ABIERTA (requieren una caja abierta)
    // =========================================================
    Route::middleware([\App\Http\Middleware\CheckCashRegisterOpen::class])->group(function () {

        // 1. Registro de nuevos socios (rutas estáticas declaradas primero)
        Route::get('socios/create', [MemberController::class, 'create'])->name('socios.create')->middleware('permission:crear_socios');
        Route::post('socios', [MemberController::class, 'store'])->name('socios.store')->middleware(['permission:crear_socios', 'throttle:30,1']);

        // 2. Renovaciones de Membresías
        Route::post('socios/{id}/renovar', [MemberController::class, 'renovarMensualidad'])->name('socios.renovar')->middleware(['permission:renovar_socios', 'throttle:30,1']);

        // 3. Punto de venta y tienda (ingresos adicionales)
        Route::get('punto-de-venta', [SaleController::class, 'index'])->name('sales.index')->middleware('permission:usar_pos');
        Route::post('punto-de-venta', [SaleController::class, 'store'])->name('sales.store')->middleware(['permission:usar_pos', 'throttle:30,1']);

       // 4. Gastos y compras (salidas de efectivo)
        Route::get('gastos', [App\Http\Controllers\ExpenseController::class, 'index'])->name('gastos.index')->middleware('permission:ver_gastos');
        Route::get('gastos/create', [App\Http\Controllers\ExpenseController::class, 'create'])->name('gastos.create')->middleware('permission:crear_gastos');
        Route::post('gastos', [App\Http\Controllers\ExpenseController::class, 'store'])->name('gastos.store')->middleware(['permission:crear_gastos', 'throttle:30,1']);
        // Rutas de edición, actualización y eliminación
        Route::get('gastos/{gasto}/edit', [App\Http\Controllers\ExpenseController::class, 'edit'])->name('gastos.edit')->middleware('permission:editar_gastos');
        Route::put('gastos/{gasto}', [App\Http\Controllers\ExpenseController::class, 'update'])->name('gastos.update')->middleware('permission:editar_gastos');
        Route::delete('gastos/{id}', [App\Http\Controllers\ExpenseController::class, 'destroy'])->name('gastos.destroy')->middleware('permission:eliminar_gastos');
    });

    // =========================================================
    // MÓDULO: SOCIOS (rutas que no generan cobro)
    // =========================================================
    Route::get('socios', [MemberController::class, 'index'])->name('socios.index')->middleware('permission:ver_socios');
    Route::get('socios/{id}/datos-renovacion', [MemberController::class, 'obtenerDatosRenovacion'])->middleware('permission:renovar_socios');

    // Rutas dinámicas (con parámetros)
    Route::get('socios/{member}/edit', [MemberController::class, 'edit'])->name('socios.edit')->middleware('permission:editar_socios');
    Route::put('socios/{member}', [MemberController::class, 'update'])->name('socios.update')->middleware('permission:editar_socios');
    Route::delete('socios/{member}', [MemberController::class, 'destroy'])->name('socios.destroy')->middleware('permission:eliminar_socios');
    Route::get('socios/{member}/ticket/{payment}', [MemberController::class, 'ticket'])->name('socios.ticket')->middleware('permission:ver_socios');
    Route::get('socios/{member}/gafete', [MemberController::class, 'gafete'])->name('socios.gafete')->middleware('permission:ver_socios');
    Route::post('socios/{member}/enviar-gafete', [MemberController::class, 'enviarGafeteWhatsapp'])->name('socios.enviar-gafete')->middleware(['permission:ver_socios', 'throttle:20,1']);
    Route::post('socios/{member}/regenerar-qr', [MemberController::class, 'regenerarQr'])->name('socios.regenerar-qr')->middleware(['permission:editar_socios', 'throttle:20,1']);
    Route::get('socios/{member}/pagos', [MemberController::class, 'payments'])->name('socios.pagos')->middleware('permission:ver_socios');
    Route::get('socios/{member}/accesos', [MemberController::class, 'accesses'])->name('socios.accesos')->middleware('permission:ver_socios');

    // Nota: esta ruta es un comodín ({member}).
    // Debe declararse siempre al final para no interferir con las rutas anteriores.
    Route::get('socios/{member}', [MemberController::class, 'show'])->name('socios.show')->middleware('permission:ver_socios');

    // MÓDULO: CONTROL DE ACCESO
    Route::get('/acceso', [App\Http\Controllers\AccessController::class, 'index'])->name('acceso.index')->middleware('permission:ver_acceso');
    Route::post('/acceso/escanear', [App\Http\Controllers\AccessController::class, 'scan'])->name('acceso.scan')->middleware(['permission:operar_acceso', 'throttle:60,1']);
    Route::post('/acceso/liberar/{member}', [App\Http\Controllers\AccessController::class, 'release'])->name('acceso.release')->middleware(['permission:operar_acceso', 'throttle:60,1']);



    // =========================================================
    // MÓDULO: PUNTO DE VENTA (INVENTARIO DE PRODUCTOS)
    // =========================================================
    Route::get('productos', [ProductController::class, 'index'])->name('productos.index')->middleware('permission:ver_productos');
    Route::get('productos/create', [ProductController::class, 'create'])->name('productos.create')->middleware('permission:crear_productos');
    Route::post('productos', [ProductController::class, 'store'])->name('productos.store')->middleware('permission:crear_productos');
    Route::get('productos/{product}/edit', [ProductController::class, 'edit'])->name('productos.edit')->middleware('permission:editar_productos');
    Route::put('productos/{product}', [ProductController::class, 'update'])->name('productos.update')->middleware('permission:editar_productos');
    Route::delete('productos/{product}', [ProductController::class, 'destroy'])->name('productos.destroy')->middleware('permission:eliminar_productos');

   // =========================================================
    // MÓDULO: PROVEEDORES
    // =========================================================
    Route::get('proveedores', [App\Http\Controllers\SupplierController::class, 'index'])->name('proveedores.index')->middleware('permission:ver_proveedores');
    Route::post('proveedores', [App\Http\Controllers\SupplierController::class, 'store'])->name('proveedores.store')->middleware('permission:crear_proveedores');
    Route::put('proveedores/{proveedor}', [App\Http\Controllers\SupplierController::class, 'update'])->name('proveedores.update')->middleware('permission:editar_proveedores');
    Route::delete('proveedores/{proveedor}', [App\Http\Controllers\SupplierController::class, 'destroy'])->name('proveedores.destroy')->middleware('permission:eliminar_proveedores');


    // =========================================================
    // MÓDULO: PUNTO DE VENTA (VENTAS / CAJA)
    // =========================================================
    Route::get('punto-de-venta/{sale}/ticket', [SaleController::class, 'ticket'])->name('sales.ticket')->middleware('permission:usar_pos');

    // MÓDULO: REPORTES
    Route::get('/reportes', [ReportController::class, 'index'])->name('reports.index')->middleware('permission:ver_reportes');
    Route::get('/reportes/exportar', [ReportController::class, 'exportarPdf'])->name('reports.export')->middleware('permission:exportar_reportes');

    // MÓDULO: CAJA
    Route::get('/flujo-de-caja', [CashRegisterController::class, 'index'])->name('caja.index')->middleware('permission:ver_caja');
    Route::post('/flujo-de-caja/abrir', [CashRegisterController::class, 'open'])->name('caja.open')->middleware(['permission:operar_caja', 'throttle:30,1']);
    Route::post('/flujo-de-caja/cerrar', [CashRegisterController::class, 'close'])->name('caja.close')->middleware(['permission:operar_caja', 'throttle:30,1']);
    Route::get('/flujo-de-caja/historial', [CashRegisterController::class, 'historial'])->name('caja.historial')->middleware('permission:ver_caja');

    // Ruta para generar el modal dinámico
    Route::get('punto-de-venta/{sale}/datos-ticket', [SaleController::class, 'getTicketData'])->name('sales.ticket.data')->middleware('permission:usar_pos');
    Route::get('ventas/historial', [SaleController::class, 'history'])->name('sales.history')->middleware('permission:ver_historial_ventas');

});

require __DIR__ . '/auth.php';