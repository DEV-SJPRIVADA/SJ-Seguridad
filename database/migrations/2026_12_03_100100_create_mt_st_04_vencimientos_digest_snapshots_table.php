<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Snapshots del digest MT-ST-04: permite enviar solo cuando cambia el conjunto de alertas.
 * Sin unique en snapshot_hash: el mismo hash puede reaparecer tras un estado vacío.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mt_st_04_vencimientos_digest_snapshots')) {
            return;
        }

        Schema::create('mt_st_04_vencimientos_digest_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->string('snapshot_hash', 64)->index();
            $table->unsignedInteger('employees_count')->default(0);
            $table->unsignedInteger('alerts_count')->default(0);
            $table->unsignedInteger('vencidos_count')->default(0);
            $table->unsignedInteger('vencera_count')->default(0);
            $table->boolean('sent')->default(false);
            $table->timestamp('sent_at')->nullable()->index();
            $table->unsignedInteger('recipients_count')->nullable();
            $table->string('reason', 20)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mt_st_04_vencimientos_digest_snapshots');
    }
};
