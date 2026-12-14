<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleAndPermissionSeeder::class,
            RequisitionParameterSeeder::class,
            SupplySiteSeeder::class,
            SupplyProductSeeder::class,
            IndicadorSeeder::class,
            DashboardWeightSeeder::class,
            CommercialMatrixCatalogSeeder::class,
            WordDocumentTypeSeeder::class,
            NominaParametrosSeeder::class,
            NominaFestivosSeeder::class,
            NominaTiposNovedadSeeder::class,
            NominaEmpleadoPruebaSeeder::class,
        ]);
    }
}
