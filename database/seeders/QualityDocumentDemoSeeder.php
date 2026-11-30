<?php

namespace Database\Seeders;

use App\Models\QualityDocument;
use App\Models\User;
use App\Support\UppercaseFormText;
use Illuminate\Database\Seeder;

/**
 * Datos de prueba para la biblioteca de Listados Maestros Calidad de Gestión Humana.
 * Idempotente: busca por `code` y actualiza la metadata sin duplicar registros.
 */
class QualityDocumentDemoSeeder extends Seeder
{
    /** Area dueña de los documentos de prueba. */
    private const AREA_KEY = 'gestion_humana';

    public function run(): void
    {
        // Usuario publicador: el primer usuario activo del área o un admin del sistema.
        $publisher = User::query()
            ->where('area_key', self::AREA_KEY)
            ->orderBy('id')
            ->value('id');

        $publisher ??= User::query()->orderBy('id')->value('id');

        if ($publisher === null) {
            $this->command?->warn('QualityDocumentDemoSeeder: no hay usuarios para usar como publicador. Se omite.');

            return;
        }

        foreach ($this->documents() as $definition) {
            // Solo los textos libres van en MAYÚSCULAS; las claves técnicas
            // (document_type, process_key, external_url…) se guardan tal cual.
            $attributes = [
                'title' => UppercaseFormText::uppercaseString($definition['title']),
                'code' => $definition['code'],
                'process_key' => $definition['process_key'] ?? 'gestion_humana',
                'document_type' => $definition['document_type'],
                'origin' => $definition['origin'] ?? 'interno',
                'document_status' => $definition['document_status'] ?? 'aprobado',
                'activity_status' => $definition['activity_status'] ?? 'actualizada',
                'storage_type' => $definition['storage_type'] ?? 'digital',
                'current_version' => $definition['current_version'] ?? '01',
                'last_updated_at' => $definition['last_updated_at'],
                'retention_period' => UppercaseFormText::uppercaseString($definition['retention_period'] ?? '5 años'),
                'final_disposition' => UppercaseFormText::uppercaseString($definition['final_disposition'] ?? 'Conservación total'),
                'description' => isset($definition['description'])
                    ? UppercaseFormText::uppercaseString($definition['description'])
                    : null,
                'type' => QualityDocument::TYPE_LINK,
                'external_url' => $definition['external_url'],
                'file_path' => null,
                'original_name' => null,
                'mime_type' => null,
                'file_size' => null,
                'is_active' => $definition['is_active'] ?? true,
                'uploaded_by' => $publisher,
            ];

            $document = QualityDocument::query()->updateOrCreate(
                ['code' => $attributes['code']],
                $attributes,
            );

            // Visibilidad por área: solo Gestión Humana.
            $document->areas()->updateOrCreate(['area_key' => self::AREA_KEY]);
        }

        $this->command?->info('Documentos de prueba de la biblioteca de Gestión Humana cargados: '.count($this->documents()));
    }

    /**
     * Catálogo de documentos de prueba (metadata coherente con los catálogos de config).
     *
     * @return list<array<string, mixed>>
     */
    private function documents(): array
    {
        return [
            [
                'code' => 'GH-PR-001',
                'title' => 'Procedimiento de selección y contratación de personal',
                'document_type' => 'procedimiento',
                'current_version' => '04',
                'last_updated_at' => '2026-09-15',
                'description' => 'Define las etapas de convocatoria, entrevista, verificación y vinculación.',
                'external_url' => 'https://example.com/gh/GH-PR-001.pdf',
            ],
            [
                'code' => 'GH-PR-002',
                'title' => 'Procedimiento de inducción y reinducción',
                'document_type' => 'procedimiento',
                'current_version' => '02',
                'last_updated_at' => '2026-06-30',
                'activity_status' => 'en_proceso',
                'description' => 'Actividades de bienvenida, entrega de dotación y evaluación de inducción.',
                'external_url' => 'https://example.com/gh/GH-PR-002.pdf',
            ],
            [
                'code' => 'GH-FR-010',
                'title' => 'Formato de solicitud de vacaciones',
                'document_type' => 'formato',
                'current_version' => '03',
                'last_updated_at' => '2026-10-02',
                'storage_type' => 'digital_impreso',
                'description' => 'Solicitud de disfrute de vacaciones con visto bueno del jefe inmediato.',
                'external_url' => 'https://example.com/gh/GH-FR-010.pdf',
            ],
            [
                'code' => 'GH-FR-011',
                'title' => 'Formato de permiso laboral remunerado',
                'document_type' => 'formato',
                'current_version' => '01',
                'last_updated_at' => '2026-03-18',
                'storage_type' => 'impreso',
                'description' => 'Registro de permisos por calamidad, citas médicas y asuntos personales.',
                'external_url' => 'https://example.com/gh/GH-FR-011.pdf',
            ],
            [
                'code' => 'GH-PL-001',
                'title' => 'Plan anual de capacitación 2026',
                'document_type' => 'plan',
                'current_version' => '01',
                'last_updated_at' => '2026-01-20',
                'document_status' => 'aprobado',
                'description' => 'Cronograma de formación por cargo y presupuesto asignado.',
                'external_url' => 'https://example.com/gh/GH-PL-001.pdf',
            ],
            [
                'code' => 'GH-IN-005',
                'title' => 'Instructivo de uso del aplicativo de marcación',
                'document_type' => 'instructivo',
                'current_version' => '02',
                'last_updated_at' => '2026-08-11',
                'origin' => 'externo',
                'description' => 'Paso a paso para registro de novedades y consulta de horarios.',
                'external_url' => 'https://example.com/gh/GH-IN-005.pdf',
            ],
            [
                'code' => 'GH-MN-001',
                'title' => 'Manual de funciones y competencias laborales',
                'document_type' => 'manual',
                'current_version' => '07',
                'last_updated_at' => '2026-11-05',
                'activity_status' => 'actualizada',
                'description' => 'Descripción de cargos, requisitos y competencias por proceso.',
                'external_url' => 'https://example.com/gh/GH-MN-001.pdf',
            ],
            [
                'code' => 'GH-CA-003',
                'title' => 'Caracterización del proceso de Gestión Humana',
                'document_type' => 'caracterizacion',
                'current_version' => '02',
                'last_updated_at' => '2026-05-22',
                'document_status' => 'revision',
                'activity_status' => 'pendiente',
                'description' => 'Objetivo, alcance, proveedores, entradas y salidas del proceso.',
                'external_url' => 'https://example.com/gh/GH-CA-003.pdf',
            ],
            [
                'code' => 'GH-PC-014',
                'title' => 'Perfil de cargo — Analista de selección',
                'document_type' => 'perfil_cargo',
                'current_version' => '01',
                'last_updated_at' => '2026-02-09',
                'description' => 'Requisitos de formación, experiencia y funciones del cargo.',
                'external_url' => 'https://example.com/gh/GH-PC-014.pdf',
            ],
            [
                'code' => 'GH-PC-015',
                'title' => 'Perfil de cargo — Auxiliar de Gestión Humana',
                'document_type' => 'perfil_cargo',
                'current_version' => '01',
                'last_updated_at' => '2026-02-09',
                'description' => 'Requisitos de formación, experiencia y funciones del cargo.',
                'external_url' => 'https://example.com/gh/GH-PC-015.pdf',
            ],
            [
                'code' => 'GH-PO-001',
                'title' => 'Política de seguridad y salud en el trabajo',
                'document_type' => 'politica',
                'current_version' => '03',
                'last_updated_at' => '2026-07-14',
                'storage_type' => 'digital_impreso',
                'description' => 'Compromisos de la organización con el bienestar de los colaboradores.',
                'external_url' => 'https://example.com/gh/GH-PO-001.pdf',
            ],
            [
                'code' => 'GH-PR-003',
                'title' => 'Procedimiento de desvinculación de personal',
                'document_type' => 'procedimiento',
                'current_version' => '05',
                'last_updated_at' => '2026-10-28',
                'description' => 'Paz y salvo, liquidación y entrevista de retiro.',
                'external_url' => 'https://example.com/gh/GH-PR-003.pdf',
            ],
            [
                'code' => 'GH-FO-021',
                'title' => 'Formulario de afiliación a caja de compensación',
                'document_type' => 'formulario',
                'current_version' => '02',
                'last_updated_at' => '2026-04-07',
                'description' => 'Datos del colaborador y beneficiarios para la afiliación.',
                'external_url' => 'https://example.com/gh/GH-FO-021.pdf',
            ],
            [
                'code' => 'GH-IG-001',
                'title' => 'Indicador de gestión — Rotación de personal',
                'document_type' => 'indicador_gestion',
                'current_version' => '01',
                'last_updated_at' => '2026-11-12',
                'document_status' => 'elaboracion',
                'activity_status' => 'en_proceso',
                'description' => 'Fórmula, meta y frecuencia de medición de la rotación.',
                'external_url' => 'https://example.com/gh/GH-IG-001.pdf',
            ],
            [
                'code' => 'GH-RG-004',
                'title' => 'Reglamento interno de trabajo',
                'document_type' => 'reglamento',
                'current_version' => '06',
                'last_updated_at' => '2026-01-31',
                'origin' => 'externo',
                'storage_type' => 'digital_impreso',
                'description' => 'Normas de convivencia, horarios y deberes de los colaboradores.',
                'external_url' => 'https://example.com/gh/GH-RG-004.pdf',
            ],
            [
                'code' => 'GH-PR-004',
                'title' => 'Procedimiento de pago de nómina',
                'document_type' => 'procedimiento',
                'current_version' => '03',
                'last_updated_at' => '2026-08-26',
                // Documento inactivo para probar el filtro/estado en administración.
                'is_active' => false,
                'description' => 'Cierre de novedades, liquidación y dispersión bancaria.',
                'external_url' => 'https://example.com/gh/GH-PR-004.pdf',
            ],
        ];
    }
}
