<?php

namespace Tests\Unit\Support;

use App\Models\EmployeeFichaProfile;
use App\Services\GestionHumana\EmployeeFichaMandatoryFields;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EmployeeFichaMandatoryFieldsTest extends TestCase
{
    public function test_null_profile_is_incomplete(): void
    {
        $checker = new EmployeeFichaMandatoryFields;

        $this->assertFalse($checker->isComplete(null));
        $this->assertNotEmpty($checker->missingLabels(null));
    }

    public function test_bootstrap_profile_is_incomplete(): void
    {
        $checker = new EmployeeFichaMandatoryFields;
        $profile = new EmployeeFichaProfile([
            'document_number' => '123',
            'full_name' => 'PENDIENTE',
            'employment_status' => EmployeeFichaProfile::STATUS_ACTIVO,
        ]);

        $this->assertFalse($checker->isComplete($profile));
        $this->assertContains('primer apellido', $checker->missingLabels($profile));
        $this->assertContains('caja de compensación', $checker->missingLabels($profile));
    }

    public function test_complete_profile_passes_and_salary_zero_counts(): void
    {
        $checker = new EmployeeFichaMandatoryFields;
        $profile = new EmployeeFichaProfile($this->completeAttributes(['salary' => 0]));

        $this->assertTrue($checker->isComplete($profile));
        $this->assertSame([], $checker->missingLabels($profile));
        $checker->assertComplete($profile);
    }

    public function test_assert_complete_lists_missing_fields(): void
    {
        $checker = new EmployeeFichaMandatoryFields;
        $profile = new EmployeeFichaProfile($this->completeAttributes(['bank_code' => null]));

        try {
            $checker->assertComplete($profile);
            $this->fail('Se esperaba ValidationException');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('banco', $e->errors()['ficha_entry'][0] ?? '');
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function completeAttributes(array $overrides = []): array
    {
        return array_merge([
            'first_surname' => 'PEREZ',
            'first_name' => 'JUAN',
            'birth_place' => 'BOGOTA',
            'sex' => 'M',
            'salary' => 1500000,
            'hire_date' => '2026-01-15',
            'cost_center_code' => 'CC01',
            'position_code' => 'VIG',
            'eps_code' => 'EPS01',
            'afp_code' => 'AFP01',
            'bank_code' => 'B01',
            'account_type' => '1',
            'account_number' => '1234567890',
            'payment_method_code' => '1',
            'payroll_extra' => ['ccf_code' => 'CCF01'],
        ], $overrides);
    }
}
