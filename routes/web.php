<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\MesaController;
use App\Http\Controllers\ResourceDocumentsController;
use App\Http\Controllers\ActiveRoleController;
use App\Http\Controllers\ArticleWithdrawalController;
use App\Http\Controllers\ArticuloController;
use App\Http\Controllers\lideresController;
use App\Http\Controllers\UsuariosController;
use App\Http\Controllers\RevisoresController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ExcelController;
use App\Http\Controllers\ComprobantePagoController;
use App\Http\Controllers\PeriodoArticuloController;
use App\Http\Controllers\ContadoresController;
use App\Http\Controllers\ArchivosDerechosController;
/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});

Auth::routes(['verify' => true]);

Route::get('/home', [HomeController::class, 'index'])->name('home');
Route::get('/home', [HomeController::class, 'index'])->middleware(['auth', 'verified'])->name('home');

Route::middleware(['auth:sanctum', 'verified'])->group(function () {
    Route::get('documentos', [ResourceDocumentsController::class, 'index'])->name('resource-documents.index');
    Route::get('documentos/{document}/descargar', [ResourceDocumentsController::class, 'download'])
        ->whereNumber('document')->name('resource-documents.download');
    Route::get('articulos-retirados', [ArticleWithdrawalController::class, 'archive'])->name('withdrawals.archive');
    Route::post('/perfil/activo', ActiveRoleController::class)->name('roles.active');
    Route::get('trabajos-recibidos/excel', [HomeController::class, 'exportReceivedWorks'])
        ->middleware('TypeAcces')->name('received-works.excel');
    Route::get('homeUsers', [HomeController::class, 'actualizaTabla'])->middleware('TypeAcces')->name('home.users');
    Route::post('descargar-excel', [ExcelController::class, 'descargarExcel'])->name('descargar.excel');


    //RUTAS DE SUPER-ADMIN
    Route::middleware(['TypeAcces'])->group(function () {

        Route::post('documentos', [ResourceDocumentsController::class, 'store'])->name('resource-documents.store');
        Route::put('documentos/{document}', [ResourceDocumentsController::class, 'update'])
            ->whereNumber('document')->name('resource-documents.update');
        Route::get('catalogos-registro', [\App\Http\Controllers\SubmissionCatalogController::class, 'index'])->name('submission.catalog.index');
        Route::post('catalogos-registro', [\App\Http\Controllers\SubmissionCatalogController::class, 'store'])->name('submission.catalog.store');
        Route::put('catalogos-registro/{type}/{id}', [\App\Http\Controllers\SubmissionCatalogController::class, 'update'])
            ->whereIn('type', ['area', 'revista', 'modalidad'])->whereNumber('id')->name('submission.catalog.update');
        Route::get('retiros', [ArticleWithdrawalController::class, 'index'])->name('withdrawals.index');
        Route::put('retiros/{withdrawal}', [ArticleWithdrawalController::class, 'update'])->name('withdrawals.update');
        Route::resource("usuarios", UsuariosController::class);
        Route::get('revisores', [RevisoresController::class, 'index'])->name('list.revisores');
        Route::resource('mesas', MesaController::class);
        Route::get('articulos/{article}/reabrir', [\App\Http\Controllers\ArticleReopeningController::class, 'edit'])->name('article.reopen.edit');
        Route::put('articulos/{article}/reabrir', [\App\Http\Controllers\ArticleReopeningController::class, 'update'])->name('article.reopen.update');
        Route::get('artAdministrador', [ArticuloController::class, 'articAdministrador'])->name('art.admin');

        Route::get('periodos/create', [PeriodoArticuloController::class, 'create'])->name('periodos.create');
        Route::post('periodos', [PeriodoArticuloController::class, 'store'])->name('periodos.store');
        Route::delete('periodos/{id}', [PeriodoArticuloController::class, 'destroy'])->name('periodos.destroy');
        Route::get('periodos/{id}/edit', [PeriodoArticuloController::class, 'edit'])->name('periodos.edit');
        Route::put('periodos/{id}', [PeriodoArticuloController::class, 'update'])->name('periodos.update');
    });

    //RUTAS DE LIDER DE MESA
    Route::middleware(['MesaAcces'])->group(function () {

        Route::get('lideresArticulos', [lideresController::class, 'vistaArtRev'])->name('vista.artic.rev');
        Route::resource("lideres", lideresController::class)->only(['index', 'store']);
        Route::put('lideres/asignaciones/{id}', [lideresController::class, 'reassign'])->whereNumber('id')->name('lideres.reassign');
        Route::delete('lideres/{id}/delete', [lideresController::class, 'eliminarRevArtic'])->name('rev.artic.delete');
    });

    //RUTAS DE REVISOR
    Route::middleware(['UserAcces'])->group(function () {

        Route::get('evaluar_art', [ArticuloController::class, 'index'])->name('list.art');
        Route::resource('evaluar_art', ArticuloController::class)->only("update");
    });

    //RUTAS DE AUTOR
    Route::middleware(['AutorAcces'])->group(function () {

        Route::resource("enviar_articulo", ArticuloController::class)->only('store');
        Route::get('articulosShow', [ArticuloController::class, 'showArticulos'])->name('show.art');

        Route::middleware(['auth', 'check.periodo.activo'])->group(function () {
            Route::get('enviar_articulo/create', [ArticuloController::class, 'create'])->name('enviar_articulo.create');
        });
        Route::get('/actualizar_archivos', [ArticuloController::class, 'showUpdateFiles'])
            ->name('actualizar_archivos')
            ->middleware(['auth', 'AutorAcces']);
        Route::put('/enviar_articulo/{id_articulo}/update-files', [ArticuloController::class, 'updateFiles'])
            ->name('enviar_articulo.updateFiles')
            ->middleware(['auth', 'AutorAcces']);
    });

    //RUTAS DE CONTADOR
    Route::middleware(['ContaAcces'])->group(function () {

        Route::post('/validar-pago/{id_articulo}', [ContadoresController::class, 'validarPago'])->name('validar-pago');
        Route::get('contadores/index/{estado_pago?}', [ContadoresController::class, 'index'])->name('contadores.index');
    });

    //DESCARGAS DE ARTÍCULOS
    Route::get('download_zip', [ArticuloController::class, 'download_zip']);

    // Descargar archivos usando el ID del artículo, no el título.
    Route::get('/articulos/download/{id_articulo}', [ArticuloController::class, 'download'])
        ->whereNumber('id_articulo')
        ->name('art.download');
    Route::get('/articulos/downloadPlagio/{id_articulo}', [ArticuloController::class, 'downloadPlagio'])
        ->whereNumber('id_articulo')
        ->name('art.downloadPlagio');
    Route::get('/articulos/{article}/similitud/{report}', [ArticuloController::class, 'downloadExtraSimilarity'])
        ->whereNumber(['article', 'report'])->name('art.downloadExtraSimilarity');
    Route::get('/articulos/{id_articulo}/declaratoria-ia', [ArticuloController::class, 'downloadAiDeclaration'])
        ->whereNumber('id_articulo')->name('art.downloadAiDeclaration');
    Route::get('/articulos/{id_articulo}/carta-rechazo', [ArticuloController::class, 'downloadRejectionLetter'])->name('art.downloadRejectionLetter');
    Route::get('/articulos/{id_articulo}/version-corregida', [ArticuloController::class, 'downloadRevision'])->name('art.downloadRevision');
    Route::post('/articulos/{id_articulo}/version-corregida', [ArticuloController::class, 'submitRevision'])
        ->middleware('AutorAcces')->name('art.submitRevision');
    Route::get('/articulos/downloadCarta/{id_articulo}', [ArticuloController::class, 'downloadCarta'])
        ->whereNumber('id_articulo')
        ->name('art.downloadCarta');
    Route::get('/articulos/downloadEvaluacion/{id_articulo}', [ArticuloController::class, 'downloadEvaluacion'])
        ->whereNumber('id_articulo')
        ->name('art.downloadEvaluacion');
    Route::get('/contadores/downloadComprobante/{id_articulo}', [ContadoresController::class, 'downloadComprobante'])->name('contadores.downloadComprobante');
    Route::get('/contadores/downloadConstancia/{id_articulo}', [ContadoresController::class, 'downloadConstancia'])->name('contadores.downloadConstancia');
    Route::get('/contadores/downloadFactura1/{id_articulo}', [ContadoresController::class, 'downloadFactura1'])->name('contadores.downloadFactura1');
    Route::get('/contadores/downloadFactura2/{id_articulo}', [ContadoresController::class, 'downloadFactura2'])->name('contadores.downloadFactura2');

    //RUTAS PERFIL
    Route::get('/profileShow', [UsuariosController::class, 'show'])->name('show.profile');
    Route::get('/profileEdit', [UsuariosController::class, 'edit']);
    Route::get('/profileSaveEdit', [UsuariosController::class, 'profileEditSave']);
    //editar
    Route::put('/revisor/{id}', [UsuariosController::class, 'deleteRevisor'])->name('registro.revisor');


    //RUTAS ARTICULOS
    Route::post('articulos/{article}/retiro', [ArticleWithdrawalController::class, 'store'])->middleware('AutorAcces')->name('withdrawals.store');

    //COMPROBANTES DE PAGO
    Route::resource('comprobantes_pagos', ComprobantePagoController::class)->only('store')->middleware('AutorAcces');
    Route::post('/comprobantes/store', [ComprobantePagoController::class, 'store'])->middleware('AutorAcces')->name('comprobantes.store');
    Route::post('/regresar-pago/{id_articulo}', [ContadoresController::class, 'regresarPago'])->middleware('ContaAcces')->name('regresar-pago');
    Route::post('/articulos/{article}/solicitar-factura', [ComprobantePagoController::class, 'requestInvoice'])
        ->whereNumber('article')->middleware('AutorAcces')->name('facturas.solicitar');
    Route::put('/facturas/{id_comprobante}', [ComprobantePagoController::class, 'updateFacturas'])->middleware('ContaAcces')->name('facturas.update');

    Route::post('/archivos-derechos', [ArchivosDerechosController::class, 'store'])->middleware('AutorAcces')->name('archivos_derechos.store');
    Route::get('/articulos/{id_articulo}/downloadArchivoDerecho', [ArticuloController::class, 'downloadArchivoDerecho'])->name('art.downloadArchivoDerecho');
    Route::put('/archivo-derecho/{id}', [ArchivosDerechosController::class, 'update'])->middleware('UserAcces')->name('art.updateArchivoDerecho');

});
