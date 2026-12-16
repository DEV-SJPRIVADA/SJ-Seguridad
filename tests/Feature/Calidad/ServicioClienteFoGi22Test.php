<?php

namespace Tests\Feature\Calidad;

use App\Models\AuditLog;
use App\Models\CommercialClient;
use App\Models\RequisitionCity;
use App\Models\ServicioClienteCaso;
use App\Models\ServicioClienteCasoAdjunto;
use App\Models\ServicioClienteCategoria;
use App\Models\ServicioClienteFuente;
use App\Models\ServicioClienteProceso;
use App\Models\ServicioClienteTipologia;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServicioClienteFoGi22Test extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private RequisitionCity $city;

    private ServicioClienteTipologia $tipologia;

    private ServicioClienteFuente $fuente;

    private ServicioClienteCategoria $categoria;

    private ServicioClienteProceso $proceso;

    private string $responsable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('local');

        $this->editor = User::factory()->create(['must_change_password' => false]);
        $this->editor->givePermissionTo([
            'view.board.calidad.servicio_cliente',
            'servicio_cliente.fo_gi_22.edit',
            'servicio_cliente.fo_gi_22.delete',
        ]);

        $this->city = RequisitionCity::query()->create(['name' => 'CALI', 'is_active' => true, 'sort_order' => 1]);
        $this->tipologia = ServicioClienteTipologia::query()->where('code', 'QUEJA')->firstOrFail();
        $this->fuente = ServicioClienteFuente::query()->where('code', 'WHATSAPP')->firstOrFail();
        $this->categoria = ServicioClienteCategoria::query()->create([
            'code' => 'SERVICIO',
            'name' => 'SERVICIO',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $this->responsable = 'COORDINADOR DE CALIDAD';
        // El catálogo de procesos ya viene sembrado desde los procesos del sistema.
        $this->proceso = ServicioClienteProceso::query()
            ->where('code', 'GESTION_HUMANA')
            ->firstOrFail();
    }

    public function test_create_page_uses_the_requisition_form_shell(): void
    {
        $this->actingAs($this->editor)
            ->get(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->assertOk()
            ->assertSee('Nuevo caso FO-GI-22')
            ->assertSee('Antes de crear')
            ->assertSee('Fecha de recepción')
            ->assertSee('Estado y responsable')
            ->assertSee('Elegir archivos')
            ->assertDontSee('Fecha de ejecución')
            ->assertDontSee('Días hábiles');
    }

    public function test_interno_case_copies_dates_and_assigns_consecutive(): void
    {
        $this->actingAs($this->editor)
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'tipo_cliente' => 'interno',
                'fecha_recepcion' => '2026-11-06',
                'fecha_verificacion' => '2026-11-20',
                'descripcion' => 'cliente molesto',
                'responsable' => 'coordinador de calidad',
                'proceso_id' => $this->proceso->id,
            ]))
            ->assertRedirect(route('calidad.servicio-cliente.fo-gi-22.index'));

        $caso = ServicioClienteCaso::query()->firstOrFail();

        $this->assertSame(856, $caso->consecutivo);
        $this->assertSame('SJSEGURIDAD', $caso->cliente_nombre);
        $this->assertNull($caso->commercial_client_id);
        $this->assertSame('2026-11-06', $caso->fecha_recepcion->toDateString());
        $this->assertSame('2026-11-06', $caso->fecha_ejecucion->toDateString());
        $this->assertSame('2026-11-20', $caso->fecha_plazo_respuesta->toDateString());
        $this->assertSame(11, $caso->dias_habiles);
        $this->assertSame('CLIENTE MOLESTO', $caso->descripcion);
        // Responsable es texto libre: se persiste en mayúsculas.
        $this->assertSame('COORDINADOR DE CALIDAD', $caso->responsable);
        $this->assertSame($this->proceso->id, (int) $caso->proceso_id);

        $this->actingAs($this->editor)
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'tipo_cliente' => 'interno',
                'fecha_recepcion' => '2026-11-06',
            ]))
            ->assertRedirect();

        $this->assertSame(857, ServicioClienteCaso::query()->max('consecutivo'));
    }

    /**
     * El tipo «Usuario» comparte el efecto de «Interno»: nombre fijo y sin
     * vínculo en la matriz comercial, aunque el payload traiga un cliente.
     */
    public function test_usuario_case_behaves_like_interno(): void
    {
        $client = CommercialClient::query()->create([
            'nit' => '900123456-7',
            'name' => 'CLIENTE AJENO',
            'created_by' => $this->editor->id,
            'updated_by' => $this->editor->id,
        ]);

        $this->actingAs($this->editor)
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'tipo_cliente' => ServicioClienteCaso::TIPO_USUARIO,
                'commercial_client_id' => $client->id,
            ]))
            ->assertRedirect(route('calidad.servicio-cliente.fo-gi-22.index'));

        $caso = ServicioClienteCaso::query()->firstOrFail();

        $this->assertSame(ServicioClienteCaso::TIPO_USUARIO, $caso->tipo_cliente);
        $this->assertSame('SJSEGURIDAD', $caso->cliente_nombre);
        $this->assertNull($caso->commercial_client_id);
        $this->assertSame('Usuario', $caso->tipoClienteLabel());
    }

    /**
     * El filtro del listado acepta el tipo «Usuario» sin exigir código extra.
     */
    public function test_tipo_usuario_is_in_the_form_and_filters_the_listing(): void
    {
        $this->actingAs($this->editor)
            ->get(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->assertOk()
            ->assertSee('Usuario');

        $this->actingAs($this->editor)
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'tipo_cliente' => ServicioClienteCaso::TIPO_USUARIO,
            ]))
            ->assertRedirect();

        $this->actingAs($this->editor)
            ->getJson(route('calidad.servicio-cliente.fo-gi-22.datatable', [
                'draw' => 1,
                'eficacia' => 'todos',
                'tipo_cliente' => ServicioClienteCaso::TIPO_USUARIO,
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.2', 'Usuario');

        $this->actingAs($this->editor)
            ->getJson(route('calidad.servicio-cliente.fo-gi-22.datatable', [
                'draw' => 1,
                'eficacia' => 'todos',
                'tipo_cliente' => ServicioClienteCaso::TIPO_INTERNO,
            ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 0);
    }

    public function test_proceso_is_a_catalog_select_with_filter_and_column(): void
    {
        $this->actingAs($this->editor)
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'proceso_id' => $this->proceso->id,
            ]))
            ->assertRedirect();

        // El listado trae el encabezado Proceso y el selector de filtro por catálogo.
        $this->actingAs($this->editor)
            ->get(route('calidad.servicio-cliente.fo-gi-22.index'))
            ->assertOk()
            ->assertSee('<th>Proceso</th>', false)
            ->assertDontSee('Resp. seguimiento', false)
            ->assertSee('name="proceso_id"', false);

        // La celda 16 del DataTable muestra el nombre del catálogo.
        // Se pide «todos» para no depender del recorte inicial de eficacia.
        $this->actingAs($this->editor)
            ->getJson(route('calidad.servicio-cliente.fo-gi-22.datatable', ['draw' => 1, 'eficacia' => 'todos']))
            ->assertOk()
            ->assertJsonPath('data.0.16', 'GESTIÓN HUMANA');

        // El filtro por proceso acota el listado.
        $this->actingAs($this->editor)
            ->getJson(route('calidad.servicio-cliente.fo-gi-22.datatable', [
                'draw' => 1,
                'eficacia' => 'todos',
                'proceso_id' => $this->proceso->id,
            ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1);

        // El formulario de edición trae el proceso seleccionado.
        $this->actingAs($this->editor)
            ->get(route('calidad.servicio-cliente.fo-gi-22.show', ServicioClienteCaso::query()->firstOrFail()))
            ->assertOk()
            ->assertSee('Proceso', false);
    }

    public function test_proceso_must_exist_in_catalog(): void
    {
        $this->actingAs($this->editor)
            ->from(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'proceso_id' => 999999,
            ]))
            ->assertRedirect(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->assertSessionHasErrors('proceso_id');
    }

    /**
     * Responsable es texto libre: el formulario usa input de texto (no catálogo),
     * el filtro busca coincidencias parciales y la celda del listado lo muestra.
     */
    public function test_responsable_is_free_text_with_partial_filter(): void
    {
        $this->actingAs($this->editor)
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'responsable' => 'líder de servicio',
            ]))
            ->assertRedirect();

        $caso = ServicioClienteCaso::query()->firstOrFail();
        $this->assertSame('LÍDER DE SERVICIO', $caso->responsable);

        // El formulario de alta trae un input de texto para el responsable.
        $this->actingAs($this->editor)
            ->get(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->assertOk()
            ->assertSee('id="responsable"', false)
            ->assertSee('name="responsable"', false)
            ->assertDontSee('name="responsable_id"', false);

        // El listado filtra por texto y trae la celda 11 con el responsable.
        // Se pide «todos» para no depender del recorte inicial de eficacia.
        $this->actingAs($this->editor)
            ->getJson(route('calidad.servicio-cliente.fo-gi-22.datatable', ['draw' => 1, 'eficacia' => 'todos']))
            ->assertOk()
            ->assertJsonPath('data.0.11', 'LÍDER DE SERVICIO');

        $this->actingAs($this->editor)
            ->getJson(route('calidad.servicio-cliente.fo-gi-22.datatable', [
                'draw' => 1,
                'eficacia' => 'todos',
                'responsable' => 'servicio',
            ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1);

        $this->actingAs($this->editor)
            ->getJson(route('calidad.servicio-cliente.fo-gi-22.datatable', [
                'draw' => 1,
                'eficacia' => 'todos',
                'responsable' => 'inexistente',
            ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 0);
    }

    public function test_responsable_is_required_and_limited_to_150_characters(): void
    {
        $this->actingAs($this->editor)
            ->from(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'responsable' => '',
            ]))
            ->assertRedirect(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->assertSessionHasErrors('responsable');

        $this->actingAs($this->editor)
            ->from(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'responsable' => str_repeat('A', 151),
            ]))
            ->assertRedirect(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->assertSessionHasErrors('responsable');

        $this->assertSame(0, ServicioClienteCaso::query()->count());
    }

    public function test_externo_requires_commercial_client_and_snapshots_the_name(): void
    {
        $this->actingAs($this->editor)
            ->from(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'tipo_cliente' => 'externo',
            ]))
            ->assertRedirect(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->assertSessionHasErrors('commercial_client_id');

        $client = CommercialClient::query()->create([
            'nit' => '900123',
            'name' => 'acme ltda',
            'created_by' => $this->editor->id,
            'updated_by' => $this->editor->id,
        ]);

        $this->actingAs($this->editor)
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'tipo_cliente' => 'externo',
                'commercial_client_id' => $client->id,
            ]))
            ->assertRedirect();

        $this->assertSame('ACME LTDA', ServicioClienteCaso::query()->firstOrFail()->cliente_nombre);
    }

    public function test_cannot_close_without_evidence_and_can_close_with_pdf(): void
    {
        $this->actingAs($this->editor)
            ->from(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'eficacia' => 'cerrado',
            ]))
            ->assertSessionHasErrors('attachments');

        $this->actingAs($this->editor)
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'eficacia' => 'cerrado',
                'attachments' => [UploadedFile::fake()->create('evidencia.pdf', 20, 'application/pdf')],
            ]))
            ->assertRedirect();

        $caso = ServicioClienteCaso::query()->firstOrFail();
        $this->assertSame('cerrado', $caso->eficacia);
        $this->assertSame(1, $caso->adjuntos()->count());

        $adjunto = $caso->adjuntos()->firstOrFail();

        $this->actingAs($this->editor)
            ->delete(route('calidad.servicio-cliente.fo-gi-22.adjuntos.destroy', [$caso, $adjunto]))
            ->assertSessionHasErrors('attachments');

        $this->assertSame(1, ServicioClienteCasoAdjunto::query()->count());
    }

    public function test_historial_lists_logged_changes_for_viewers(): void
    {
        $this->actingAs($this->editor)
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload())
            ->assertRedirect(route('calidad.servicio-cliente.fo-gi-22.index'));

        $this->actingAs($this->editor)
            ->get(route('calidad.servicio-cliente.fo-gi-22.index'))
            ->assertOk()
            ->assertSee('Historial de cambios', false);

        $this->actingAs($this->editor)
            ->getJson(route('calidad.servicio-cliente.fo-gi-22.historial'))
            ->assertOk()
            ->assertJsonFragment(['action' => 'create', 'action_label' => 'Alta']);
    }

    public function test_observation_is_stored_in_uppercase_and_delete_is_audited(): void
    {
        $this->actingAs($this->editor)
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload())
            ->assertRedirect();

        $caso = ServicioClienteCaso::query()->firstOrFail();

        $this->actingAs($this->editor)
            ->post(route('calidad.servicio-cliente.fo-gi-22.observaciones.store', $caso), [
                'texto' => 'se llamó al cliente',
            ])
            ->assertRedirect();

        $observacion = $caso->observaciones()->firstOrFail();
        $this->assertSame('SE LLAMÓ AL CLIENTE', $observacion->texto);

        $this->actingAs($this->editor)
            ->patch(route('calidad.servicio-cliente.fo-gi-22.observaciones.update', [$caso, $observacion]), [
                'texto' => 'se reprogramó la visita',
                'observacion_id' => $observacion->id,
            ])
            ->assertRedirect(route('calidad.servicio-cliente.fo-gi-22.show', $caso).'#observaciones');

        $observacion->refresh();
        $this->assertSame('SE REPROGRAMÓ LA VISITA', $observacion->texto);
        $this->assertTrue(AuditLog::query()->where('module', 'servicio_cliente')->where('event_type', 'fo_gi_22_observacion')->where('action', 'update')->exists());

        $this->actingAs($this->editor)
            ->delete(route('calidad.servicio-cliente.fo-gi-22.observaciones.destroy', [$caso, $observacion]))
            ->assertRedirect(route('calidad.servicio-cliente.fo-gi-22.show', $caso).'#observaciones');

        $this->assertSame(0, $caso->observaciones()->count());
        $this->assertTrue(AuditLog::query()->where('module', 'servicio_cliente')->where('event_type', 'fo_gi_22_observacion')->where('action', 'delete')->exists());

        $this->actingAs($this->editor)
            ->delete(route('calidad.servicio-cliente.fo-gi-22.destroy', $caso))
            ->assertRedirect(route('calidad.servicio-cliente.fo-gi-22.index'));

        $this->assertSame(0, ServicioClienteCaso::query()->count());
        $this->assertTrue(AuditLog::query()->where('module', 'servicio_cliente')->where('action', 'delete')->exists());
    }

    public function test_list_wraps_the_table_in_a_scrollable_shell_with_fixed_header(): void
    {
        $this->actingAs($this->editor)
            ->get(route('calidad.servicio-cliente.fo-gi-22.index'))
            ->assertOk()
            // El wrap debe llevar req-manage-shell__table: sin esa clase el alto del
            // área de scroll no se acota y el thead sticky se pierde al bajar.
            ->assertSee('data-table-wrap req-manage-shell__table', false)
            ->assertSee('setupFoGi22TableScroll', false);
    }

    public function test_delete_requires_the_delete_permission(): void
    {
        $this->actingAs($this->editor)
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload())
            ->assertRedirect();

        $caso = ServicioClienteCaso::query()->firstOrFail();

        // Con `edit` pero sin `delete`: ni la papelera ni el endpoint están disponibles.
        $editorSinDelete = User::factory()->create(['must_change_password' => false]);
        $editorSinDelete->givePermissionTo([
            'view.board.calidad.servicio_cliente',
            'servicio_cliente.fo_gi_22.edit',
        ]);

        $this->actingAs($editorSinDelete)
            ->getJson(route('calidad.servicio-cliente.fo-gi-22.datatable', ['draw' => 1, 'eficacia' => 'abierto']))
            ->assertOk()
            ->assertDontSee('js-fo-gi-22-delete', false);

        $this->actingAs($editorSinDelete)
            ->delete(route('calidad.servicio-cliente.fo-gi-22.destroy', $caso))
            ->assertForbidden();

        $this->assertSame(1, ServicioClienteCaso::query()->count());

        // Con `delete` la papelera aparece y el borrado procede.
        $borrador = User::factory()->create(['must_change_password' => false]);
        $borrador->givePermissionTo([
            'view.board.calidad.servicio_cliente',
            'servicio_cliente.fo_gi_22.delete',
        ]);

        $this->actingAs($borrador)
            ->getJson(route('calidad.servicio-cliente.fo-gi-22.datatable', ['draw' => 1, 'eficacia' => 'abierto']))
            ->assertOk()
            ->assertSee('js-fo-gi-22-delete', false);

        $this->actingAs($borrador)
            ->delete(route('calidad.servicio-cliente.fo-gi-22.destroy', $caso))
            ->assertRedirect(route('calidad.servicio-cliente.fo-gi-22.index'));

        $this->assertSame(0, ServicioClienteCaso::query()->count());
    }

    public function test_datatable_and_export_respect_eficacia_filter(): void
    {
        $this->actingAs($this->editor)->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
            'eficacia' => 'abierto',
            'descripcion' => 'caso abierto',
        ]));
        $this->actingAs($this->editor)->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
            'eficacia' => 'en_proceso',
            'descripcion' => 'caso en curso',
        ]));

        $this->actingAs($this->editor)
            ->get(route('calidad.servicio-cliente.fo-gi-22.index'))
            ->assertOk()
            ->assertSee('module-tab module-tab--active">En proceso', false);

        // Sin parámetro de eficacia el listado arranca en «En proceso».
        $this->actingAs($this->editor)
            ->getJson(route('calidad.servicio-cliente.fo-gi-22.datatable', ['draw' => 1]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1);

        $this->actingAs($this->editor)
            ->getJson(route('calidad.servicio-cliente.fo-gi-22.datatable', ['eficacia' => 'abierto', 'draw' => 1]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1);

        $this->actingAs($this->editor)
            ->getJson(route('calidad.servicio-cliente.fo-gi-22.datatable', ['eficacia' => 'todos', 'draw' => 1]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 2);

        $this->actingAs($this->editor)
            ->get(route('calidad.servicio-cliente.fo-gi-22.export', ['eficacia' => 'abierto']))
            ->assertOk();
    }

    /**
     * Caso histórico importado sin vínculo comercial: se puede abrir y guardar
     * conservando el nombre, y se puede vincular eligiendo el cliente.
     */
    public function test_historical_case_without_commercial_link_is_editable(): void
    {
        $caso = ServicioClienteCaso::query()->create([
            'consecutivo' => 900,
            'fecha_recepcion' => '2025-03-10',
            'fecha_ejecucion' => '2025-03-10',
            'fecha_plazo_respuesta' => '2025-03-24',
            'tipo_cliente' => 'externo',
            'tipologia_id' => $this->tipologia->id,
            'fuente_id' => $this->fuente->id,
            'commercial_client_id' => null,
            'cliente_nombre' => 'CLIENTE HISTÓRICO SA',
            'city_id' => $this->city->id,
            'descripcion' => 'CASO ANTIGUO',
            'categoria_id' => $this->categoria->id,
            'correccion' => 'CORRECCION',
            'accion_realizar' => 'ACCION',
            'responsable' => $this->responsable,
            'eficacia' => 'cerrado',
        ]);

        // El formulario muestra el nombre histórico para poder conservarlo.
        $this->actingAs($this->editor)
            ->get(route('calidad.servicio-cliente.fo-gi-22.show', $caso))
            ->assertOk()
            ->assertSee('CLIENTE HISTÓRICO SA')
            ->assertSee('name="cliente_nombre"', false);

        // Guardar sin elegir cliente conserva el nombre y no falla.
        $this->actingAs($this->editor)
            ->patch(route('calidad.servicio-cliente.fo-gi-22.update', $caso), $this->payload([
                'tipo_cliente' => 'externo',
                'commercial_client_id' => '',
                'cliente_nombre' => 'cliente histórico sa',
                'eficacia' => 'abierto',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('calidad.servicio-cliente.fo-gi-22.show', $caso));

        $caso->refresh();
        $this->assertNull($caso->commercial_client_id);
        $this->assertSame('CLIENTE HISTÓRICO SA', $caso->cliente_nombre);

        // Vincular a la matriz comercial actualiza el nombre desde el cliente.
        $client = CommercialClient::query()->create([
            'nit' => '900777',
            'name' => 'Cliente Vinculado SAS',
            'created_by' => $this->editor->id,
            'updated_by' => $this->editor->id,
        ]);

        $this->actingAs($this->editor)
            ->patch(route('calidad.servicio-cliente.fo-gi-22.update', $caso), $this->payload([
                'tipo_cliente' => 'externo',
                'commercial_client_id' => $client->id,
                'eficacia' => 'abierto',
            ]))
            ->assertSessionHasNoErrors();

        $caso->refresh();
        $this->assertSame($client->id, (int) $caso->commercial_client_id);
        $this->assertSame('CLIENTE VINCULADO SAS', $caso->cliente_nombre);
    }

    /**
     * Un caso externo nuevo sigue exigiendo el cliente de la matriz comercial.
     */
    public function test_new_external_case_still_requires_commercial_client(): void
    {
        $this->actingAs($this->editor)
            ->from(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'tipo_cliente' => 'externo',
                'commercial_client_id' => '',
            ]))
            ->assertRedirect(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->assertSessionHasErrors('commercial_client_id');

        $this->assertSame(0, ServicioClienteCaso::query()->count());
    }

    /**
     * El formulario no puede fabricar un caso histórico: enviar `cliente_nombre`
     * a mano no evita la validación del cliente en la matriz comercial.
     */
    public function test_form_cannot_bypass_commercial_client_with_manual_name(): void
    {
        $this->actingAs($this->editor)
            ->from(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'tipo_cliente' => 'externo',
                'commercial_client_id' => '',
                'cliente_nombre' => 'CLIENTE INVENTADO',
            ]))
            ->assertRedirect(route('calidad.servicio-cliente.fo-gi-22.create'))
            ->assertSessionHasErrors('commercial_client_id');

        $this->assertSame(0, ServicioClienteCaso::query()->count());
    }

    /**
     * Un caso ya vinculado no se puede desvincular enviando el nombre a mano.
     */
    public function test_linked_case_cannot_be_unlinked_from_the_form(): void
    {
        $client = CommercialClient::query()->create([
            'nit' => '900888',
            'name' => 'CLIENTE VINCULADO',
            'created_by' => $this->editor->id,
            'updated_by' => $this->editor->id,
        ]);

        $this->actingAs($this->editor)
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload([
                'tipo_cliente' => 'externo',
                'commercial_client_id' => $client->id,
            ]))
            ->assertRedirect();

        $caso = ServicioClienteCaso::query()->firstOrFail();
        $this->assertSame($client->id, (int) $caso->commercial_client_id);

        // Intento de desvincular: el caso conserva su cliente y su nombre.
        $this->actingAs($this->editor)
            ->patch(route('calidad.servicio-cliente.fo-gi-22.update', $caso), $this->payload([
                'tipo_cliente' => 'externo',
                'commercial_client_id' => '',
                'cliente_nombre' => 'NOMBRE FALSO',
            ]))
            ->assertSessionHasErrors('commercial_client_id');

        $caso->refresh();
        $this->assertSame($client->id, (int) $caso->commercial_client_id);
        $this->assertSame('CLIENTE VINCULADO', $caso->cliente_nombre);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'fecha_recepcion' => '2026-11-06',
            'tipo_cliente' => 'interno',
            'tipologia_id' => $this->tipologia->id,
            'fuente_id' => $this->fuente->id,
            'city_id' => $this->city->id,
            'descripcion' => 'descripcion del caso',
            'categoria_id' => $this->categoria->id,
            'correccion' => 'correccion inmediata',
            'accion_realizar' => 'accion a realizar',
            'responsable' => $this->responsable,
            'eficacia' => 'abierto',
        ], $overrides);
    }
}
