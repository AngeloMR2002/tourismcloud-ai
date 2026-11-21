<?php

namespace Tests;

abstract class PreferenciasPostgresTestCase extends ItineraryPostgresTestCase
{
    protected const string PROPIA = '/api/turista/preferencias/mia';

    protected const string ADMIN = '/api/admin/preferencias';

    protected const string RECIENTES = '/api/proveedor/preferencias/recientes';

    protected function datos(array $cambios = []): array
    {
        return array_replace([
            'presupuesto_max' => '500.50',
            'dias_disponibles' => 3,
            'hora_inicio_preferida' => '08:00',
            'hora_fin_preferida' => '18:00',
        ], $cambios);
    }
}
