<?php

namespace App\Console\Commands;

use App\Services\GestionHumana\MtSt04VencimientosNotificationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('mt_st_04:send-vencimientos-digest
    {--date= : Fecha de referencia (Y-m-d) en zona America/Bogota}
    {--dry-run : Mostrar si enviaría, sin enviar ni guardar snapshot}
    {--force : Reenviar aunque no haya cambio en el listado}')]
#[Description('Envía el digest de exámenes VENCERA/VENCIDO de MT-ST-04 solo si cambió el listado')]
class SendMtSt04VencimientosDigestCommand extends Command
{
    public function handle(MtSt04VencimientosNotificationService $service): int
    {
        $asOf = $this->resolveReferenceDate();
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        $result = $service->sendDigest($asOf, dryRun: $dryRun, force: $force);

        $this->line(sprintf(
            'Fecha %s · %d empleado(s) · %d examen(es) · %d vencido(s) · %d por vencer.',
            $asOf->toDateString(),
            $result['employees'],
            $result['alerts'],
            $result['vencidos'],
            $result['vencera'],
        ));

        if ($result['truncated']) {
            $this->warn('Hay más empleados que el tope del correo; se resumirá el resto en una nota.');
        }

        $hashStatus = $result['changed'] ? 'cambió' : 'sin cambios';
        $this->line("Hash del listado: {$hashStatus}.");

        if ($result['reason'] === 'mail_failed') {
            $this->error('Fallo el envío del digest; no se guardó snapshot (se reintentará en la próxima corrida).');

            return self::FAILURE;
        }

        if ($result['sent']) {
            $this->info("Digest enviado (motivo: {$result['reason']}).");

            return self::SUCCESS;
        }

        if ($result['would_send']) {
            $this->info("Dry-run: el digest se enviaría (motivo: {$result['reason']}).");

            return self::SUCCESS;
        }

        if ($result['reason'] === 'empty') {
            $this->info('Sin alertas: no se envía correo.');

            return self::SUCCESS;
        }

        $this->info('Sin cambios en el listado de alertas: no se envía correo.');

        return self::SUCCESS;
    }

    private function resolveReferenceDate(): Carbon
    {
        $timezone = (string) config('mt_st_04.timezone', 'America/Bogota');
        $dateOption = trim((string) $this->option('date'));

        if ($dateOption !== '') {
            return Carbon::parse($dateOption, $timezone)->startOfDay();
        }

        return Carbon::today($timezone)->startOfDay();
    }
}
