<?php

namespace App\Services\Mensajeria;

use App\Models\Pedido;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Valida la estructura del contrato JSON de la practica 3.2.
 *
 * Importante: el campo "tipo" NO se valida con una regla "in". De este modo
 * un tipo desconocido pero estructuralmente valido puede llegar al
 * Content-Based Router y ser derivado a pedidos.no_enrutables.
 */
class ValidadorContratoMensaje
{
    /**
     * @return array<string, mixed>
     */
    public function validar(array $mensaje): array
    {
        $validator = Validator::make($mensaje, self::reglas(), self::mensajes());

        $validator->after(function ($validator) use ($mensaje): void {
            $datos = $mensaje['datos'] ?? null;

            if (is_array($datos) && array_is_list($datos) && $datos !== []) {
                $validator->errors()->add('datos', 'El campo datos debe ser un objeto JSON, no una lista.');
            }
        });

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function reglas(): array
    {
        return [
            'id' => ['required', 'string', 'uuid'],
            'tipo' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_.-]*$/'],
            'prioridad' => ['required', 'string', 'in:alta,media,baja'],
            'correlation_id' => ['required', 'string', 'max:100'],
            'datos' => ['required', 'array'],
            'datos.pedido_id' => ['required', 'integer', 'min:1', 'exists:pedidos,id'],
            'datos.estado' => ['required', 'string', 'in:' . implode(',', Pedido::ESTADOS_VALIDOS)],
            'datos.codigo' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function mensajes(): array
    {
        return [
            'id.required' => 'El campo id es obligatorio.',
            'id.uuid' => 'El campo id debe ser un UUID valido.',
            'tipo.required' => 'El campo tipo es obligatorio.',
            'tipo.regex' => 'El campo tipo solo admite letras minusculas, numeros, punto, guion y guion bajo.',
            'prioridad.required' => 'El campo prioridad es obligatorio.',
            'prioridad.in' => 'La prioridad debe ser alta, media o baja.',
            'correlation_id.required' => 'El campo correlation_id es obligatorio.',
            'correlation_id.max' => 'El correlation_id no debe superar los 100 caracteres.',
            'datos.required' => 'El campo datos es obligatorio.',
            'datos.array' => 'El campo datos debe ser un objeto JSON.',
            'datos.pedido_id.required' => 'El campo datos.pedido_id es obligatorio.',
            'datos.pedido_id.integer' => 'El campo datos.pedido_id debe ser un entero.',
            'datos.pedido_id.exists' => 'El pedido indicado en datos.pedido_id no existe.',
            'datos.estado.required' => 'El campo datos.estado es obligatorio.',
            'datos.estado.in' => 'El estado indicado en datos.estado no es valido.',
        ];
    }
}
