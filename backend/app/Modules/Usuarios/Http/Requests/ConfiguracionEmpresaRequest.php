<?php

namespace App\Modules\Usuarios\Http\Requests;

use App\Modules\Usuarios\Models\Organizacion;
use App\Services\EmpresaPortal;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Configuración del portal de la empresa. El slug y el RUC no se cambian desde el formulario: cambiar el slug
 * rompe los enlaces y códigos QR que la empresa ya repartió.
 */
class ConfiguracionEmpresaRequest extends FormRequest
{
    /** Contraste mínimo del texto blanco sobre el color de la empresa (WCAG AA). */
    public const float CONTRASTE_MINIMO = 4.5;

    public function authorize(): bool
    {
        return $this->user()->isAdministrador();
    }

    protected function prepareForValidation(): void
    {
        $normalizados = [];

        if (is_string($this->input('color_primario'))) {
            $normalizados['color_primario'] = strtolower(trim($this->input('color_primario')));
        }

        // Se aceptan espacios, guiones, paréntesis y el «+» inicial; se guardan solo los dígitos.
        if (is_string($this->input('whatsapp'))) {
            $normalizados['whatsapp'] = preg_replace('/[\s\-().+]/', '', $this->input('whatsapp'));
        }

        $this->merge(array_map(fn (string $valor): ?string => $valor === '' ? null : $valor, $normalizados));
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $empresa = $this->empresa();
        $reglas = [
            'nombre' => ['required', 'string', 'max:150', Rule::unique('organizaciones', 'nombre')->ignore($empresa->id)],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'idioma' => ['required', Rule::in(Organizacion::IDIOMAS)],
            'color_primario' => ['nullable', 'regex:/\A#[0-9a-f]{6}\z/', function (string $atributo, mixed $valor, Closure $fallar): void {
                if (is_string($valor) && preg_match('/\A#[0-9a-f]{6}\z/', $valor) === 1
                    && EmpresaPortal::contrasteConBlanco($valor) < self::CONTRASTE_MINIMO) {
                    $fallar(__('company_settings.color_contrast'));
                }
            }],
            'whatsapp' => ['nullable', 'regex:/\A[1-9][0-9]{7,14}\z/'],
            'correo_contacto' => ['nullable', 'string', 'email', 'max:150'],
            // Sin SVG: puede llevar código. El contenido real del archivo debe ser una imagen.
            'logo' => ['nullable', 'file', 'max:1024', 'mimes:png,jpg,jpeg,webp', 'mimetypes:image/png,image/jpeg,image/webp',
                'dimensions:max_width=1024,max_height=1024'],
            'quitar_logo' => ['sometimes', 'boolean'],
        ];

        return $reglas;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'color_primario.regex' => __('company_settings.color_format'),
            'whatsapp.regex' => __('company_settings.whatsapp_format'),
            'logo.dimensions' => __('company_settings.logo_dimensions'),
        ];
    }

    public function empresa(): Organizacion
    {
        return Organizacion::query()->findOrFail($this->user()->organizacion_id);
    }
}
