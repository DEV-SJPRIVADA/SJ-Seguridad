<?php

namespace App\Services\Nomina;

use App\Services\Audit\SystemAuditService;

/**
 * Wrapper de auditoría del módulo Nómina.
 *
 * Fija module/area del módulo transversal y evita repetirlos en cada llamada.
 */
class NominaAuditService
{
    private const MODULE = 'nomina';

    public function __construct(
        private readonly SystemAuditService $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function calcular(string $action, array $metadata, ?int $userId = null): void
    {
        $this->audit->logEvent(
            module: self::MODULE,
            eventType: 'nomina',
            action: $action,
            metadata: $metadata,
            userId: $userId,
        );
    }

    /**
     * Registra una mutación de datos del módulo (empleados, turnos, novedades).
     *
     * @param  array<string, mixed>  $metadata
     */
    public function registro(string $entidad, string $action, array $metadata, ?int $userId = null): void
    {
        $this->audit->logEvent(
            module: self::MODULE,
            eventType: 'nomina_'.$entidad,
            action: $action,
            metadata: $metadata,
            userId: $userId,
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function parametros(string $action, array $metadata, ?int $userId = null): void
    {
        $this->audit->logEvent(
            module: self::MODULE,
            eventType: 'nomina_parametros',
            action: $action,
            metadata: $metadata,
            userId: $userId,
        );
    }
}
