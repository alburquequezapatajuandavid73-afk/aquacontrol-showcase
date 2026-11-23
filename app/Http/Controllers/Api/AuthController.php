<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

final class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'perfil' => ['nullable', 'string', 'in:cliente,repartidor'],
            'identificador' => ['nullable', 'string', 'max:255', 'required_without:documento'],
            'documento' => ['nullable', 'string', 'max:255', 'required_without:identificador'],
            'password' => ['required', 'string'],
        ]);

        $identificador = trim((string) ($data['identificador'] ?? $data['documento']));
        $perfil = $data['perfil'] ?? 'cliente';
        $autenticable = $perfil === 'cliente'
            ? Cliente::query()
                ->where('documento', $identificador)
                ->orWhere('email', $identificador)
                ->first()
            : User::query()
                ->where('dni', $identificador)
                ->orWhere('email', $identificador)
                ->orWhere('usuario', $identificador)
                ->first();

        if (! $autenticable) {
            return response()->json([
                'success' => false,
                'message' => 'El identificador o la contraseña son incorrectos.',
                'data' => null,
            ], 401);
        }

        if ($autenticable instanceof Cliente && ! $autenticable->tieneAccesoAppActivo()) {
            $autenticable->tokens()->delete();

            return response()->json([
                'success' => false,
                'message' => 'La cuenta móvil todavía no ha sido activada. Revisa el correo de activación o solicítalo nuevamente en la planta.',
                'code' => 'CLIENT_ACCOUNT_ACTIVATION_REQUIRED',
                'data' => null,
            ], 403);
        }

        if (! Hash::check($data['password'], (string) $autenticable->getAttribute('password'))) {
            return response()->json([
                'success' => false,
                'message' => 'El identificador o la contraseña son incorrectos.',
                'data' => null,
            ], 401);
        }

        if (! (bool) $autenticable->getAttribute('estado')) {
            return response()->json([
                'success' => false,
                'message' => 'La cuenta está desactivada.',
                'data' => null,
            ], 403);
        }

        $rol = self::rolMovil($autenticable);
        if ($rol === null || $rol !== $perfil) {
            return response()->json([
                'success' => false,
                'message' => 'Tu rol no tiene acceso a la aplicación móvil.',
                'data' => null,
            ], 403);
        }

        if ($autenticable instanceof User) {
            $autenticable->forceFill(['ultimo_acceso_at' => now()])->save();
        }

        $autenticable->tokens()->where('name', 'flutter_app')->delete();
        $token = $autenticable->createToken('flutter_app', ["role:{$rol}"])->plainTextToken;
        $usuario = self::datosPublicos($autenticable, $rol);

        return response()->json([
            'success' => true,
            'message' => '¡Inicio de sesión exitoso!',
            'data' => [
                'usuario' => $usuario,
                'cliente' => $rol === 'cliente' ? $usuario : null,
                'role' => $rol,
                'token' => $token,
                'token_type' => 'Bearer',
            ],
        ]);
    }

    public function perfil(Request $request): JsonResponse
    {
        $rol = self::rolMovil($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Perfil obtenido.',
            'data' => [
                'usuario' => self::datosPublicos($request->user(), (string) $rol),
                'role' => $rol,
            ],
        ]);
    }

    public function actualizarPerfil(Request $request): JsonResponse
    {
        $autenticable = $request->user();
        $rol = self::rolMovil($autenticable);

        abort_unless($rol !== null, 403, 'Tu cuenta no tiene acceso al perfil móvil.');

        $tabla = $autenticable instanceof Cliente ? 'clientes' : 'users';
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique($tabla, 'email')->ignore($autenticable->getKey())],
            'telefono' => ['nullable', 'string', 'regex:/^\d{9}$/'],
            'telefono_whatsapp' => ['nullable', 'string', 'regex:/^\d{9}$/'],
            'current_password' => ['nullable', 'string', 'max:255'],
        ], [
            'telefono.regex' => 'El teléfono debe contener 9 dígitos.',
            'telefono_whatsapp.regex' => 'El número de WhatsApp debe contener 9 dígitos.',
        ]);

        $emailActual = mb_strtolower(trim((string) $autenticable->getAttribute('email')));
        $emailNuevo = mb_strtolower(trim($data['email']));
        if ($emailNuevo !== $emailActual && ! Hash::check((string) ($data['current_password'] ?? ''), (string) $autenticable->getAttribute('password'))) {
            throw ValidationException::withMessages([
                'current_password' => 'Ingresa tu contraseña actual para cambiar el correo electrónico.',
            ]);
        }

        DB::transaction(function () use ($autenticable, $data): void {
            $autenticable->setAttribute($autenticable instanceof Cliente ? 'nombre' : 'usuario', trim($data['nombre']));
            $autenticable->setAttribute('email', mb_strtolower(trim($data['email'])));
            $telefono = trim((string) ($data['telefono'] ?? ''));
            $autenticable->setAttribute('telefono', $telefono !== '' ? $telefono : null);
            if ($autenticable instanceof Cliente && array_key_exists('telefono_whatsapp', $data)) {
                $whatsapp = trim((string) $data['telefono_whatsapp']);
                $autenticable->setAttribute(
                    'telefono_whatsapp',
                    $whatsapp !== '' && $whatsapp !== $telefono ? $whatsapp : null,
                );
            }
            $autenticable->save();
        });

        Actividad::registrar(
            'seguridad',
            'Perfil móvil actualizado',
            "El perfil {$rol} #{$autenticable->getKey()} actualizó sus datos personales desde la app."
        );

        return response()->json([
            'success' => true,
            'message' => 'Tus datos personales fueron actualizados.',
            'data' => [
                'usuario' => self::datosPublicos($autenticable->fresh(), $rol),
                'role' => $rol,
            ],
        ]);
    }

    public function actualizarPassword(Request $request): JsonResponse
    {
        $autenticable = $request->user();
        abort_unless(self::rolMovil($autenticable) !== null, 403, 'Tu cuenta no tiene acceso al perfil móvil.');

        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', 'max:72', Password::defaults()],
        ]);

        if (! Hash::check($data['current_password'], (string) $autenticable->getAttribute('password'))) {
            throw ValidationException::withMessages([
                'current_password' => 'La contraseña actual no es correcta.',
            ]);
        }

        if (Hash::check($data['password'], (string) $autenticable->getAttribute('password'))) {
            throw ValidationException::withMessages([
                'password' => 'La nueva contraseña debe ser diferente de la actual.',
            ]);
        }

        DB::transaction(function () use ($autenticable, $data, $request): void {
            $autenticable->forceFill(['password' => $data['password']])->save();

            $tokenActual = $request->user()->currentAccessToken();
            $autenticable->tokens()
                ->when($tokenActual?->getKey(), fn ($query, $id) => $query->where('id', '!=', $id))
                ->delete();
        });

        $rol = self::rolMovil($autenticable);
        Actividad::registrar(
            'seguridad',
            'Contraseña móvil actualizada',
            "El perfil {$rol} #{$autenticable->getKey()} cambió su contraseña y revocó las demás sesiones."
        );

        return response()->json([
            'success' => true,
            'message' => 'Contraseña actualizada. Cerramos las demás sesiones por seguridad.',
            'data' => null,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['success' => true, 'message' => 'Sesión cerrada.', 'data' => null]);
    }

    public static function rolMovil(Model $autenticable): ?string
    {
        if ($autenticable instanceof Cliente) {
            return 'cliente';
        }

        if (! $autenticable instanceof User) {
            return null;
        }

        if ($autenticable->hasRole('Repartidor')) {
            return 'repartidor';
        }

        return null;
    }

    /** @return array<string, mixed> */
    public static function datosPublicos(Model $autenticable, string $rol): array
    {
        if ($autenticable instanceof Cliente) {
            return [
                'id' => $autenticable->id,
                'nombre' => $autenticable->nombre,
                'documento' => $autenticable->documento,
                'tipo_cliente' => $autenticable->tipo_cliente,
                'telefono' => $autenticable->telefono,
                'telefono_whatsapp' => $autenticable->telefono_whatsapp,
                'whatsapp' => $autenticable->telefonoParaWhatsapp(),
                'email' => $autenticable->email,
                'direccion' => $autenticable->direccion,
                'referencia' => $autenticable->referencia,
                'comprobante_predeterminado' => $autenticable->comprobante_predeterminado,
                'envases_en_poder' => (int) $autenticable->envases_en_poder,
                'acceso_app_estado' => $autenticable->acceso_app_estado,
                'role' => $rol,
            ];
        }

        $autenticable->loadMissing(['sede:id,nombre', 'zonasReparto:id,sede_id,nombre']);
        $zonaPrincipal = $autenticable->zonasReparto->first(fn ($zona) => $zona->pivot?->prioridad === 'PRINCIPAL');
        $zonasApoyo = $autenticable->zonasReparto
            ->filter(fn ($zona) => $zona->pivot?->prioridad === 'APOYO')
            ->map(fn ($zona) => ['id' => $zona->id, 'nombre' => $zona->nombre])
            ->values()
            ->all();

        return [
            'id' => $autenticable->getKey(),
            'nombre' => $autenticable->getAttribute('usuario'),
            'usuario' => $autenticable->getAttribute('usuario'),
            'documento' => $autenticable->getAttribute('dni'),
            'email' => $autenticable->getAttribute('email'),
            'telefono' => $autenticable->getAttribute('telefono'),
            'telefono_whatsapp' => null,
            'whatsapp' => $autenticable->getAttribute('telefono'),
            'sede' => $autenticable->sede ? ['id' => $autenticable->sede->id, 'nombre' => $autenticable->sede->nombre] : null,
            'zona_principal' => $zonaPrincipal ? ['id' => $zonaPrincipal->id, 'nombre' => $zonaPrincipal->nombre] : null,
            'zonas_apoyo' => $zonasApoyo,
            'vehiculo_placa' => $autenticable->getAttribute('vehiculo_placa_predeterminada'),
            'capacidad_vehiculo_unidades' => $autenticable->getAttribute('capacidad_vehiculo_unidades'),
            'disponible_reparto' => (bool) $autenticable->getAttribute('disponible_reparto'),
            'role' => $rol,
        ];
    }
}
