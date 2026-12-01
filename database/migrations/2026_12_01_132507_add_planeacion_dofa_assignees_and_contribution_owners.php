<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DOFA institucional: asignados que diligencian y dueño de cada aporte
 * (líneas, objetivos, estrategias). Compatible MySQL 8 y sqlite.
 */
return new class extends Migration
{
    public function up(): void
    {
        $isSqlite = Schema::getConnection()->getDriverName() === 'sqlite';

        Schema::create('quality_planning_dofa_assignees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dofa_id')->constrained('quality_planning_dofas')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['dofa_id', 'user_id'], 'qp_dofa_assignees_unique');
            $table->index('user_id', 'qp_dofa_assignees_user_index');
        });

        $this->addCreatedByColumn('quality_planning_dofa_items', $isSqlite);
        $this->addCreatedByColumn('quality_planning_objectives', $isSqlite);
        $this->addCreatedByColumn('quality_planning_strategies', $isSqlite);

        // Filas de prueba: el aporte hereda el creador de la cabecera del DOFA.
        $this->backfillCreatedByFromDofa('quality_planning_dofa_items');
        $this->backfillCreatedByFromDofa('quality_planning_objectives');
        $this->backfillStrategiesCreatedBy();
    }

    public function down(): void
    {
        $isSqlite = Schema::getConnection()->getDriverName() === 'sqlite';

        $this->dropCreatedByColumn('quality_planning_strategies', $isSqlite);
        $this->dropCreatedByColumn('quality_planning_objectives', $isSqlite);
        $this->dropCreatedByColumn('quality_planning_dofa_items', $isSqlite);

        Schema::dropIfExists('quality_planning_dofa_assignees');
    }

    private function addCreatedByColumn(string $table, bool $isSqlite): void
    {
        Schema::table($table, function (Blueprint $blueprint) use ($isSqlite): void {
            if ($isSqlite) {
                $blueprint->unsignedBigInteger('created_by_user_id')->nullable();

                return;
            }

            $blueprint->foreignId('created_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    private function dropCreatedByColumn(string $table, bool $isSqlite): void
    {
        Schema::table($table, function (Blueprint $blueprint) use ($isSqlite): void {
            if (! $isSqlite) {
                $blueprint->dropForeign(['created_by_user_id']);
            }

            $blueprint->dropColumn('created_by_user_id');
        });
    }

    private function backfillCreatedByFromDofa(string $table): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement("
                UPDATE {$table}
                SET created_by_user_id = (
                    SELECT created_by_user_id
                    FROM quality_planning_dofas
                    WHERE quality_planning_dofas.id = {$table}.dofa_id
                )
                WHERE created_by_user_id IS NULL
            ");

            return;
        }

        DB::table($table)
            ->whereNull("{$table}.created_by_user_id")
            ->join('quality_planning_dofas', 'quality_planning_dofas.id', '=', "{$table}.dofa_id")
            ->update(["{$table}.created_by_user_id" => DB::raw('quality_planning_dofas.created_by_user_id')]);
    }

    private function backfillStrategiesCreatedBy(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('
                UPDATE quality_planning_strategies
                SET created_by_user_id = (
                    SELECT created_by_user_id
                    FROM quality_planning_objectives
                    WHERE quality_planning_objectives.id = quality_planning_strategies.objective_id
                )
                WHERE created_by_user_id IS NULL
            ');

            return;
        }

        DB::table('quality_planning_strategies')
            ->whereNull('quality_planning_strategies.created_by_user_id')
            ->join('quality_planning_objectives', 'quality_planning_objectives.id', '=', 'quality_planning_strategies.objective_id')
            ->update(['quality_planning_strategies.created_by_user_id' => DB::raw('quality_planning_objectives.created_by_user_id')]);
    }
};
