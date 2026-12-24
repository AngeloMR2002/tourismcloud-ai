<?php

namespace App\Modules\Usuarios\Http\Requests;

use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Rules\RucValido;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Solicitud pública de registro de una empresa con su primer administrador. Los nombres solo admiten letras,
 * números y la puntuación habitual: aparecen en los correos (Markdown) y no deben poder formar enlaces.
 */
class RegistroEmpresaRequest extends FormRequest
{
    private const string PATRON_NOMBRE_EMPRESA = "/\\A[\\p{L}\\p{N}][\\p{L}\\p{N} .,&'’·\\-]*\\z/u";

    private const string PATRON_NOMBRE_PERSONA = "/\\A\\p{L}[\\p{L} '’.\\-]*\\z/u";

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('whatsapp'))) {
            $whatsapp = preg_replace('/[\s\-().+]/', '', $this->input('whatsapp'));
            $this->merge(['whatsapp' => $whatsapp === '' ? null : $whatsapp]);
        }
        $this->merge(['ruc' => RucValido::normalizar($this->input('ruc'))]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'empresa_nombre' => ['required', 'string', 'max:150', 'regex:'.self::PATRON_NOMBRE_EMPRESA, Rule::unique('organizaciones', 'nombre')],
            'ruc' => ['required', 'string', new RucValido, Rule::unique('organizaciones', 'ruc')],
            'tipo' => ['required', Rule::in(Organizacion::TIPOS)],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'whatsapp' => ['nullable', 'regex:/\A[1-9][0-9]{7,14}\z/'],
            'nombre' => ['required', 'string', 'max:100', 'regex:'.self::PATRON_NOMBRE_PERSONA],
            'apellido' => ['required', 'string', 'max:100', 'regex:'.self::PATRON_NOMBRE_PERSONA],
            // Sin «unique»: si el correo ya tiene cuenta, la respuesta es la misma (ver RegistroEmpresas::registrar).
            'email' => ['required', 'string', 'email', 'max:150'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['whatsapp.regex' => __('company_registration.whatsapp_format'), 'ruc.unique' => __('company_registration.ruc_taken')];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'empresa_nombre' => __('company_registration.company_name'),
            'ruc' => __('company_registration.ruc'),
            'tipo' => __('company_registration.type'),
            'descripcion' => __('company_registration.description'),
            'nombre' => __('auth.first_name'),
            'apellido' => __('auth.last_name'),
            'email' => __('auth.email'),
            'password' => __('auth.password'),
        ];
    }
}
