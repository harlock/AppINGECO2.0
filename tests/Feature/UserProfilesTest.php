<?php

namespace Tests\Feature;

use App\Models\Articulo;
use App\Models\AsignaRevisores;
use App\Models\AutoresCorrespondencia;
use App\Models\Mesa;
use App\Models\PeriodoArticulo;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserProfilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_adds_author_role_and_ignores_privileged_role_fields(): void
    {
        Mail::fake();
        $this->post('/register', [
            'name' => 'Ana',
            'ap_paterno' => 'Ruiz',
            'ap_materno' => 'López',
            'telefono' => '5512345678',
            'email' => 'ana@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'user_type' => UserRole::ADMIN,
        ])->assertRedirect('/home');

        $account = User::where('email', 'ana@example.test')->sole();
        $this->assertSame([UserRole::AUTHOR], $account->roles()->pluck('role')->all());
    }

    public function test_admin_assigns_and_revokes_roles_independently(): void
    {
        $admin = $this->account(UserRole::ADMIN);
        $user = $this->account(UserRole::AUTHOR);
        $mesa = Mesa::create(['descripcion' => 'Ingeniería']);
        $otherMesa = Mesa::create(['descripcion' => 'Tecnología']);

        $this->actingAs($admin)->get(route('home.users'))->assertOk()->assertSee($user->email);
        $this->put(route('usuarios.update', $user), [
            'roles' => [UserRole::AUTHOR, UserRole::LEADER],
        ])->assertSessionHasErrors('leader_mesa');
        $this->put(route('usuarios.update', $user), [
            'roles' => [UserRole::AUTHOR, UserRole::REVIEWER],
        ])->assertSessionHasErrors('reviewer_mesa');
        $this->put(route('usuarios.update', $user), [
            'roles' => [UserRole::AUTHOR, UserRole::REVIEWER, UserRole::LEADER],
            'leader_mesa' => $otherMesa->id_mesa,
            'reviewer_mesa' => $mesa->id_mesa,
        ])->assertRedirect();
        $this->post(route('usuarios.store'), [
            'usuario' => $user->id, 'mesa' => $mesa->id_mesa, 'accion' => UserRole::REVIEWER,
        ])->assertRedirect();
        $this->post(route('usuarios.store'), [
            'usuario' => $user->id, 'mesa' => $otherMesa->id_mesa, 'accion' => UserRole::LEADER,
        ])->assertRedirect();
        $this->assertSame($mesa->id_mesa, $user->fresh()->mesaForRole(UserRole::REVIEWER));
        $this->assertSame($otherMesa->id_mesa, $user->fresh()->mesaForRole(UserRole::LEADER));
        $secondLeader = $this->account(UserRole::AUTHOR);
        $this->put(route('usuarios.update', $secondLeader), [
            'roles' => [UserRole::AUTHOR, UserRole::LEADER],
            'leader_mesa' => $otherMesa->id_mesa,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($otherMesa->id_mesa, $secondLeader->fresh()->mesaForRole(UserRole::LEADER));
        $this->assertSame($otherMesa->id_mesa, $user->fresh()->mesaForRole(UserRole::LEADER));
        $this->get(route('usuarios.index'))->assertOk()
            ->assertViewHas('usuariosRegistrados', fn ($pending) => !$pending->contains('id', $user->id))
            ->assertViewHas('usuariosAsignados', fn ($assigned) => $assigned->contains('id', $user->id))
            ->assertSee($otherMesa->descripcion);
        $this->get(route('list.revisores'))->assertOk()->assertSee('Árbitros por mesa')->assertSee($mesa->descripcion);

        $this->put(route('usuarios.update', $user), [
            'roles' => [UserRole::AUTHOR, UserRole::LEADER],
        ])->assertRedirect();
        $this->assertDatabaseHas('user_role_changes', ['user_id' => $user->id, 'actor_id' => $admin->id]);
        $this->assertDatabaseMissing('user_roles', ['user_id' => $user->id, 'role' => UserRole::REVIEWER]);
        $this->actingAs($user->fresh())->withSession(['active_role.' . $user->id => UserRole::REVIEWER]);
        $this->get(route('list.art'))->assertRedirect('/home');
        $this->post(route('roles.active'), ['role' => UserRole::REVIEWER])->assertForbidden();
        $this->post(route('roles.active'), ['role' => UserRole::AUTHOR])->assertRedirect('/home');
    }

    public function test_same_account_submits_as_author_and_reviews_an_assigned_article(): void
    {
        Mail::fake();
        Storage::fake('public');
        $user = $this->account(UserRole::AUTHOR);
        $other = $this->account(UserRole::AUTHOR);
        $mesa = Mesa::create(['descripcion' => 'Ingeniería']);
        DB::table('user_roles')->insert(['user_id' => $user->id, 'role' => UserRole::REVIEWER, 'mesa_id' => $mesa->id_mesa]);

        PeriodoArticulo::create(['fecha_inicio' => now()->subDays(2)->toDateString(), 'fecha_fin' => now()->addDays(2)->toDateString()]);
        $payload = [
            'revista' => 'CAPÍTULO',
            'titulo' => 'Artículo de prueba',
            'archivo' => UploadedFile::fake()->create('articulo.docx', 12, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            'archivo_plagio' => UploadedFile::fake()->create('similitud.pdf', 12, 'application/pdf'),
            'modalidad' => 'Virtual',
            'id_mesa' => $mesa->id_mesa,
            'nom_autor' => $user->name,
            'ap_autor' => 'Ruiz',
            'am_autor' => 'López',
            'correo' => $user->email,
            'tel' => '5512345678',
        ];
        $this->actingAs($user)->post(route('enviar_articulo.store'), $payload)
            ->assertSessionHasErrors('declaratoria_ia');
        $payload['declaratoria_ia'] = UploadedFile::fake()->create('declaratoria.pdf', 10, 'application/pdf');
        $this->actingAs($user)->post(route('enviar_articulo.store'), $payload)
            ->assertSessionHasNoErrors()->assertRedirect(route('show.art'));
        $own = Articulo::where('id_user', $user->id)->sole();
        $assigned = $this->article($other, $mesa);
        $contact = AutoresCorrespondencia::create([
            'nom_autor' => $other->name,
            'ap_autor' => $other->ap_paterno,
            'am_autor' => $other->ap_materno,
            'correo' => $other->email,
            'tel' => '5512345678',
        ]);
        $assigned->update(['id_autor' => $contact->id_autor, 'revista' => 'CAPÍTULO', 'modalidad' => 'Virtual', 'estado' => 4]);
        foreach ([$own, $assigned] as $article) {
            AsignaRevisores::create(['id_articulo' => $article->id_articulo, 'id_user' => $user->id]);
        }

        $this->post(route('roles.active'), ['role' => UserRole::REVIEWER])->assertRedirect('/home');
        $this->get('/home')->assertSee('Perfil activo')->assertSee('Bandeja de revisión')
            ->assertSee('class="admin-sidebar"', false);
        $this->get(route('list.art'))->assertOk()->assertSee($assigned->titulo)->assertDontSee($own->titulo);
        $this->put(route('evaluar_art.update', $own), ['estado' => 1])->assertForbidden();
        $this->put(route('evaluar_art.update', $assigned), ['estado' => 1, 'archivo_evaluacion' => UploadedFile::fake()->create('dictamen.pdf', 10, 'application/pdf'),
            'carta_aceptacion' => UploadedFile::fake()->create('aceptacion.pdf', 10, 'application/pdf')])->assertRedirect();
        $this->assertEquals(1, $assigned->fresh()->estado);
        $this->assertEquals(0, $own->fresh()->estado);
    }

    public function test_merge_previews_then_preserves_articles_assignments_and_payments(): void
    {
        $target = $this->account(UserRole::AUTHOR);
        $source = $this->account(UserRole::REVIEWER);
        $mesa = Mesa::create(['descripcion' => 'Ingeniería']);
        $source->roles()->update(['mesa_id' => $mesa->id_mesa]);
        $article = $this->article($source, $mesa);
        $review = $this->article($this->account(UserRole::AUTHOR), $mesa, 'Otro artículo');
        AsignaRevisores::create(['id_articulo' => $review->id_articulo, 'id_user' => $source->id]);
        $payment = DB::table('comprobante_pagos')->insertGetId([
            'id_user' => $source->id, 'id_articulo' => $article->id_articulo,
            'referencia' => 'Referencia de prueba', 'comprobante' => 'archivo.pdf',
        ]);
        $parameters = ['principal' => $target->id, 'secundaria' => $source->id];

        $this->artisan('usuarios:consolidar', $parameters)->assertSuccessful();
        $this->assertNull($source->fresh()->merged_into);
        $this->artisan('usuarios:consolidar', $parameters + ['--apply' => true])->assertSuccessful();
        $this->artisan('usuarios:consolidar', $parameters + ['--apply' => true])->assertSuccessful();

        $this->assertEquals($target->id, $source->fresh()->merged_into);
        $this->assertEquals($target->id, $article->fresh()->id_user);
        $this->assertDatabaseHas('asigna_revisores', ['id_articulo' => $review->id_articulo, 'id_user' => $target->id]);
        $this->assertDatabaseHas('comprobante_pagos', ['id_comprobante' => $payment, 'id_user' => $target->id]);
        $this->assertSame($mesa->id_mesa, $target->fresh()->mesaForRole(UserRole::REVIEWER));
        $this->actingAs($source->fresh())->get('/home')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_author_requests_withdrawal_and_only_admin_can_authorize_it(): void
    {
        $author = $this->account(UserRole::AUTHOR);
        $admin = $this->account(UserRole::ADMIN);
        $article = $this->article($author, Mesa::create(['descripcion' => 'Ingeniería']));
        $this->actingAs($author)->post(route('withdrawals.store', $article), ['reason' => 'Archivo incorrecto'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals(0, $article->fresh()->estado);
        $id = DB::table('article_withdrawals')->sole()->id;
        $decision = ['decision' => 'authorized', 'decision_reason' => 'Solicitud revisada'];
        $this->put(route('withdrawals.update', $id), $decision)->assertRedirect('/home');
        $this->actingAs($admin)->get(route('withdrawals.index'))->assertOk()->assertSee('Archivo incorrecto');
        $this->put(route('withdrawals.update', $id), $decision)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals(Articulo::WITHDRAWN, $article->fresh()->estado);
        $this->assertDatabaseHas('article_withdrawals', ['id' => $id, 'admin_id' => $admin->id, 'decision' => 'authorized']);
        $this->get(route('withdrawals.archive'))->assertOk()->assertSee($article->titulo);
        $this->actingAs($author)->get(route('show.art'))->assertOk()->assertDontSee($article->titulo);
        $this->get(route('withdrawals.archive'))->assertOk()->assertSee($article->titulo);
        $this->actingAs($this->account(UserRole::AUTHOR))->get(route('withdrawals.archive'))
            ->assertOk()->assertDontSee($article->titulo);
    }

    public function test_admin_can_add_and_deactivate_submission_options(): void
    {
        $admin = $this->account(UserRole::ADMIN);
        $author = $this->account(UserRole::AUTHOR);
        $today = now(config('app.operational_timezone'))->toDateString();
        PeriodoArticulo::create(['fecha_inicio' => $today, 'fecha_fin' => $today]);
        $this->actingAs($author)->get(route('submission.catalog.index'))->assertRedirect('/home');
        $this->actingAs($admin)->get(route('submission.catalog.index'))->assertOk()->assertSee('Modalidades');
        $this->post(route('submission.catalog.store'), ['type' => 'revista', 'label' => 'Revista de prueba'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $journal = DB::table('submission_options')->where('label', 'Revista de prueba')->sole();
        $this->actingAs($author)->get(route('enviar_articulo.create'))->assertOk()->assertSee('Revista de prueba');
        $this->actingAs($admin)->put(route('submission.catalog.update', ['revista', $journal->id]), ['active' => 0])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($author)->get(route('enviar_articulo.create'))->assertOk()->assertDontSee('Revista de prueba');
    }

    public function test_unverified_accounts_cannot_receive_new_operational_roles(): void
    {
        $admin = $this->account(UserRole::ADMIN);
        $pending = $this->account(UserRole::AUTHOR);
        $pending->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($admin)->get(route('home.users', ['verificacion' => 'pendiente']))
            ->assertOk()->assertSee($pending->email)->assertSee('Correo pendiente');
        $this->put(route('usuarios.update', $pending), ['roles' => [UserRole::AUTHOR, UserRole::ACCOUNTANT]])
            ->assertSessionHasErrors('roles');
        $this->assertDatabaseMissing('user_roles', ['user_id' => $pending->id, 'role' => UserRole::ACCOUNTANT]);

        $pending->markEmailAsVerified();
        $this->put(route('usuarios.update', $pending), ['roles' => [UserRole::AUTHOR, UserRole::ACCOUNTANT]])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('user_roles', ['user_id' => $pending->id, 'role' => UserRole::ACCOUNTANT]);
    }

    public function test_admin_can_reopen_files_and_author_sees_the_reason(): void
    {
        $admin = $this->account(UserRole::ADMIN);
        $author = $this->account(UserRole::AUTHOR);
        $reviewer = $this->account(UserRole::REVIEWER);
        $article = $this->article($author, Mesa::create(['descripcion' => 'Ingeniería']));
        $article->forceFill(['estado' => 1, 'archivos_bloqueados' => true])->save();
        AsignaRevisores::create(['id_articulo' => $article->id_articulo, 'id_user' => $reviewer->id]);
        $payload = ['action' => 'files', 'reason' => 'Sustituye el archivo equivocado.'];

        $this->actingAs($author)->put(route('article.reopen.update', $article), $payload)->assertRedirect('/home');
        $this->assertEquals(1, $article->fresh()->estado);
        $this->actingAs($admin)->get(route('article.reopen.edit', $article))->assertOk();
        $this->put(route('article.reopen.update', $article), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse((bool) $article->fresh()->archivos_bloqueados);
        $this->assertDatabaseCount('asigna_revisores', 0);
        $this->actingAs($author)->get('/home')->assertOk()->assertSee($payload['reason']);
    }

    public function test_library_checks_active_profile_and_published_status(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $admin = $this->account(UserRole::ADMIN);
        $author = $this->account(UserRole::AUTHOR);
        DB::table('user_roles')->insert(['user_id' => $author->id, 'role' => UserRole::REVIEWER]);

        $this->actingAs($admin)->get(route('resource-documents.index'))->assertOk()->assertSee('Publicar documento');
        $this->post(route('resource-documents.store'), [
            'title' => 'Guía para autores',
            'document' => UploadedFile::fake()->create('guia.pdf', 10, 'application/pdf'),
            'roles' => [UserRole::AUTHOR],
        ])->assertSessionHasNoErrors()->assertRedirect(route('resource-documents.index'));
        $id = DB::table('resource_documents')->sole()->id;
        $this->actingAs($author)->get(route('resource-documents.index'))->assertOk()->assertSee('Guía para autores');
        $this->get(route('resource-documents.download', $id))->assertDownload('guia-para-autores.pdf');
        $this->post(route('roles.active'), ['role' => UserRole::REVIEWER])->assertRedirect('/home');
        $this->get(route('resource-documents.index'))->assertOk()->assertDontSee('Guía para autores');
        $this->get(route('resource-documents.download', $id))->assertNotFound();

        $this->actingAs($admin)->put(route('resource-documents.update', $id), ['active' => 0])->assertRedirect();
        $this->actingAs($author)->post(route('roles.active'), ['role' => UserRole::AUTHOR])->assertRedirect('/home');
        $this->get(route('resource-documents.download', $id))->assertNotFound();
    }

    private function account(int $role): User
    {
        $user = User::factory()->create(['ap_paterno' => 'Ruiz', 'ap_materno' => 'López']);
        DB::table('user_roles')->insert(['user_id' => $user->id, 'role' => $role]);

        return $user;
    }

    private function article(User $owner, Mesa $mesa, string $title = 'Artículo asignado'): Articulo
    {
        return Articulo::create([
            'titulo' => $title, 'id_user' => $owner->id, 'id_mesa' => $mesa->id_mesa,
            'archivo' => 'articulo.docx', 'archivo_plagio' => 'similitud.pdf', 'carta_aceptacion' => '',
        ]);
    }
}
