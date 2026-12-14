<?php

namespace App\Providers;

use App\Models\DevelopmentRequest;
use App\Models\Matrices\Matrix;
use App\Models\PersonalRequisition;
use App\Models\PurchaseRequest;
use App\Models\QualityDocument;
use App\Models\SupplyRequest;
use App\Models\User;
use App\Policies\DevelopmentRequestPolicy;
use App\Policies\Matrices\MatrixPolicy;
use App\Policies\PersonalRequisitionPolicy;
use App\Policies\PurchaseRequestPolicy;
use App\Policies\QualityDocumentPolicy;
use App\Policies\SupplyRequestPolicy;
use App\Services\Access\NominaAccessService;
use App\Services\Navigation\NavigationResolver;
use App\Support\WordTempDirectory;
use BladeUI\Icons\Factory;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use PhpOffice\PhpWord\Settings;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->callAfterResolving(Factory::class, function (Factory $factory): void {
            $factory->add('remix', [
                'path' => resource_path('svg/remix'),
                'prefix' => 'ri',
            ]);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::defaultView('vendor.pagination.sj');

        // PhpWord: temp escribible (framework/cache u otros fallbacks) y escape XML.
        try {
            Settings::setTempDir(WordTempDirectory::path());
        } catch (\Throwable) {
            // No tumbar el boot: el renderer volverá a resolver al generar.
        }
        Settings::setOutputEscapingEnabled(true);

        Gate::before(function (User $user, string $ability): ?bool {
            // Dejar que la policy evalúe reglas de negocio (ej. hilo cerrado si Compras completó).
            if (in_array($ability, ['system.view.audit', 'comment'], true)) {
                return null;
            }

            if ($user->hasRole('super-admin')) {
                return true;
            }

            return null;
        });

        Gate::policy(QualityDocument::class, QualityDocumentPolicy::class);
        Gate::policy(SupplyRequest::class, SupplyRequestPolicy::class);
        Gate::policy(PersonalRequisition::class, PersonalRequisitionPolicy::class);
        Gate::policy(PurchaseRequest::class, PurchaseRequestPolicy::class);
        Gate::policy(DevelopmentRequest::class, DevelopmentRequestPolicy::class);
        Gate::policy(Matrix::class, MatrixPolicy::class);

        Gate::define('nomina.access', fn (User $user): bool => app(NominaAccessService::class)->canView($user));
        Gate::define('nomina.calcular', fn (User $user): bool => app(NominaAccessService::class)->canValidate($user));
        Gate::define('nomina.parametros', fn (User $user): bool => app(NominaAccessService::class)->canEditParameters($user));
        Gate::define('nomina.exportar', fn (User $user): bool => app(NominaAccessService::class)->canExport($user));

        Route::bind('supply_request', function (string $value, $route) {
            $query = SupplyRequest::query()->whereKey($value);

            $routeName = (string) $route->getName();
            // Calidad (Por aprobar) y Compras trabajan suministros de todas las áreas.
            $isCrossAreaRoute = str_starts_with($routeName, 'supplies.approved.')
                || str_starts_with($routeName, 'supplies.approval.')
                || str_starts_with($routeName, 'purchase-requests.processing.')
                || str_starts_with($routeName, 'purchase-requests.orders.');

            if (! $isCrossAreaRoute) {
                $query->where('area_key', (string) $route->parameter('module'));
            }

            return $query->firstOrFail();
        });

        // Morph map explícito para source_type en PurchaseOrder (FEAT-047).
        Relation::morphMap([
            'purchase_request' => PurchaseRequest::class,
            'supply_request' => SupplyRequest::class,
        ]);

        View::composer(['layouts.app', 'layouts.navigation'], function ($view): void {
            $view->with(app(NavigationResolver::class)->resolve());
        });
    }
}
