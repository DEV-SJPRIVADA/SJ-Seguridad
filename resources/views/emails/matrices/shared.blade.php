<x-mail::message>
# Te compartieron una matriz

**{{ $sharedBy }}** te compartió la matriz **{{ $matrix->name }}**@if ($matrix->code) (`{{ $matrix->code }}`)@endif en {{ config('app.name') }}.

<x-mail::panel>
**Matriz:** {{ $matrix->name }}  
@if ($matrix->description)
**Descripción:** {{ $matrix->description }}  
@endif
@if ($matrix->code)
**Código:** {{ $matrix->code }}  
@endif
**Compartida por:** {{ $sharedBy }}
</x-mail::panel>

<x-mail::button :url="$url">
Abrir la matriz
</x-mail::button>

Según los permisos que te asignaron, podrás registrar datos, consultar los registros propios o ver los de todos.

Atentamente,  
Sistema de Notificaciones **{{ config('app.name') }}**
</x-mail::message>
