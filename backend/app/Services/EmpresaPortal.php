<?php

namespace App\Services;

/** Datos públicos de una empresa activa para su portal: marca, idioma y contacto. Nunca incluye datos internos. */
final readonly class EmpresaPortal
{
    /** Color de la plataforma cuando la empresa no eligió uno. */
    public const string COLOR_PREDETERMINADO = '#16734f';

    public function __construct(
        public int $id,
        public string $slug,
        public string $nombre,
        public ?string $descripcion,
        public string $idioma,
        public ?string $colorPrimario,
        public ?string $whatsapp,
        public ?string $correoContacto,
        public ?string $logoRuta,
    ) {}

    public function tieneLogo(): bool
    {
        return $this->logoRuta !== null;
    }

    /** La versión en la URL cambia con cada logo nuevo, así el navegador no muestra uno antiguo. */
    public function logoUrl(): ?string
    {
        return $this->logoRuta === null ? null
            : route('portal.logo', ['empresa' => $this->slug, 'v' => substr(hash('sha256', $this->logoRuta), 0, 12)]);
    }

    public function whatsappUrl(?string $mensaje = null): ?string
    {
        if ($this->whatsapp === null) {
            return null;
        }

        return 'https://wa.me/'.$this->whatsapp.($mensaje === null ? '' : '?text='.rawurlencode($mensaje));
    }

    /**
     * Escala de tonos (50–900) del color de la empresa, para las variables CSS --color-primary-*.
     * El 500 es el color elegido; los claros se mezclan con blanco y los oscuros con negro.
     *
     * @return array<int, string>
     */
    public function paleta(): array
    {
        $base = $this->colorPrimario ?? self::COLOR_PREDETERMINADO;
        [$r, $g, $b] = sscanf($base, '#%02x%02x%02x');
        $mezclar = static fn (int $canal, int $destino, float $peso): int => (int) round($canal + ($destino - $canal) * $peso);
        $tono = static fn (int $destino, float $peso): string => sprintf('#%02x%02x%02x',
            $mezclar($r, $destino, $peso), $mezclar($g, $destino, $peso), $mezclar($b, $destino, $peso));

        return [
            50 => $tono(255, 0.94), 100 => $tono(255, 0.85), 200 => $tono(255, 0.70), 300 => $tono(255, 0.50),
            400 => $tono(255, 0.25), 500 => $base, 600 => $tono(0, 0.20), 700 => $tono(0, 0.32),
            800 => $tono(0, 0.45), 900 => $tono(0, 0.55),
        ];
    }

    /** Contraste WCAG del texto blanco sobre un color #rrggbb (1 a 21). */
    public static function contrasteConBlanco(string $color): float
    {
        [$r, $g, $b] = array_map(static function (int $canal): float {
            $valor = $canal / 255;

            return $valor <= 0.03928 ? $valor / 12.92 : (($valor + 0.055) / 1.055) ** 2.4;
        }, sscanf($color, '#%02x%02x%02x'));

        return 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05);
    }
}
