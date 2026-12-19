<?php

namespace App\Services;

use App\Modules\Usuarios\Models\Organizacion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Empresas activas que tienen portal. Se guardan en caché unos minutos para no consultar la base en
 * cada página; guardar la configuración, cambiar el estado o el plan de una empresa vacía la caché.
 *
 * La personalización del portal (logo y color) es del plan Pro: sin Pro vigente, el portal usa la apariencia de la
 * plataforma. El plan se evalúa en cada petición, así que el vencimiento rige aunque la caché siga vigente.
 */
class DirectorioEmpresas
{
    private const string CLAVE = 'portal:empresas:v2';

    private const int SEGUNDOS = 600;

    public function porSlug(string $slug): ?EmpresaPortal
    {
        return $this->activas()->first(fn (EmpresaPortal $empresa): bool => $empresa->slug === $slug);
    }

    public function porId(int $id): ?EmpresaPortal
    {
        return $this->activas()->first(fn (EmpresaPortal $empresa): bool => $empresa->id === $id);
    }

    /** @return Collection<int, EmpresaPortal> */
    public function activas(): Collection
    {
        /** @var list<array<string, mixed>> $filas */
        $filas = Cache::remember(self::CLAVE, self::SEGUNDOS, fn (): array => Organizacion::query()
            ->where('estado', 'activo')
            ->orderBy('nombre')
            ->get(['id', 'slug', 'nombre', 'descripcion', 'idioma', 'color_primario', 'whatsapp', 'correo_contacto', 'logo_ruta', 'plan', 'plan_vence_el'])
            ->map(fn (Organizacion $organizacion): array => [
                ...$organizacion->only(['id', 'slug', 'nombre', 'descripcion', 'idioma', 'color_primario', 'whatsapp', 'correo_contacto', 'logo_ruta', 'plan']),
                'plan_vence_el' => $organizacion->plan_vence_el?->toDateString(),
            ])
            ->all());

        return collect($filas)->map(function (array $fila): EmpresaPortal {
            $personaliza = (new Organizacion(['plan' => $fila['plan'], 'plan_vence_el' => $fila['plan_vence_el']]))->planVigente() === 'pro';

            return new EmpresaPortal(
                (int) $fila['id'], $fila['slug'], $fila['nombre'], $fila['descripcion'], $fila['idioma'],
                $personaliza ? $fila['color_primario'] : null, $fila['whatsapp'], $fila['correo_contacto'],
                $personaliza ? $fila['logo_ruta'] : null,
            );
        });
    }

    public function olvidar(): void
    {
        Cache::forget(self::CLAVE);
    }
}
