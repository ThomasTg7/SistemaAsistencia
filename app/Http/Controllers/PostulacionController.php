<?php

namespace App\Http\Controllers;

use App\Models\Postulacion;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;

class PostulacionController extends Controller
{
    /**
     * Guarda una nueva postulación.
     */
    public function store(Request $request)
    {
        // Fecha límite para 18+ años
        $mayoriaEdad = now()->subYears(18)->toDateString();

        // Reglas (CV y comentarios: OPCIONALES)
        $rules = [
            'cargo' => ['required', 'string', 'max:100', Rule::in([
                'Operario/a de Packing',
                'Paletizador/a',
            ])],
            'nombres' => ['required', 'string', 'max:100'],
            'apellidos' => ['required', 'string', 'max:100'],

            // RUT: validación de DV (unicidad por cargo se hace en "after")
            'rut' => [
                'required', 'string', 'max:15',
                function ($attr, $value, $fail) {
                    if (!$this->esRutValido($value)) {
                        $fail('El RUT no es válido (usa 7 u 8 dígitos, guion y DV 0–9 o K).');
                    }
                },
            ],

            // ≥ 18 años
            'fecha_nacimiento' => ['required', 'date', 'before_or_equal:'.$mayoriaEdad],

            'preferencia_turno' => ['required', Rule::in(['Día','Noche','Ambos'])],
            'ciudad_residencia' => ['required', 'string', 'max:100'],
            'direccion' => ['required', 'string', 'max:150'],

            // Teléfono internacional: solo dígitos y un "+" opcional al inicio, máx. 15
            'numero_contacto' => ['required', 'string', 'max:15', 'regex:/^(?:\+\d{1,14}|\d{1,15})$/'],

            'correo_electronico' => ['nullable', 'email', 'max:120'],
            'afp' => ['required', 'string', 'max:100'],
            'sistema_salud' => ['required', Rule::in(['FONASA','ISAPRE'])],
            'nacionalidad' => ['required', Rule::in(['Chileno/a','Extranjero/a'])],

            'numero_calzado' => ['required', 'string', 'max:10', 'regex:/^\d{1,2}$/'],
            'talla_ropa' => ['required', Rule::in(['XS','S','M','L','XL','XXL'])],

            // OPCIONAL (si viene, mínimo 30)
            'comentarios' => ['nullable', 'string', 'min:30'],

            // CV OPCIONAL (si viene: PDF/DOC/DOCX y ≤10MB)
            'cv' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:10240'],

            // Selector Sí/No (obligatorio) → se normaliza a boolean
            'trabajo_con_nosotros' => ['required', Rule::in(['0','1'])],

            // Campo opcional (visible si Paletizador/a; validación excluyente en after)
            'licencia' => ['nullable', Rule::in(['Sí','No'])],
        ];

        $messages = [
            // genéricos
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser texto.',
            'max' => 'El campo :attribute no puede superar :max caracteres.',
            'in' => 'El valor de :attribute no es válido.',
            'date' => 'El campo :attribute debe ser una fecha válida.',
            'email' => 'El campo :attribute debe ser un correo válido.',
            'before_or_equal' => 'El campo :attribute debe ser anterior o igual a hoy.',
            'regex' => 'El formato de :attribute no es válido.',
            'mimes' => 'El campo :attribute debe ser un archivo de tipo: :values.',
            'min' => 'El campo :attribute debe tener al menos :min caracteres.',

            // específicos
            'fecha_nacimiento.before_or_equal' => 'Debes tener al menos 18 años para postular.',
            'numero_contacto.regex' => 'El número debe contener solo dígitos y, opcionalmente, un “+” al inicio (máx. 15 caracteres).',
            'numero_contacto.max' => 'El número no debe superar los 15 caracteres.',
            'comentarios.min' => '“Cuéntanos tu experiencia” debe tener al menos :min caracteres si decides completarlo.',
            'cv.mimes' => 'El CV debe ser un archivo PDF o Word (.doc/.docx).',
            'cv.max' => 'El CV supera el tamaño máximo permitido (10 MB).',
            'direccion.required' => 'La dirección es obligatoria.',
            'afp.required' => 'Selecciona tu AFP.',
        ];

        // Nombres de atributos en español
        $attributes = [
            'cargo' => 'cargo',
            'nombres' => 'nombres',
            'apellidos' => 'apellidos',
            'rut' => 'RUT',
            'fecha_nacimiento' => 'fecha de nacimiento',
            'preferencia_turno' => 'preferencia de turno',
            'ciudad_residencia' => 'lugar de residencia',
            'direccion' => 'dirección',
            'numero_contacto' => 'número de contacto',
            'correo_electronico' => 'correo electrónico',
            'afp' => 'AFP',
            'sistema_salud' => 'sistema de salud',
            'nacionalidad' => 'nacionalidad',
            'numero_calzado' => 'N° de calzado',
            'talla_ropa' => 'talla de ropa',
            'comentarios' => 'comentarios',
            'cv' => 'CV',
            'trabajo_con_nosotros' => '¿has trabajado con nosotros?',
            'licencia' => 'licencia de conducir',
        ];

        $validator = Validator::make($request->all(), $rules, $messages, $attributes);

        // Reglas posteriores (excluyente licencia y duplicado por par RUT/cargo)
        $validator->after(function ($validator) use ($request) {
            // Licencia excluyente para Paletizador/a
            if ($request->input('cargo') === 'Paletizador/a') {
                $lic = $request->input('licencia');
                if ($lic !== 'Sí') {
                    $validator->errors()->add(
                        'licencia',
                        'Tener licencia es excluyente para el cargo Paletizador/a. Te invitamos a postular a otro cargo.'
                    );
                }
            }

            // Duplicado por par (rut normalizado, cargo)
            $rutInput = $request->input('rut');
            $cargo = $request->input('cargo');
            if ($rutInput && !$validator->errors()->has('rut') && $cargo) {
                $normalized = $this->normalizaRut($rutInput);
                $existsSameCargo = Postulacion::where('rut', $normalized)
                    ->where('cargo', $cargo)
                    ->exists();

                if ($existsSameCargo) {
                    $validator->errors()->add(
                        'cargo',
                        'Ya registraste una postulación para este cargo. Puedes postular a otros cargos.'
                    );
                }
            }
        });

        // Si falla, devolver según tipo de petición
        if ($validator->fails()) {
            if ($request->ajax() || $request->wantsJson() || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Datos inválidos.',
                    'errors'  => $validator->errors(),
                ], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        // Datos validados
        $validated = $validator->validated();

        // Normaliza y estandariza datos
        $validated['rut'] = $this->normalizaRut($validated['rut']); // sin puntos, con guion y DV en mayúscula
        $validated['trabajo_con_nosotros'] = $request->input('trabajo_con_nosotros') === '1';

        // Manejo de archivo CV (disk 'public' → storage/app/public/cv)
        if ($request->hasFile('cv')) {
            $cvPath = $request->file('cv')->store('cv', 'public'); // ej. cv/uuid.pdf
            $validated['cv'] = $cvPath;
        } else {
            $validated['cv'] = null;
        }

        // Nota de licencia en comentarios (si aplica)
        if (($validated['cargo'] ?? null) === 'Paletizador/a' && $request->filled('licencia')) {
            $nota = 'Licencia de conducir: ' . $request->input('licencia');
            $validated['comentarios'] = trim(
                ($validated['comentarios'] ?? '') .
                (strlen($validated['comentarios'] ?? '') ? "\n\n" : '') .
                $nota
            );
        }

        // Crear registro
        Postulacion::create($validated);

        // Éxito → JSON si AJAX, o flash si normal
        if ($request->ajax() || $request->wantsJson() || $request->expectsJson()) {
            return response()->json([
                'message' => '¡Postulación enviada correctamente! ✅'
            ], 200);
        }

        return back()->with('status', '¡Postulación enviada correctamente! ✅');
    }

    /**
     * Valida RUT chileno (formato y dígito verificador).
     * Requisitos: 7 u 8 dígitos + guion + DV (0–9 o K/k)
     */
    private function esRutValido(string $rut): bool
    {
        $rut = strtoupper(preg_replace('/[^0-9Kk]/', '', $rut));
        if (strlen($rut) < 2) return false;

        $dv = substr($rut, -1);
        $num = substr($rut, 0, -1);

        if (!ctype_digit($num) || strlen($num) < 7 || strlen($num) > 8) return false;

        $suma = 0;
        $multiplo = 2;
        for ($i = strlen($num) - 1; $i >= 0; $i--) {
            $suma += intval($num[$i]) * $multiplo;
            $multiplo = $multiplo == 7 ? 2 : $multiplo + 1;
        }

        $resto = $suma % 11;
        $digito = 11 - $resto;
        $dvEsperado = ($digito == 11) ? '0' : (($digito == 10) ? 'K' : (string) $digito);

        return $dv === $dvEsperado;
    }

    /**
     * Normaliza el RUT:
     * - Elimina puntos y otros separadores
     * - DV en mayúscula
     * - Retorna sin puntos y con guion: 12345678-5 o 12345678-K
     */
    private function normalizaRut(string $rut): string
    {
        $rut = strtoupper(trim($rut));
        $rut = preg_replace('/[^0-9K]/', '', $rut);
        $dv = substr($rut, -1);
        $num = substr($rut, 0, -1);
        return $num . '-' . $dv;
    }
}
