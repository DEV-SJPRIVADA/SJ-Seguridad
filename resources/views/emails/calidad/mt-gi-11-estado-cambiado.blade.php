<x-mail::message>
# Actualización de su solicitud MT-GI-11

El estado de su solicitud de estandarización de documento en **{{ config('app.name') }}** ha cambiado.

<x-mail::panel>
**Consecutivo:** {{ $solicitud->consecutivo }}  
**Documento:** {{ $solicitud->nombre_documento }}  
**Tipo de documento:** {{ $solicitud->tipoDocumento?->name ?? '—' }}  
**Tipo de solicitud:** {{ $solicitud->tipoSolicitud?->name ?? '—' }}  
**Proceso:** {{ $solicitud->proceso?->name ?? '—' }}  
**Estado anterior:** {{ $estadoAnterior }}  
**Estado nuevo:** {{ $estadoNuevo }}  
**Fecha de solicitud:** {{ $fechaSolicitud }}
</x-mail::panel>

<x-mail::button :url="$url">
Ver solicitud
</x-mail::button>

Puede consultar el detalle en el tablero **Calidad → MT-GI-11 → Matriz**.

Atentamente,  
Sistema de Notificaciones **{{ config('app.name') }}**
</x-mail::message>
