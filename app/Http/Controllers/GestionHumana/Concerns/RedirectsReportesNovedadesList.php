<?php

namespace App\Http\Controllers\GestionHumana\Concerns;

use App\Support\ReportesNovedadesPeriodFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait RedirectsReportesNovedadesList
{
    protected function redirectToReportesNovedadesIndex(Request $request, string $routeName): RedirectResponse
    {
        return redirect()->route(
            $routeName,
            ReportesNovedadesPeriodFilter::redirectParamsFromRequest($request)
        );
    }
}
