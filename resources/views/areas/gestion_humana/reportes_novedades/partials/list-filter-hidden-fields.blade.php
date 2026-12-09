{{-- Reinyecta mes/quincena y demás filtros del listado en POST para conservar el periodo tras mutaciones. --}}
<template x-for="(value, key) in activeFilterQuery" :key="'rn-list-filter-' + key">
    <input type="hidden" :name="key" :value="value">
</template>