<?php

namespace App\Services\GestionHumana;

use App\Models\EmployeeFichaProfile;
use App\Models\PayrollCatalogItem;
use App\Models\PersonalRequisition;
use App\Models\PersonalRequisitionFichaEntry;
use App\Support\ColombianCurrencyParser;
use App\Support\ImportFailureRow;
use App\Support\SpanishNameEncodingFixer;
use App\Support\SpreadsheetCellReader;
use App\Support\UppercaseFormText;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class EmployeeFichaImportService
{
    public function __construct(
        private readonly EmployeeFichaProfileCatalogSync $profileCatalogSync,
        private readonly EmployeeFichaImportValueNormalizer $valueNormalizer,
        private readonly EmployeeCursoPendingService $cursoPendingService,
        private readonly EmployeeAcreditacionPendingService $acreditacionPendingService,
        private readonly EmployeeFichaEmploymentPeriodService $employmentPeriodService,
    ) {}

    /**
     * @return array{imported: int, updated: int, skipped: int, empty_rows: int, errors: list<string>, failures: list<array<string, mixed>>}
     */
    public function import(string $path, bool $dryRun = false, ?int $userId = null): array
    {
        if (! is_readable($path)) {
            throw new \InvalidArgumentException('No se puede leer el archivo: '.$path);
        }

        $stats = ['imported' => 0, 'updated' => 0, 'skipped' => 0, 'empty_rows' => 0, 'errors' => [], 'failures' => []];
        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $headers = $this->readHeaders($sheet);

        if ($headers === []) {
            throw new \RuntimeException('El archivo no tiene encabezados validos en la fila 1.');
        }

        $maxRow = (int) $sheet->getHighestRow();

        for ($row = 3; $row <= $maxRow; $row++) {
            $data = $this->readRow($sheet, $row, $headers);
            $cedula = trim((string) ($data['cedula'] ?? ''));

            if ($cedula === '') {
                $stats['empty_rows']++;
                $stats['failures'][] = ImportFailureRow::make(
                    $row,
                    null,
                    'Cedula',
                    ImportFailureRow::SEVERITY_EMPTY,
                    'Fila sin cedula (ignorada).',
                    $data,
                );

                continue;
            }

            try {
                if ($dryRun) {
                    $stats['imported']++;

                    continue;
                }

                DB::transaction(function () use ($data, $cedula, $userId, &$stats): void {
                    $existing = EmployeeFichaProfile::query()->where('document_number', $cedula)->first();
                    $payload = $this->mapImportPayload($data, $cedula);
                    $resolved = $this->resolveFichaEntry($cedula, $data, $userId);
                    $entry = $resolved['entry'];
                    $enteredFicha = $resolved['entered_ficha'];

                    if ($entry !== null) {
                        $payload['personal_requisition_ficha_entry_id'] = $entry->id;
                    }

                    if ($existing !== null) {
                        $existingExtra = is_array($existing->payroll_extra) ? $existing->payroll_extra : [];
                        $payload['payroll_extra'] = array_merge(
                            $existingExtra,
                            is_array($payload['payroll_extra'] ?? null) ? $payload['payroll_extra'] : [],
                        );
                        $existing->update($payload);
                        $existing->syncEmploymentStatusFromTerminationDate();
                        $this->profileCatalogSync->syncAndSave($existing);
                        $profile = $existing->fresh();
                        $stats['updated']++;
                    } else {
                        $profile = EmployeeFichaProfile::query()->create($payload);
                        $profile->syncEmploymentStatusFromTerminationDate();
                        $this->profileCatalogSync->syncAndSave($profile);
                        $profile = $profile->fresh();
                        $stats['imported']++;
                    }

                    if ($entry !== null && $profile !== null) {
                        $entry = $entry->fresh();
                        $entry?->setRelation('profile', $profile);
                        $this->employmentPeriodService->ensureOpenPeriodIfProfileActive(
                            $entry,
                            (int) ($userId ?? $entry->moved_to_ficha_by ?? $entry->created_by ?? 1),
                        );
                    }

                    if ($enteredFicha && $profile !== null) {
                        $pendingPayload = [
                            'document_number' => $cedula,
                            'full_name' => $profile->full_name,
                            'employee_ficha_profile_id' => $profile->id,
                            'personal_requisition_ficha_entry_id' => $entry?->id,
                            'enqueued_by' => $userId,
                        ];
                        $this->cursoPendingService->enqueueIfEligible($pendingPayload);
                        $this->acreditacionPendingService->enqueueIfEligible($pendingPayload);
                    }
                });
            } catch (\Throwable $e) {
                $humanized = $this->humanizeImportException($e);
                $failure = ImportFailureRow::make(
                    $row,
                    $cedula,
                    'Cedula',
                    ImportFailureRow::SEVERITY_ERROR,
                    $humanized['reason'],
                    $data,
                    $humanized['field'],
                );
                $stats['failures'][] = $failure;
                $stats['errors'][] = ImportFailureRow::message($failure);
                $stats['skipped']++;
            }
        }

        return $stats;
    }

    /**
     * @return array<string, int>
     */
    private function readHeaders(Worksheet $sheet): array
    {
        $headers = [];
        $maxCol = Coordinate::columnIndexFromString($sheet->getHighestColumn());

        for ($col = 1; $col <= $maxCol; $col++) {
            $key = trim((string) SpreadsheetCellReader::rawValue($sheet, $col, 1));
            if ($key !== '') {
                $headers[$key] = $col;
            }
        }

        return $headers;
    }

    /**
     * @param  array<string, int>  $headers
     * @return array<string, mixed>
     */
    private function readRow(Worksheet $sheet, int $row, array $headers): array
    {
        $data = [];
        foreach ($headers as $key => $col) {
            $data[$key] = SpreadsheetCellReader::value($sheet, $col, $row);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mapImportPayload(array $data, string $cedula): array
    {
        $nameParts = $this->resolveImportNameParts($data);

        $documentType = $this->valueNormalizer->documentType($data['tipo_documento'] ?? null);
        $accountType = $this->valueNormalizer->accountType($data['tipo_de_cuenta'] ?? null);
        $riskLevel = $this->valueNormalizer->riskLevel($data['nivel_riesgo_arp'] ?? null);
        $salaryType = $this->valueNormalizer->salaryType($data['tipo_salario'] ?? null);
        $contractType = $this->valueNormalizer->contractType($data['tipo_contrato'] ?? null);
        $paymentMethod = $this->valueNormalizer->paymentMethod($data['forma_pago'] ?? null);
        $bank = $this->valueNormalizer->bank($data['banco'] ?? null);
        $linkageType = $this->valueNormalizer->linkageType($data['tipo_vinculacion'] ?? null);

        $payload = [
            'document_number' => $cedula,
            'full_name' => $nameParts['full_name'],
            'first_surname' => $nameParts['first_surname'],
            'second_surname' => $nameParts['second_surname'],
            'first_name' => $nameParts['first_name'],
            'second_name' => $nameParts['second_name'],
            'document_type' => $documentType,
            'birth_date' => $this->parseDate($data['fecha_nac'] ?? null),
            'expedition_city_code' => $this->stringOrNull($data['codigo_lugar_exp_cedula'] ?? null),
            'expedition_city_name' => $this->stringOrNull($data['lugar_exp_cedula'] ?? null),
            'expedition_date' => $this->parseDate($data['fecha_expedicion'] ?? null),
            'residence_city_code' => $this->stringOrNull($data['codigo_lugar_residencia'] ?? null),
            'residence_city_name' => $this->stringOrNull($data['lugar_residencia'] ?? null),
            'work_city_code' => $this->stringOrNull($data['codigo_ciudad_trabajo'] ?? null),
            'work_city_name' => $this->stringOrNull($data['ciudad_trabajo'] ?? null),
            'address' => $this->stringOrNull($data['direccion'] ?? null),
            'phone' => $this->stringOrNull($data['telefono'] ?? null),
            'blood_type' => $this->stringOrNull($data['tipo_sangre'] ?? null),
            'salary' => $this->numericOrNull($data['salario'] ?? null),
            'education_level' => $this->stringOrNull($data['escolaridad'] ?? null),
            'marital_status' => $this->stringOrNull($data['estado_civil'] ?? null),
            'children_count' => $this->intOrNull($data['numero_hijos'] ?? null),
            'email' => $this->stringOrNull($data['email'] ?? null),
            'linkage_type' => $linkageType,
            'hire_date' => $this->parseDate($data['fecha_ingreso'] ?? null),
            'contract_end_date' => $this->parseDate($data['fecha_vencimiento_contrato'] ?? null),
            'termination_date' => $this->parseDate($data['fecha_retiro'] ?? null),
            'work_center_name' => $this->stringOrNull($data['nombre_centro_trabajo'] ?? null),
            'cost_center_code' => $this->stringOrNull($data['ccosto'] ?? null),
            'cost_center_name' => $this->stringOrNull($data['nombre_ccosto'] ?? null),
            'position_code' => $this->stringOrNull($data['cargo'] ?? null),
            'position_name' => $this->stringOrNull($data['nombre_cargo'] ?? null),
            'salary_type_code' => $salaryType,
            'contract_type_code' => $contractType,
            'eps_code' => $this->stringOrNull($data['codigo_eps'] ?? null),
            'eps_name' => $this->stringOrNull($data['nombre_eps'] ?? null),
            'afp_code' => $this->stringOrNull($data['codigo_afp'] ?? null),
            'afp_name' => $this->stringOrNull($data['nombre_afp'] ?? null),
            'arp_name' => $this->stringOrNull($data['nombre_arp'] ?? null),
            'risk_level' => $riskLevel,
            'compensation_fund_name' => $this->stringOrNull($data['nombre_caja_compensacion'] ?? null),
            'bank_code' => $bank,
            'account_type' => $accountType,
            'account_number' => $this->stringOrNull($data['cuenta'] ?? null),
            'payment_method_code' => $paymentMethod,
            'economic_activity_code' => $this->stringOrNull($data['actividad_economica'] ?? null),
            'economic_activity_name' => $this->stringOrNull($data['nombre_actividad_economica'] ?? null),
            'payroll_extra' => $this->mapPayrollExtraFromImport($data),
        ];

        // Sexo: M/F se aplican; vacío limpia; «NO APLICA» u otros no mapeables no se envían (no pisan el valor actual).
        if ($this->valueNormalizer->sexShouldApply($data['sexo'] ?? null)) {
            $payload['sex'] = $this->valueNormalizer->sex($data['sexo'] ?? null);
        }

        // Lugar de nacimiento y teléfono 2: solo si la celda trae valor (vacío no borra lo guardado en ficha).
        $birthPlace = $this->uppercaseOrNull($data['lugar_nacimiento'] ?? null);
        if ($birthPlace !== null) {
            $payload['birth_place'] = $birthPlace;
        }

        $phoneSecondary = $this->stringOrNull($data['telefono_2'] ?? null);
        if ($phoneSecondary !== null) {
            $payload['phone_secondary'] = $phoneSecondary;
        }

        $this->seedCatalogPairsFromRow($data, $payload);

        return $payload;
    }

    /**
     * Convierte SQLSTATE crudos en mensaje legible (campo + motivo) para el reporte de importación.
     *
     * @return array{reason: string, field: string|null}
     */
    private function humanizeImportException(\Throwable $e): array
    {
        $message = $e->getMessage();
        $field = null;

        if (preg_match("/Data too long for column '([^']+)'/i", $message, $matches) === 1) {
            $field = $matches[1];
            $label = $this->importFieldLabel($field);

            return [
                'field' => $field,
                'reason' => "Campo «{$label}» ({$field}): el valor es demasiado largo o no es válido para ese campo.",
            ];
        }

        if (preg_match("/Duplicate entry '([^']*)' for key '([^']+)'/i", $message, $matches) === 1) {
            $field = $matches[2];

            return [
                'field' => $field,
                'reason' => "Dato duplicado («{$matches[1]}»). Ya existe un registro con esa clave ({$matches[2]}).",
            ];
        }

        if (preg_match("/Out of range value for column '([^']+)'/i", $message, $matches) === 1) {
            $field = $matches[1];
            $label = $this->importFieldLabel($field);

            return [
                'field' => $field,
                'reason' => "Campo «{$label}» ({$field}): el valor numérico está fuera de rango.",
            ];
        }

        // Quitar el SQL completo del mensaje (poco útil en el Excel de reporte).
        if (str_contains($message, ' (Connection:')) {
            $message = trim(explode(' (Connection:', $message, 2)[0]);
        }
        if (str_contains($message, ' SQL:')) {
            $message = trim(explode(' SQL:', $message, 2)[0]);
        }

        return [
            'field' => $field,
            'reason' => $message !== '' ? $message : 'Error al guardar la fila.',
        ];
    }

    private function importFieldLabel(string $column): string
    {
        return match ($column) {
            'sex' => 'sexo',
            'document_type' => 'tipo_documento',
            'document_number' => 'cedula',
            'linkage_type' => 'tipo_vinculacion',
            'account_type' => 'tipo_de_cuenta',
            'account_number' => 'cuenta',
            'phone' => 'telefono',
            'salary' => 'salario',
            'full_name' => 'nombre',
            default => $column,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mapPayrollExtraFromImport(array $data): array
    {
        $extra = [];

        $age = $this->intOrNull($data['edad'] ?? null);
        if ($age !== null) {
            $extra['age'] = $age;
        }

        $contributorType = $this->stringOrNull($data['tipo_cotizante'] ?? null);
        if ($contributorType !== null) {
            $extra['contributor_type'] = $contributorType;
        }

        $scale = $this->stringOrNull($data['escala'] ?? null);
        if ($scale !== null) {
            $extra['salary_scale'] = $scale;
        }

        $lastVacationPeriod = $this->parseDate($data['ultimo_periodo_vacaciones'] ?? null);
        if ($lastVacationPeriod !== null) {
            $extra['last_vacation_period'] = $lastVacationPeriod;
        }

        foreach ([
            'total_dias_vacaciones' => 'total_vacation_days',
            'periodos_pendientes_vacaciones' => 'pending_vacation_periods',
            'excedente_pdte_vacaciones' => 'vacation_excess_days',
            'dias_pendientes_a_disfrutar' => 'vacation_days_to_enjoy',
            'valor_pendiente_de_vacaciones' => 'pending_vacation_value',
        ] as $importKey => $extraKey) {
            $numeric = $this->numericOrNull($data[$importKey] ?? null);
            if ($numeric !== null) {
                $extra[$extraKey] = $numeric;
            }
        }

        // Catálogos de nómina avanzada: código o nombre. Celda vacía no entra al arreglo (el merge conserva lo ya guardado).
        foreach ([
            'codigo_centro_trabajo' => ['work_center', 'work_center_code', 'nombre_centro_trabajo'],
            'codigo_caja_compensacion' => ['ccf', 'ccf_code', 'nombre_caja_compensacion'],
            'codigo_arp' => ['arp', 'arp_code', 'nombre_arp'],
            'jornada' => ['workday', 'workday', null],
            'tipo_retencion' => ['withholding_type', 'withholding_type', null],
            'tipo_gasto' => ['expense_type', 'expense_type', null],
            'codigo_sucursal' => ['branch', 'branch_code', 'nombre_sucursal'],
            'codigo_destino' => ['destination', 'destination_code', 'nombre_destino'],
            'codigo_zona' => ['zone', 'zone_code', 'nombre_zona'],
            'codigo_admon_cesantias' => ['severance_admin', 'severance_admin_code', 'nombre_admon_cesantias'],
        ] as $codeColumn => [$catalogType, $extraKey, $nameColumn]) {
            $code = $this->importCatalogCode(
                $catalogType,
                $data[$codeColumn] ?? null,
                $nameColumn !== null ? ($data[$nameColumn] ?? null) : null,
            );
            if ($code !== null) {
                $extra[$extraKey] = $code;
            }
        }

        foreach ([
            'fecha_ingreso_eps' => 'eps_start_date',
            'fecha_ingreso_afp' => 'afp_start_date',
            'fecha_base_vacaciones' => 'vacation_base_date',
        ] as $importKey => $extraKey) {
            $date = $this->parseDate($data[$importKey] ?? null);
            if ($date !== null) {
                $extra[$extraKey] = $date;
            }
        }

        $militaryBook = $this->uppercaseOrNull($data['libreta_militar'] ?? null);
        if ($militaryBook !== null) {
            $extra['military_book'] = $militaryBook;
        }

        $excludeTransport = $this->valueNormalizer->excludeTransportAllowance($data['excluir_auxilio_transporte'] ?? null);
        if ($excludeTransport !== null) {
            $extra['exclude_transport_allowance'] = $excludeTransport;
        }

        return $extra;
    }

    /**
     * Resuelve código de catálogo (por código o nombre) y lo da de alta si aún no existe.
     * Si solo viene el código y el ítem ya está en catálogo, conserva el nombre registrado.
     */
    private function importCatalogCode(string $catalogType, mixed $codeValue, mixed $nameValue): ?string
    {
        $name = $this->uppercaseOrNull($nameValue);
        $code = $this->valueNormalizer->catalogCode($catalogType, $codeValue);

        if ($code === null && $name !== null) {
            $code = $this->valueNormalizer->catalogCode($catalogType, $name);
        }

        if ($code === null && $name === null) {
            return null;
        }

        if ($name === null && $code !== null) {
            $existingName = PayrollCatalogItem::query()
                ->ofType($catalogType)
                ->where('code', $code)
                ->value('name');
            $name = is_string($existingName) && $existingName !== '' ? $existingName : $code;
        }

        $item = PayrollCatalogItem::upsertPair($catalogType, $code, $name);

        $resolved = $item?->code;

        return is_string($resolved) && $resolved !== '' ? $resolved : null;
    }

    /**
     * Resuelve o crea la entrada de ficha. `entered_ficha` es true solo en la
     * primera transición a ficha (moved_to_ficha_at null→now o alta nueva).
     *
     * @param  array<string, mixed>  $data
     * @return array{entry: PersonalRequisitionFichaEntry, entered_ficha: bool}
     */
    private function resolveFichaEntry(string $cedula, array $data, ?int $userId): array
    {
        $entry = PersonalRequisitionFichaEntry::query()
            ->where('hired_document', $cedula)
            ->first();

        if ($entry !== null) {
            $enteredFicha = false;
            $attributes = $this->entryNameAttributesFromImport($data, $entry->hired_full_name);

            if ($entry->moved_to_ficha_at === null) {
                $attributes['moved_to_ficha_at'] = now();
                $attributes['moved_to_ficha_by'] = $userId;
                $enteredFicha = true;
            }

            if ($attributes !== []) {
                $entry->update($attributes);
            }

            return [
                'entry' => $entry->fresh(),
                'entered_ficha' => $enteredFicha,
            ];
        }

        $requisitionId = null;
        $code = trim((string) ($data['codigo_requisicion'] ?? ''));

        if ($code !== '') {
            $requisitionId = PersonalRequisition::query()->where('code', $code)->value('id');
        }

        $nameAttributes = $this->entryNameAttributesFromImport($data, $cedula);

        $entry = PersonalRequisitionFichaEntry::query()->create(array_merge([
            'personal_requisition_id' => $requisitionId,
            'hired_document' => $cedula,
            'hired_full_name' => $cedula,
            'moved_to_ficha_at' => now(),
            'moved_to_ficha_by' => $userId,
            'created_by' => $userId,
        ], $nameAttributes));

        return [
            'entry' => $entry,
            'entered_ficha' => true,
        ];
    }

    /**
     * Atributos de identidad para la entrada de ficha. Solo incluye nombre cuando
     * el Excel trae un nombre usable (evita borrar hired_full_name con fila vacía).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function entryNameAttributesFromImport(array $data, ?string $fallbackFullName = null): array
    {
        $nameParts = $this->resolveImportNameParts($data);
        $fullName = $nameParts['full_name'] !== ''
            ? $nameParts['full_name']
            : trim((string) $fallbackFullName);

        if ($fullName === '') {
            return [];
        }

        return [
            'hired_full_name' => $fullName,
            'first_surname' => $nameParts['first_surname'],
            'second_surname' => $nameParts['second_surname'],
            'first_name' => $nameParts['first_name'],
            'second_name' => $nameParts['second_name'],
        ];
    }

    /**
     * Prefiere columnas partido; si faltan, deriva desde `nombre` (plantillas antiguas).
     *
     * @param  array<string, mixed>  $data
     * @return array{full_name: string, first_surname: ?string, second_surname: ?string, first_name: ?string, second_name: ?string}
     */
    private function resolveImportNameParts(array $data): array
    {
        $firstSurname = $this->nameOrNull($data['primer_apellido'] ?? null);
        $secondSurname = $this->nameOrNull($data['segundo_apellido'] ?? null);
        $firstName = $this->nameOrNull($data['primer_nombre'] ?? null);
        $secondName = $this->nameOrNull($data['segundo_nombre'] ?? null);
        $nombre = SpanishNameEncodingFixer::fixPersonName(trim((string) ($data['nombre'] ?? '')));
        $hasParts = $firstSurname !== null || $secondSurname !== null || $firstName !== null || $secondName !== null;

        if ($hasParts) {
            $composed = implode(' ', array_filter(
                [$firstSurname, $secondSurname, $firstName, $secondName],
                fn (?string $part): bool => $part !== null && $part !== '',
            ));

            return [
                'full_name' => $composed !== '' ? $composed : $nombre,
                'first_surname' => $firstSurname,
                'second_surname' => $secondSurname,
                'first_name' => $firstName,
                'second_name' => $secondName,
            ];
        }

        $parsed = EmployeeFichaNameParser::parse($nombre);

        return [
            'full_name' => $parsed['full_name'] !== '' ? $parsed['full_name'] : $nombre,
            'first_surname' => $parsed['first_surname'],
            'second_surname' => $parsed['second_surname'],
            'first_name' => $parsed['first_name'],
            'second_name' => $parsed['second_name'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $payload
     */
    private function seedCatalogPairsFromRow(array $data, array $payload): void
    {
        PayrollCatalogItem::upsertPair('document_type', $payload['document_type'] ?? null, $payload['document_type'] ?? null);
        PayrollCatalogItem::upsertPair('city', $this->stringOrNull($data['codigo_lugar_residencia'] ?? null), $this->stringOrNull($data['lugar_residencia'] ?? null));
        PayrollCatalogItem::upsertPair('city', $this->stringOrNull($data['codigo_ciudad_trabajo'] ?? null), $this->stringOrNull($data['ciudad_trabajo'] ?? null));
        PayrollCatalogItem::upsertPair('position', $this->stringOrNull($data['cargo'] ?? null), $this->stringOrNull($data['nombre_cargo'] ?? null));
        PayrollCatalogItem::upsertPair('cost_center', $this->stringOrNull($data['ccosto'] ?? null), $this->stringOrNull($data['nombre_ccosto'] ?? null));
        PayrollCatalogItem::upsertPair('eps', $this->stringOrNull($data['codigo_eps'] ?? null), $this->stringOrNull($data['nombre_eps'] ?? null));
        PayrollCatalogItem::upsertPair('afp', $this->stringOrNull($data['codigo_afp'] ?? null), $this->stringOrNull($data['nombre_afp'] ?? null));
        // ARP, centro de trabajo y caja se dan de alta en mapPayrollExtraFromImport (código + nombre).
        PayrollCatalogItem::upsertPair('bank', $payload['bank_code'] ?? null, $this->stringOrNull($data['banco'] ?? null));
        PayrollCatalogItem::upsertPair('payment_method', $payload['payment_method_code'] ?? null, $this->stringOrNull($data['forma_pago'] ?? null));
        PayrollCatalogItem::upsertPair('contract_type', $payload['contract_type_code'] ?? null, $this->stringOrNull($data['tipo_contrato'] ?? null));
        PayrollCatalogItem::upsertPair('salary_type', $payload['salary_type_code'] ?? null, $this->stringOrNull($data['tipo_salario'] ?? null));
        // account_type: el import actualiza el valor del perfil, pero NO crea ni modifica el catálogo (es fijo y se administra aparte).
        PayrollCatalogItem::upsertPair('risk_level', $payload['risk_level'] ?? null, $this->stringOrNull($data['nivel_riesgo_arp'] ?? null));
        PayrollCatalogItem::upsertPair('linkage_type', $payload['linkage_type'] ?? null, $this->stringOrNull($data['tipo_vinculacion'] ?? null));
        PayrollCatalogItem::upsertPair('economic_activity', $this->stringOrNull($data['actividad_economica'] ?? null), $this->stringOrNull($data['nombre_actividad_economica'] ?? null));
    }

    private function nameOrNull(mixed $value): ?string
    {
        return SpanishNameEncodingFixer::fixPersonNameOrNull($value);
    }

    private function stringOrNull(mixed $value): ?string
    {
        $value = trim(SpanishNameEncodingFixer::normalizeEncoding((string) ($value ?? '')));

        return $value === '' ? null : $value;
    }

    private function uppercaseOrNull(mixed $value): ?string
    {
        $value = $this->stringOrNull($value);

        return $value === null ? null : UppercaseFormText::uppercaseString($value);
    }

    private function numericOrNull(mixed $value): ?float
    {
        return ColombianCurrencyParser::parse($value);
    }

    private function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            try {
                return Carbon::instance(Date::excelToDateTimeObject((float) $value))->toDateString();
            } catch (\Throwable) {
                return null;
            }
        }

        try {
            return Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
