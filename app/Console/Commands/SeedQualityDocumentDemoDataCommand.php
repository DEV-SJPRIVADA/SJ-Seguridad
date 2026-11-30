<?php

namespace App\Console\Commands;

use Database\Seeders\QualityDocumentDemoSeeder;
use Illuminate\Console\Command;

class SeedQualityDocumentDemoDataCommand extends Command
{
    protected $signature = 'calidad:seed-demo {--force : Ejecutar sin confirmacion}';

    protected $description = 'Carga documentos de prueba en la biblioteca de Gestión Humana (Listados Maestros Calidad)';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Se cargaran/actualizaran documentos de prueba para el area Gestión Humana. ¿Continuar?')) {
            $this->info('Operacion cancelada.');

            return self::SUCCESS;
        }

        $this->call('db:seed', ['--class' => QualityDocumentDemoSeeder::class]);

        return self::SUCCESS;
    }
}
