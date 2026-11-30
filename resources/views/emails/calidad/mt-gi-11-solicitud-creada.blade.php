<x-mail::message>
# Nueva solicitud de estandarización de documento

Se registró una solicitud **MT-GI-11** en **{{ config('app.name') }}** que requiere gestión de Calidad.

<x-mail::panel>
**Consecutivo:** {{ $solicitud->consecutivo }}  
**Documento:** {{ $solicitud->nombre_documento }}  
**Tipo de documento:** {{ $solicitud->tipoDocumento?->name ?? '—' }}  
**Tipo de solicitud:** {{ $solicitud->tipoSolicitud?->name ?? '—' }}  
**Proceso:** {{ $solicitud->proceso?->name ?? '—' }}  
**Responsable del proceso:** {{ $solicitud->responsable_proceso }} ({{ $solicitud->cargoResponsable?->name ?? '—' }})  
**Estado actual:** {{ $solicitud->estado?->name ?? 'Sin estado' }}  
**Fecha de solicitud:** {{ $fechaSolicitud }}  
**Solicitado por:** {{ $solicitud->solicitanteLabel() }}
</x-mail::panel>

**Justificación**

{{ $solicitud->justificacion }}

<x-mail::button :url="$url">
Ver solicitud
</x-mail::button>

Si el enlace no abre la vista esperada, ingrese al tablero **Calidad → MT-GI-11 → Matriz** con su usuario.

Atentamente,  
Sistema de Notificaciones **{{ config('app.name') }}**
</x-mail::message>
