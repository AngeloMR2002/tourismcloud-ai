<?php

use App\Auth\IdentidadVerificada;
use App\Modules\Itinerarios\Models\Itinerario;
use App\Modules\Itinerarios\Services\CatalogoItinerarios;
use App\Modules\Itinerarios\Services\EscrituraItems;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$datos = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$conexion = $datos['conexion'];

if (($conexion['database'] ?? null) !== 'tourism_itinerary_test'
    || preg_match('/\Aitinerary_test_[a-f0-9]{16}\z/', $conexion['search_path'] ?? '') !== 1) {
    exit(1);
}

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['database.default' => 'pgsql', 'database.connections.pgsql' => $conexion]);
DB::purge('pgsql');
DB::selectOne("SELECT set_config('application_name', ?, false)", [$datos['nombre']]);

$catalogo = new class extends CatalogoItinerarios
{
    public function __construct() {}

    public function entidad(string $tipo, string $id, string $destino, IdentidadVerificada $identidad): ?array
    {
        return ['precio' => null, 'horarios' => []];
    }
};

try {
    (new EscrituraItems($catalogo))->guardar(Itinerario::findOrFail($datos['itinerario']), [
        'itinerario_dia_id' => $datos['dia'], 'entidad_tipo' => 'establecimiento', 'entidad_id' => '9',
        'hora_inicio' => '10:30', 'hora_fin' => '11:30', 'costo_estimado' => '10.00',
    ], new IdentidadVerificada('42', 'turista', 'activo'));
} catch (ValidationException $error) {
    echo json_encode($error->errors(), JSON_THROW_ON_ERROR);
    exit(0);
}

exit(2);
