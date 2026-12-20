<?php

namespace App\Http\Requests\Nomina;

/**
 * Edición de una vigencia de parámetros ya registrada.
 *
 * Reutiliza las reglas del alta; la validación de fecha duplicada ya ignora
 * la fila que se está editando (`parametroEnEdicion()`).
 */
class UpdateParametroNominaRequest extends StoreParametroNominaRequest {}
