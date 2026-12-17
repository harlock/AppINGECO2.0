<?php

namespace Tests\Feature;

use App\Models\Articulo;
use App\Models\AutoresCorrespondencia;
use App\Models\ComprobantePago;
use App\Models\Mesa;
use App\Models\PeriodoArticulo;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OperationalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipt_workflow_keeps_state_and_queues_delivery_independently(): void
    {
        Storage::fake('local');
        $author = $this->account(UserRole::AUTHOR);
        $mesa = Mesa::create(['descripcion' => 'Sistemas']);
        $leader = $this->account(UserRole::LEADER, $mesa);
        $reviewer = $this->account(UserRole::REVIEWER, $mesa);
        $firstReviewer = $this->account(UserRole::REVIEWER, $mesa);
        $accountant = $this->account(UserRole::ACCOUNTANT);
        $admin = $this->account(UserRole::ADMIN);

        $this->actingAs($author)->post(route('enviar_articulo.store'), $this->submission($author, $mesa))
            ->assertSessionHasErrors('periodo');
        $this->assertDatabaseCount('articulos', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $today = now(config('app.operational_timezone'))->toDateString();
        $period = PeriodoArticulo::create(['fecha_inicio' => $today, 'fecha_fin' => $today]);
        $this->get(route('enviar_articulo.create'))->assertOk()->assertSee('Registrar artículo')->assertSee('Navegación de Autor');
        $this->post(route('enviar_articulo.store'), $this->submission($author, $mesa))
            ->assertSessionHasNoErrors()->assertRedirect(route('show.art'));
        $article = Articulo::sole();
        $this->get(route('art.downloadAiDeclaration', $article))->assertOk();
        $extra = DB::table('article_similarity_files')->sole();
        Storage::disk('local')->assertExists($extra->path);
        $this->get(route('art.downloadExtraSimilarity', [$article, $extra->id]))->assertOk();
        $this->assertEquals($period->id_periodo, $article->id_periodo);
        Storage::disk('local')->assertExists($article->archivo);
        $this->assertDatabaseHas('jobs', ['queue' => 'ingeco-mail']);

        $duplicate = $this->pdf();
        $this->put(route('enviar_articulo.updateFiles', $article), ['antiplagio' => [$duplicate, $duplicate]])
            ->assertSessionHasErrors('antiplagio');
        $this->get(route('actualizar_archivos'))->assertOk()->assertSee('Cargar declaratoria de IA');
        $this->put(route('enviar_articulo.updateFiles', $article), [
            'antiplagio' => [$this->pdf(), $this->pdf(), $this->pdf()],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('article_similarity_files', 2);

        $this->actingAs($leader)->get(route('lideres.index'))->assertOk()->assertSee($article->titulo);
        $this->post(route('lideres.store'), ['id_articulo' => $article->id_articulo, 'id' => $firstReviewer->id])
            ->assertRedirect(route('lideres.index'));
        $assignment = $article->reviewAssignments()->sole();
        $this->put(route('lideres.reassign', $assignment->id), [
            'reviewer' => $reviewer->id, 'previous_reviewer' => $firstReviewer->id, 'reason' => 'Prueba de reasignación.',
        ])->assertRedirect();
        $this->assertEquals(4, $article->fresh()->estado);
        $this->assertDatabaseHas('reviewer_reassignments', ['article_id' => $article->id_articulo,
            'previous_reviewer_id' => $firstReviewer->id, 'new_reviewer_id' => $reviewer->id]);
        $this->get(route('home', ['titulo' => $article->titulo]))->assertOk()->assertSee($reviewer->name);
        $this->actingAs($firstReviewer)->get(route('list.art'))->assertOk()->assertDontSee($article->titulo);
        $this->assertTrue((bool) $article->fresh()->archivos_bloqueados);
        $this->actingAs($author)->put(route('enviar_articulo.updateFiles', $article), [
            'articulo' => $this->submission($author, $mesa)['archivo'],
        ])->assertConflict();
        $this->assertSame($article->archivo, $article->fresh()->archivo);
        DB::table('user_roles')->insert(['user_id' => $reviewer->id, 'role' => UserRole::ADMIN]);
        $this->actingAs($reviewer->fresh())->withSession(['active_role.' . $reviewer->id => UserRole::ADMIN])
            ->get('/home')->assertOk()->assertSee('Mis evaluaciones pendientes')->assertSee($article->titulo);
        $this->post(route('roles.active'), ['role' => UserRole::REVIEWER, 'open_reviews' => 1])
            ->assertRedirect(route('list.art'));
        $this->actingAs($reviewer)->get(route('list.art'))->assertOk()->assertSee($article->titulo);
        $this->get(route('art.download', $article))->assertOk();
        $this->assertEquals(3, $article->fresh()->estado);
        $this->put(route('evaluar_art.update', $article), ['estado' => 1, 'archivo_evaluacion' => $this->pdf()])
            ->assertSessionHasErrors('carta_aceptacion');
        $this->put(route('evaluar_art.update', $article), ['estado' => 2, 'archivo_evaluacion' => $this->pdf()])
            ->assertSessionHasErrors('carta_rechazo');

        $this->put(route('evaluar_art.update', $article), ['estado' => 5, 'archivo_evaluacion' => $this->pdf()])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('list.art'))->assertOk()->assertSee('En espera de la versión corregida');
        $this->get(route('list.art', ['estado' => 'pendientes']))->assertOk()->assertDontSee($article->titulo);
        $original = $article->fresh()->archivo;
        $previousJobs = DB::table('jobs')->count();
        $this->actingAs($author)->post(route('art.submitRevision', $article), [
            'revision' => $this->submission($author, $mesa)['archivo'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($original, $article->fresh()->archivo);
        $this->assertEquals(4, $article->fresh()->estado);
        $this->assertDatabaseCount('jobs', $previousJobs + 1);
        $this->actingAs($reviewer)->get(route('list.art'))->assertOk()->assertSee('Descargar versión corregida');
        $this->get(route('art.downloadRevision', $article))->assertOk();
        $this->put(route('evaluar_art.update', $article), ['estado' => 1, 'archivo_evaluacion' => $this->pdf(), 'carta_aceptacion' => $this->pdf()])
            ->assertRedirect();
        $this->put(route('evaluar_art.update', $article), ['estado' => 2, 'archivo_evaluacion' => $this->pdf(), 'carta_rechazo' => $this->pdf()])->assertConflict();

        $this->get(route('list.art', ['estado' => 'todos']))->assertOk()->assertSee('Descargar evaluación (PDF)')
            ->assertSee('Revisión pendiente de la carta de cesión de derechos.')
            ->assertSee('El autor aún debe cargar la carta.');
        (new \App\Mail\ArticulosAceptadosEmail($article->titulo, $article->revista, $article->modalidad))
            ->assertSeeInHtml('Pendiente: revisión de la carta de cesión de derechos.');
        $this->actingAs($leader)->get('/home')->assertOk()->assertSee('revisión de carta de derechos pendiente');
        $this->get(route('vista.artic.rev'))->assertOk()->assertSee($article->titulo);
        $this->actingAs($author)->get(route('show.art'))->assertOk()->assertSee('Debes cargar la carta de cesión de derechos');
        $this->post(route('archivos_derechos.store'), [
            'id_articulo' => $article->id_articulo, 'archivo_derecho' => $this->pdf(),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($reviewer)->get(route('list.art'))->assertOk()->assertSee('Revisar carta de derechos')->assertSee('La carta ya está disponible.');
        $this->put(route('art.updateArchivoDerecho', $article), ['estado' => 1])->assertRedirect();

        $payload = [
            'id_articulo' => $article->id_articulo,
            'referencia' => 'PAGO-2026',
            'factura' => '0',
        ];
        $sendPayment = fn () => $this->post(route('comprobantes.store'), $payload + [
            'comprobante' => $this->pdf(),
        ]);
        $this->actingAs($author)->get(route('show.art'))->assertOk()->assertSee('Debes enviar tu comprobante de pago');
        $sendPayment()->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('show.art'))->assertOk()->assertSee('Pago pendiente de autorización');
        $payment = ComprobantePago::sole();
        $this->assertSame(ComprobantePago::PENDING, $payment->estadoActual());
        $sendPayment()->assertSessionHasErrors('comprobante');

        $this->actingAs($accountant)->get(route('contadores.index'))->assertOk()->assertSee($payment->referencia);
        $this->post(route('regresar-pago', $article), ['observacion' => 'Corrige la referencia.', 'revision' => $payment->revisionToken()])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(ComprobantePago::RETURNED, $payment->fresh()->estadoActual());
        $this->actingAs($author)->get(route('show.art'))->assertOk()->assertSee('Debes corregir tu comprobante de pago')->assertSee('Corrige la referencia.');
        $sendPayment()->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('comprobante_pagos', 1);

        $this->actingAs($accountant)->post(route('validar-pago', $article), ['revision' => $payment->revisionToken()])
            ->assertSessionHasErrors('pago');
        $payment->refresh();
        $this->post(route('validar-pago', $article), ['revision' => $payment->revisionToken()])
            ->assertSessionHasNoErrors()->assertRedirect();
        $mailCount = DB::table('jobs')->count();
        $this->post(route('validar-pago', $article), ['revision' => $payment->revisionToken()])->assertRedirect();
        $this->assertDatabaseCount('jobs', $mailCount);

        $this->actingAs($author)->get(route('show.art'))->assertOk()->assertSee('Expediente completo · Pago autorizado')->assertSee('Solicitar factura');
        $this->post(route('facturas.solicitar', $article), ['constancia_fiscal' => $this->pdf()])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($payment->fresh()->factura);
        $this->assertSame(ComprobantePago::APPROVED, $payment->fresh()->estadoActual());
        $this->assertSame($payment->comprobante, $payment->fresh()->comprobante);
        $this->actingAs($accountant);
        $this->get(route('contadores.index', 1))->assertOk()->assertSee(route('facturas.update', $payment));
        $this->put(route('facturas.update', $payment), [
            'primera_factura' => UploadedFile::fake()->createWithContent('factura.xml', '<?xml version="1.0"?><factura/>'),
            'segunda_factura' => $this->pdf(),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($author)->get(route('show.art'))->assertOk()->assertSee('Factura PDF');
        $this->get(route('contadores.downloadFactura1', $article))->assertOk();
        $this->get(route('contadores.downloadConstancia', $article))->assertForbidden();
        $sendPayment()->assertSessionHasErrors('comprobante');
        $this->assertSame(ComprobantePago::APPROVED, $payment->fresh()->estadoActual());

        $another = $this->account(UserRole::AUTHOR);
        $this->actingAs($another)->get(route('art.download', $article))->assertForbidden();
        $this->get(route('contadores.downloadFactura2', $article))->assertForbidden();
        $this->actingAs($admin)->get(route('home', ['mesa' => $mesa->id_mesa, 'periodo' => $period->id_periodo]))
            ->assertOk()->assertSee($article->titulo);
        $this->get(route('home', ['titulo' => $article->titulo]))->assertOk()
            ->assertSee($article->titulo)->assertSee('Expediente completo. Pago autorizado.');
        $this->get(route('home', ['titulo' => 'Título que no coincide']))->assertOk()->assertDontSee($article->titulo);
        $this->get(route('home', ['periodo' => 'sin-periodo']))->assertOk()->assertDontSee($article->titulo);
        $this->get(route('art.admin'))->assertOk()->assertSee($article->titulo)
            ->assertSee('Archivos descargables')->assertSee('Dictamen de evaluación')->assertSee('Declaratoria de IA');
        $this->get(route('periodos.create'))->assertOk()->assertSee('Periodos de recepción')->assertSee('Abierto');
        $this->get(route('periodos.edit', $period))->assertOk()->assertSee('Guardar cambios');
        $this->get(route('received-works.excel', ['mesa' => $mesa->id_mesa, 'periodo' => $period->id_periodo]))
            ->assertOk()->assertDownload('trabajos-recibidos.xlsx');
        $this->actingAs($author)->get(route('received-works.excel'))->assertRedirect('/home');
        $this->artisan('expedientes:conciliar')->assertSuccessful();
    }

    public function test_mail_failure_leaves_payment_valid_and_job_can_be_retried(): void
    {
        Storage::fake('public')->put('comprobante.pdf', 'Comprobante histórico');
        $author = $this->account(UserRole::AUTHOR);
        $accountant = $this->account(UserRole::ACCOUNTANT);
        $contact = AutoresCorrespondencia::create([
            'nom_autor' => 'Ana', 'ap_autor' => 'Ruiz', 'am_autor' => 'López',
            'correo' => $author->email, 'tel' => '5512345678',
        ]);
        $article = Articulo::create([
            'titulo' => 'Dictamen de prueba', 'revista' => 'CAPÍTULO', 'modalidad' => 'Virtual',
            'id_user' => $author->id, 'id_autor' => $contact->id_autor, 'estado' => 1,
            'archivo' => 'articulo.docx', 'archivo_plagio' => 'similitud.pdf', 'carta_aceptacion' => '',
        ]);
        $payment = ComprobantePago::create([
            'id_articulo' => $article->id_articulo, 'id_user' => $author->id, 'estado_pago' => 2,
            'comprobante' => 'comprobante.pdf', 'referencia' => '123',
        ]);
        $this->actingAs($accountant)->post(route('validar-pago', $article), ['revision' => $payment->revisionToken()])->assertSessionHasNoErrors();

        config(['mail.mailers.array.transport' => 'transporte-inexistente']);
        app('mail.manager')->purge('array');
        $worker = ['connection' => 'database', '--queue' => 'ingeco-mail', '--once' => true, '--tries' => 1];
        $this->artisan('queue:work', $worker)->assertSuccessful();
        $this->assertSame(ComprobantePago::APPROVED, $payment->fresh()->estadoActual());
        $failed = DB::table('failed_jobs')->where('queue', 'ingeco-mail')->sole();

        config(['mail.mailers.array.transport' => 'array']);
        app('mail.manager')->purge('array');
        $this->artisan('queue:retry', ['id' => [$failed->uuid]])->assertSuccessful();
        $this->artisan('queue:work', $worker)->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    private function account(int $role, ?Mesa $mesa = null): User
    {
        $user = User::factory()->create(['ap_paterno' => 'Ruiz', 'ap_materno' => 'López']);
        DB::table('user_roles')->insert(['user_id' => $user->id, 'role' => $role, 'mesa_id' => $mesa?->id_mesa]);

        return $user;
    }

    private function submission(User $who, Mesa $mesa): array
    {
        return [
            'revista' => 'CAPÍTULO', 'modalidad' => 'Virtual', 'titulo' => 'Congreso de prueba',
            'id_mesa' => $mesa->id_mesa, 'nom_autor' => 'Ana', 'ap_autor' => 'Ruiz', 'am_autor' => 'López',
            'correo' => $who->email, 'tel' => '5512345678',
            'archivo' => UploadedFile::fake()->create('articulo.docx', 12, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            'archivo_plagio' => [$this->pdf(), $this->pdf()],
            'declaratoria_ia' => $this->pdf(),
        ];
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('documento.pdf', '%PDF-1.4' . PHP_EOL . bin2hex(random_bytes(8)));
    }
}
