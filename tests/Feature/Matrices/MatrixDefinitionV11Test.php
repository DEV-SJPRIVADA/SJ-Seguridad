<?php

namespace Tests\Feature\Matrices;

use App\Models\Matrices\Matrix;
use App\Models\User;
use App\Services\Matrices\MatrixDefinitionService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Reglas nuevas de definición (V1.1): tope de columnas, nombres únicos,
 * valores iniciales, condicionales, lookup y campo tabla.
 */
class MatrixDefinitionV11Test extends TestCase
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
    private function makeMatrix(array $fields, ?User $admin = null): Matrix
    {
        $admin ??= $this->admin();

        return app(MatrixDefinitionService::class)->create($admin, [
            'name' => 'Matriz V1.1',
            'description' => null,
            'area_key' => 'calidad',
            'fields' => $fields,
        ]);
    }

    private function draftFields(Matrix $matrix)
    {
        return app(MatrixDefinitionService::class)->latestDraftVersion($matrix)?->fields()->get() ?? collect();
    }

    public function test_allows_twenty_table_columns(): void
    {
        $fields = [];

        for ($i = 1; $i <= 20; $i++) {
            $fields[] = ['label' => 'Campo '.$i, 'type' => 'text', 'col_span' => 6, 'show_in_table' => true];
        }

        $matrix = $this->makeMatrix($fields);

        $this->assertCount(20, $this->draftFields($matrix)->filter(
            fn ($field): bool => (bool) ($field->ruleSet()['show_in_table'] ?? false)
        ));
    }

    public function test_rejects_more_than_twenty_table_columns(): void
    {
        $fields = [];

        for ($i = 1; $i <= 21; $i++) {
            $fields[] = ['label' => 'Campo '.$i, 'type' => 'text', 'col_span' => 6, 'show_in_table' => true];
        }

        $this->expectException(ValidationException::class);

        $this->makeMatrix($fields);
    }

    public function test_rejects_duplicated_field_labels(): void
    {
        $this->expectException(ValidationException::class);

        $this->makeMatrix([
            ['label' => 'Cédula', 'type' => 'text', 'col_span' => 6],
            ['label' => 'CÉDULA', 'type' => 'text', 'col_span' => 6],
        ]);
    }

    public function test_persists_default_value(): void
    {
        $matrix = $this->makeMatrix([
            ['label' => 'Fecha de registro', 'type' => 'date', 'col_span' => 6, 'default_value' => 'today'],
        ]);

        $this->assertSame('today', $this->draftFields($matrix)->first()->default_value);
    }

    public function test_rejects_circular_conditions(): void
    {
        $this->expectException(ValidationException::class);

        // Ambas claves son generadas por el backend, así que se define la primera
        // y se apunta a sí misma usando su propia clave cuando ya existe.
        $matrix = $this->makeMatrix([
            ['label' => 'Campo A', 'type' => 'text', 'col_span' => 6],
            ['label' => 'Campo B', 'type' => 'text', 'col_span' => 6],
        ]);

        $fields = $this->draftFields($matrix);
        $keyA = $fields[0]->field_key;
        $keyB = $fields[1]->field_key;

        app(MatrixDefinitionService::class)->update($matrix, [
            'name' => 'Matriz V1.1',
            'area_key' => 'calidad',
            'fields' => [
                ['field_key' => $keyA, 'label' => 'Campo A', 'type' => 'text', 'show_when' => ['field_key' => $keyB, 'operator' => 'not_empty']],
                ['field_key' => $keyB, 'label' => 'Campo B', 'type' => 'text', 'show_when' => ['field_key' => $keyA, 'operator' => 'not_empty']],
            ],
        ], $this->admin());
    }

    public function test_lookup_requires_whitelisted_attribute(): void
    {
        $matrix = $this->makeMatrix([
            [
                'label' => 'Cédula',
                'type' => 'text',
                'col_span' => 6,
                'lookup_role' => 'key',
            ],
        ]);

        $field = $this->draftFields($matrix)->first();

        $this->assertSame('document_number', $field->ruleSet()['lookup_attribute']);
    }

    public function test_only_one_lookup_key_is_allowed(): void
    {
        $this->expectException(ValidationException::class);

        $this->makeMatrix([
            ['label' => 'Cédula', 'type' => 'text', 'col_span' => 6, 'lookup_role' => 'key'],
            ['label' => 'Otro documento', 'type' => 'text', 'col_span' => 6, 'lookup_role' => 'key'],
        ]);
    }

    public function test_table_field_requires_columns_and_keeps_them(): void
    {
        $matrix = $this->makeMatrix([
            [
                'label' => 'Ítems inspeccionados',
                'type' => 'table',
                'col_span' => 12,
                'table_columns' => [
                    ['label' => 'Equipo', 'type' => 'text', 'required' => true],
                    ['label' => 'Cantidad', 'type' => 'number'],
                ],
                'min_rows' => 1,
                'max_rows' => 5,
            ],
        ]);

        $field = $this->draftFields($matrix)->first();

        $this->assertSame('table', $field->type);
        $this->assertCount(2, $field->tableColumns());
        $this->assertSame('equipo', $field->tableColumns()[0]['key']);
        $this->assertSame(5, (int) $field->ruleSet()['max_rows']);
    }
}
