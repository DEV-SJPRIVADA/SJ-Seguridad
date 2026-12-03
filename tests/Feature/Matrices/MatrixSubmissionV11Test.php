<?php

namespace Tests\Feature\Matrices;

use App\Mail\MatrixSharedNotification;
use App\Models\EmployeeFichaProfile;
use App\Models\Matrices\Matrix;
use App\Models\Matrices\MatrixUserAccess;
use App\Models\User;
use App\Services\Matrices\MatrixDefinitionService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Comportamiento del formulario V1.1: consulta a Ficha, condicionales,
 * unicidad y correo al compartir.
 */
class MatrixSubmissionV11Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function admin(): User
    {
        $admin = User::where('email', env('ADMIN_EMAIL', 'admin@sjseguridad.local'))->firstOrFail();
        $admin->update(['area_key' => 'calidad', 'must_change_password' => false]);

        return $admin;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     */
    private function publishedMatrix(array $fields, ?User $admin = null): Matrix
    {
        $admin ??= $this->admin();
        $service = app(MatrixDefinitionService::class);

        $matrix = $service->create($admin, [
            'name' => 'Matriz formulario',
            'description' => null,
            'area_key' => 'calidad',
            'fields' => $fields,
        ]);

        $service->publish($matrix, $admin);

        return $matrix->refresh();
    }

    public function test_lookup_returns_only_requested_attributes(): void
    {
        $admin = $this->admin();

        $matrix = $this->publishedMatrix([
            ['label' => 'Cédula', 'type' => 'text', 'col_span' => 6, 'lookup_role' => 'key'],
            ['label' => 'Nombre', 'type' => 'text', 'col_span' => 6, 'lookup_role' => 'fill', 'lookup_attribute' => 'full_name'],
        ], $admin);

        EmployeeFichaProfile::query()->create([
            'document_number' => '1020304050',
            'full_name' => 'ANA MARÍA PÉREZ',
            'employment_status' => EmployeeFichaProfile::STATUS_ACTIVO,
            'salary' => 5000000,
        ]);

        $response = $this->actingAs($admin)->getJson(route('matrices.submissions.ficha-lookup', [
            'module' => 'calidad',
            'matrix' => $matrix->id,
            'cedula' => '1020304050',
        ]));

        $response->assertOk();
        $response->assertJsonPath('found', true);
        $response->assertJsonPath('attributes.full_name', 'ANA MARÍA PÉREZ');

        // Datos sensibles fuera de la lista blanca nunca viajan.
        $payload = (string) json_encode($response->json('attributes'));
        $this->assertStringNotContainsString('5000000', $payload);
        $this->assertArrayNotHasKey('salary', $response->json('attributes'));
    }

    public function test_lookup_requires_register_permission(): void
    {
        $admin = $this->admin();

        $matrix = $this->publishedMatrix([
            ['label' => 'Cédula', 'type' => 'text', 'col_span' => 6, 'lookup_role' => 'key'],
            ['label' => 'Nombre', 'type' => 'text', 'col_span' => 6, 'lookup_role' => 'fill', 'lookup_attribute' => 'full_name'],
        ], $admin);

        // Usuario solo con «ver»: puede entrar a la matriz pero no consultar la Ficha.
        $viewer = User::query()->create([
            'name' => 'Solo Vista',
            'email' => 'vista@example.test',
            'password' => bcrypt('secret'),
            'area_key' => 'calidad',
            'must_change_password' => false,
            'is_active' => true,
        ]);

        MatrixUserAccess::query()->create([
            'matrix_id' => $matrix->id,
            'user_id' => $viewer->id,
            'can_register' => false,
            'can_view_others' => true,
            'can_edit_others' => false,
            'granted_by_user_id' => $admin->id,
        ]);

        $this->actingAs($viewer)->getJson(route('matrices.submissions.ficha-lookup', [
            'module' => 'calidad',
            'matrix' => $matrix->id,
            'cedula' => '1',
        ]))->assertForbidden();
    }

    public function test_hidden_conditional_field_is_not_required_and_does_not_persist(): void
    {
        $admin = $this->admin();

        $matrix = $this->publishedMatrix([
            ['label' => 'Tiene novedad', 'type' => 'select', 'col_span' => 6, 'required' => true, 'options' => [['label' => 'Sí'], ['label' => 'No']]],
        ], $admin);

        $fields = $matrix->currentVersion->fields()->get();
        $situacionKey = $fields[0]->field_key;
        $situacionOption = $fields[0]->options[0]['key'];

        app(MatrixDefinitionService::class)->update($matrix, [
            'name' => $matrix->name,
            'area_key' => 'calidad',
            'fields' => [
                ['field_key' => $situacionKey, 'label' => 'Tiene novedad', 'type' => 'select', 'required' => true, 'options' => [['label' => 'Sí'], ['label' => 'No']]],
                [
                    'label' => 'Motivo',
                    'type' => 'text',
                    'required' => true,
                    'show_when' => ['field_key' => $situacionKey, 'operator' => 'equals', 'value' => $situacionOption],
                ],
            ],
        ], $admin);

        $matrix->refresh();
        app(MatrixDefinitionService::class)->publish($matrix, $admin);
        $matrix->refresh();

        $fields = $matrix->currentVersion->fields()->get();
        $motivoKey = $fields->firstWhere('label', 'Motivo')->field_key;

        // Respuesta «No»: el campo Motivo queda oculto y su valor se descarta.
        $this->actingAs($admin)->post(route('matrices.submissions.store', [
            'module' => 'calidad',
            'matrix' => $matrix->id,
        ]), [
            'values' => [
                $situacionKey => $fields->firstWhere('label', 'Tiene novedad')->options[1]['key'],
                $motivoKey => 'ESTE VALOR NO DEBE GUARDARSE',
            ],
        ])->assertRedirect();

        $this->assertDatabaseMissing('matrix_submission_values', [
            'value_text' => 'ESTE VALOR NO DEBE GUARDARSE',
        ]);
    }

    public function test_unique_field_rejects_duplicated_value(): void
    {
        $admin = $this->admin();

        $matrix = $this->publishedMatrix([
            ['label' => 'Cédula', 'type' => 'text', 'col_span' => 6, 'required' => true, 'unique_in_matrix' => true],
        ], $admin);

        $key = $matrix->currentVersion->fields()->first()->field_key;

        $this->actingAs($admin)->post(route('matrices.submissions.store', [
            'module' => 'calidad',
            'matrix' => $matrix->id,
        ]), ['values' => [$key => '1099887766']])->assertRedirect();

        $this->actingAs($admin)->post(route('matrices.submissions.store', [
            'module' => 'calidad',
            'matrix' => $matrix->id,
        ]), ['values' => [$key => '1099887766']])->assertSessionHasErrors('values.'.$key);
    }

    public function test_table_field_persists_rows_and_counts_them_in_listing(): void
    {
        $admin = $this->admin();

        $matrix = $this->publishedMatrix([
            [
                'label' => 'Ítems',
                'type' => 'table',
                'col_span' => 12,
                'table_columns' => [
                    ['label' => 'Equipo', 'type' => 'text', 'required' => true],
                    ['label' => 'Cantidad', 'type' => 'number'],
                ],
                'min_rows' => 1,
                'max_rows' => 10,
            ],
        ], $admin);

        $field = $matrix->currentVersion->fields()->first();
        $key = $field->field_key;
        $firstColumn = $field->tableColumns()[0]['key'];
        $secondColumn = $field->tableColumns()[1]['key'];

        $this->actingAs($admin)->post(route('matrices.submissions.store', [
            'module' => 'calidad',
            'matrix' => $matrix->id,
        ]), [
            'values' => [
                $key => [
                    [$firstColumn => 'extintor', $secondColumn => '2'],
                    [$firstColumn => 'botiquín', $secondColumn => '1'],
                ],
            ],
        ])->assertRedirect();

        $value = $matrix->submissions()->first()->values()->first();
        $this->assertCount(2, $value->value_json);
        $this->assertSame('EXTINTOR', $value->value_json[0][$firstColumn]);
    }

    public function test_sharing_with_user_sends_email_once(): void
    {
        Mail::fake();

        $admin = $this->admin();

        $matrix = $this->publishedMatrix([
            ['label' => 'Nombre', 'type' => 'text', 'col_span' => 12],
        ], $admin);

        $target = User::query()->create([
            'name' => 'Destino',
            'email' => 'destino@example.test',
            'password' => bcrypt('secret'),
            'area_key' => 'calidad',
            'must_change_password' => false,
            'is_active' => true,
        ]);

        $payload = [
            'kind' => 'user',
            'user_id' => $target->id,
            'can_register' => true,
            'can_view_others' => false,
            'can_edit_others' => false,
        ];

        $this->actingAs($admin)->post(route('matrices.share.store', ['module' => 'calidad', 'matrix' => $matrix->id]), $payload)
            ->assertRedirect();

        Mail::assertQueued(MatrixSharedNotification::class, 1);

        // Re-guardar los permisos no vuelve a enviar el correo.
        $this->actingAs($admin)->post(route('matrices.share.store', ['module' => 'calidad', 'matrix' => $matrix->id]), [
            ...$payload,
            'can_view_others' => true,
        ])->assertRedirect();

        Mail::assertQueued(MatrixSharedNotification::class, 1);
    }

    public function test_preview_renders_for_definition_owner(): void
    {
        $admin = $this->admin();

        $matrix = $this->publishedMatrix([
            ['label' => 'Nombre', 'type' => 'text', 'col_span' => 12],
        ], $admin);

        $this->actingAs($admin)->get(route('matrices.preview', ['module' => 'calidad', 'matrix' => $matrix->id]))
            ->assertOk()
            ->assertSee('Vista previa');
    }
}
