import './bootstrap';
import Alpine from 'alpinejs';
import searchableSelect from './components/searchable-select';
import appSidebar from './components/app-sidebar';
import confirmDeleteModal from './confirm-delete';
import fichaTerminateNovedades from './components/ficha-terminate-novedades';
import matrixBuilder from './components/matrix-builder';
import matrixSignaturePad from './components/matrix-signature-pad';
import matrixSubmissionForm from './components/matrix-submission-form';
// Programación mensual de turnos de nómina (grilla + modal por día).
import nominaTurnosGrid from './components/nomina-turnos-grid';
// Detalle de una liquidación guardada (modal del histórico).
import nominaLiquidacionDetalle from './components/nomina-liquidacion-detalle';
// Parámetros: pestañas y edición de una vigencia registrada.
import nominaParametros from './components/nomina-parametros';

window.Alpine = Alpine;
Alpine.data('searchableSelect', searchableSelect);
Alpine.data('appSidebar', appSidebar);
Alpine.data('confirmDeleteModal', confirmDeleteModal);
// Aviso en vivo del cruce con novedades MT-GH-04 al desvincular en Ficha.
Alpine.data('fichaTerminateNovedades', fichaTerminateNovedades);
// Constructor visual y firma de las matrices dinámicas.
Alpine.data('matrixBuilder', matrixBuilder);
Alpine.data('matrixSignaturePad', matrixSignaturePad);
// Formulario de registro: consulta a Ficha, condicionales y campo tabla.
Alpine.data('matrixSubmissionForm', matrixSubmissionForm);
Alpine.data('nominaTurnosGrid', nominaTurnosGrid);
Alpine.data('nominaLiquidacionDetalle', nominaLiquidacionDetalle);
Alpine.data('nominaParametros', nominaParametros);
Alpine.start();
