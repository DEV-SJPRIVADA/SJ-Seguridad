<x-mail::message>
@php
    // Escapa pipes para que el texto no rompa la tabla Markdown.
    $cell = static fn (?string $value): string => str_replace(
        ['|', "\r\n", "\n", "\r"],
        ['\|', ' ', ' ', ' '],
        trim((string) $value),
    );

    // Texto de celda de examen: ESTADO · dd/mm/yy · hace/en N días (o guion si no aplica).
    $examCell = static function (?array $exam) use ($cell): string {
        if ($exam === null) {
            return '—';
        }

        return $cell(sprintf(
            '%s · %s · %s',
            $exam['estado'],
            \App\Support\DisplayDate::date($exam['fecha_vencimiento']),
            $exam['days_label'],
        ));
    };

    $vencidos = array_values(array_filter($employees, static fn (array $row): bool => $row['worst_state'] === 'VENCIDO'));
    $porVencer = array_values(array_filter($employees, static fn (array $row): bool => $row['worst_state'] !== 'VENCIDO'));
@endphp

# MT-ST-04 — exámenes por vencer o vencidos

Fecha de referencia: **{{ \App\Support\DisplayDate::date($asOf) }}**

**{{ $totalEmployees }}** empleado(s) con **{{ $alertsCount }}** examen(es) en alerta:
**{{ $vencidosCount }}** vencido(s) y **{{ $venceraCount }}** por vencer.
Motivo del envío: **{{ $reasonLabel }}**.

@if ($vencidosCount > 0)
## Vencidos ({{ $vencidosCount }} {{ $vencidosCount === 1 ? 'empleado' : 'empleados' }})

<x-mail::table>
| Cédula | Empleado | Cargo | Ciudad | Psicofísico (armas) | Psicosensométrico (vial) |
| --- | --- | --- | --- | --- | --- |
@foreach ($vencidos as $employee)
| {{ $cell($employee['document_number']) }} | {{ $cell($employee['full_name']) }} | {{ $cell($employee['position_name']) }} | {{ $cell($employee['city']) }} | {{ $examCell($employee['psicofisico']) }} | {{ $examCell($employee['psicosensometrico']) }} |
@endforeach
</x-mail::table>
@endif

@if ($venceraCount > 0)
## Por vencer ({{ $venceraCount }} {{ $venceraCount === 1 ? 'empleado' : 'empleados' }})

<x-mail::table>
| Cédula | Empleado | Cargo | Ciudad | Psicofísico (armas) | Psicosensométrico (vial) |
| --- | --- | --- | --- | --- | --- |
@foreach ($porVencer as $employee)
| {{ $cell($employee['document_number']) }} | {{ $cell($employee['full_name']) }} | {{ $cell($employee['position_name']) }} | {{ $cell($employee['city']) }} | {{ $examCell($employee['psicofisico']) }} | {{ $examCell($employee['psicosensometrico']) }} |
@endforeach
</x-mail::table>
@endif

@if ($truncated)
<x-mail::panel>
Este correo muestra los primeros **{{ $maxEmailEmployees }}** empleados de **{{ $totalEmployees }}** con alertas. Consulte la matriz completa para ver el resto.
</x-mail::panel>
@endif

<x-mail::button :url="$matrizUrl">
Abrir matriz MT-ST-04
</x-mail::button>

Correo automático de {{ config('app.name') }}. Se envía solo cuando cambia el listado de exámenes VENCERA/VENCIDO; los destinatarios se administran en **Administración → Configuración de notificaciones**.
</x-mail::message>
