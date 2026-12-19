<?php

namespace Database\Seeders;

use App\Services\DirectorioEmpresas;
use Database\Seeders\Concerns\InsertaFilasConIdFijo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Datos reales de la empresa usuaria (Antonella Tours, Chimbote), válidos en cualquier entorno.
 *
 * Las cuentas 101–103 solo existen para firmar las reseñas publicadas de la agencia que carga
 * CatalogoSeeder: están inactivas y sin contraseña, así que no pueden iniciar sesión. Las cuentas del
 * personal de la empresa no se crean aquí; las registra el administrador desde el panel.
 *
 * El logo (recursos/antonella-tours-logo.png) se copia al disco de logos (EMPRESAS_DISCO: local, o Cloud
 * Storage en la nube) solo si la empresa no tiene uno o si su archivo se perdió: nunca reemplaza el que el
 * administrador subió desde el panel.
 */
class EmpresaSeeder extends Seeder
{
    use InsertaFilasConIdFijo;

    public const int ORGANIZACION_ID = 1;

    /** Datos reales que la empresa entregó para la plataforma. */
    public const string RUC = '10282882979';

    public const string WHATSAPP = '51963959565';

    public const string CORREO = 'antonellatourschimbote@gmail.com';

    public const string LOGO = __DIR__.'/recursos/antonella-tours-logo.png';

    /** Las mismas reglas que el formulario de «Mi empresa» (ConfiguracionEmpresaRequest). */
    private const array TIPOS_LOGO = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    private const int BYTES_MAXIMOS_LOGO = 1024 * 1024;

    private const int LADO_MAXIMO_LOGO = 1024;

    public function run(): void
    {
        $organizacion = [
            'id' => self::ORGANIZACION_ID,
            'nombre' => 'Antonella Tours',
            'ruc' => self::RUC,
            'slug' => 'antonella-tours',
            'idioma' => 'es',
            'color_primario' => '#16734f',
            'whatsapp' => self::WHATSAPP,
            'correo_contacto' => self::CORREO,
            'tipo' => 'agencia_viajes',
            'descripcion' => 'Agencia de viajes y turismo de Chimbote (Áncash) desde 2002: tours locales, paquetes nacionales y viajes de promoción escolar.',
            'estado' => 'activo',
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $autoresResenas = [];
        foreach ([101 => ['Isabel', 'G.'], 102 => ['Sumaq', 'W.'], 103 => ['Marcos', 'A.']] as $id => [$nombre, $apellido]) {
            $autoresResenas[] = [
                'id' => $id,
                'organizacion_id' => null,
                'nombre' => $nombre,
                'apellido' => $apellido,
                'email' => "resena-{$id}@antonellatours.invalid",
                'password' => null,
                'rol' => 'turista',
                'estado' => 'inactivo',
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::transaction(function () use ($organizacion, $autoresResenas): void {
            DB::statement('LOCK TABLE organizaciones, usuarios IN SHARE ROW EXCLUSIVE MODE');

            $this->insertarConIdFijo('organizaciones', 'nombre', [$organizacion]);
            $this->insertarConIdFijo('usuarios', 'email', $autoresResenas);
            $this->completarDatosDeContacto();
        });

        $this->cargarLogo(self::LOGO);
    }

    /**
     * En una base cargada antes de que existieran estos datos, completa el RUC y el contacto de la empresa.
     * Solo rellena lo que falta: nunca reemplaza lo que el administrador ya cambió desde el panel.
     */
    private function completarDatosDeContacto(): void
    {
        foreach (['ruc' => self::RUC, 'whatsapp' => self::WHATSAPP, 'correo_contacto' => self::CORREO] as $columna => $valor) {
            DB::table('organizaciones')->where('id', self::ORGANIZACION_ID)->whereNull($columna)
                ->update([$columna => $valor, 'updated_at' => now()]);
        }
        app(DirectorioEmpresas::class)->olvidar();
    }

    /**
     * Guarda el logo si la empresa no tiene uno o si el archivo de su `logo_ruta` ya no existe. El nombre
     * sale del contenido: repetir el seeder no deja copias.
     */
    public function cargarLogo(string $archivo, int $organizacion = self::ORGANIZACION_ID): void
    {
        $disco = Storage::disk(config('app.empresas_disco'));
        $actual = DB::table('organizaciones')->where('id', $organizacion)->value('logo_ruta');
        if ($actual !== null && $disco->exists($actual)) {
            return;
        }

        $extension = $this->validarLogo($archivo);
        $contenido = file_get_contents($archivo);
        $ruta = $actual ?? 'empresas/'.$organizacion.'/logo-'.substr(hash('sha256', $contenido), 0, 24).'.'.$extension;
        if (! $disco->put($ruta, $contenido)) {
            throw new RuntimeException("No se pudo guardar el logo en el disco de empresas ({$ruta}).");
        }

        DB::table('organizaciones')->where('id', $organizacion)->update(['logo_ruta' => $ruta, 'updated_at' => now()]);
        app(DirectorioEmpresas::class)->olvidar();
    }

    /** @return string Extensión según el tipo real del archivo. */
    private function validarLogo(string $archivo): string
    {
        $imagen = is_file($archivo) ? @getimagesize($archivo) : false;
        $extension = $imagen === false ? null : (self::TIPOS_LOGO[$imagen['mime']] ?? null);

        if ($extension === null || filesize($archivo) > self::BYTES_MAXIMOS_LOGO
            || $imagen[0] > self::LADO_MAXIMO_LOGO || $imagen[1] > self::LADO_MAXIMO_LOGO) {
            throw new RuntimeException('El logo del seeder ('.basename($archivo).') debe ser PNG, JPG o WebP, de hasta 1 MB y 1024×1024 px.');
        }

        return $extension;
    }
}
