<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\ClienteDireccion;
use App\Services\ClienteActivationService;
use App\Services\ClasificacionTerritorialService;
use App\Support\ReglaEmpresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ClienteAuthController extends Controller
{
    public function __construct(private readonly ClasificacionTerritorialService $territorios) {}

    public function store(Request $request)
    {
        $request->merge([
            'ubicacion_fuente' => filled($request->input('ubicacion_fuente'))
                ? strtoupper(trim((string) $request->input('ubicacion_fuente')))
                : null,
        ]);

        // 1. Validar que los datos lleguen correctamente desde Flutter
        $validated = $request->validate([
            'tipo_cliente' => 'required|in:Persona,Empresa',
            'nombre' => 'required|string|max:255',
            'documento' => [
                'required',
                'string',
                $request->input('tipo_cliente') === 'Empresa' ? 'digits:11' : 'digits:8',
                ReglaEmpresa::unica('clientes', 'documento'),
            ],
            'email' => ['required', 'email:rfc', 'max:255', ReglaEmpresa::unica('clientes', 'email')],
            'password' => ['required', 'max:72', Password::defaults()],
            'telefono' => ['nullable', 'digits:9'],
            'telefono_whatsapp' => ['nullable', 'digits:9'],
            'direccion' => 'nullable|string|max:255',
            'referencia' => 'nullable|string|max:255',
            // Compatibilidad con versiones móviles anteriores: si no envían alias,
            // la dirección inicial conserva "Casa" como valor seguro por defecto.
            'direccion_alias' => ['nullable', 'string', 'max:50'],
            'zona_reparto_id' => ['nullable', 'integer', Rule::exists('zonas_reparto', 'id')->where('activo', true)],
            'zona_sugerida' => ['nullable', Rule::requiredIf(fn (): bool => $request->filled('direccion') && ! $request->filled('zona_reparto_id')), 'string', 'max:150'],
            'latitud' => ['nullable', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_with:latitud', 'numeric', 'between:-180,180'],
            'precision_metros' => [
                'nullable',
                Rule::prohibitedIf(fn (): bool => ! $request->filled('latitud') || ! $request->filled('longitud')),
                'numeric', 'min:0', 'max:100000',
            ],
            'ubicacion_fuente' => [
                'nullable',
                Rule::prohibitedIf(fn (): bool => ! $request->filled('latitud') || ! $request->filled('longitud')),
                Rule::in([ClienteDireccion::FUENTE_GPS, ClienteDireccion::FUENTE_MAPA]),
            ],
            'ubicacion_capturada_at' => [
                'nullable',
                Rule::prohibitedIf(fn (): bool => ! $request->filled('latitud') || ! $request->filled('longitud')),
                'date',
                'before_or_equal:'.now()->addMinutes(5)->toDateTimeString(),
            ],
        ]);

        // 2. Encriptar la contraseña que el usuario escribió en la app móvil
        $validated['password'] = Hash::make($request->password);

        // 3. Asignar valores por defecto para el negocio de agua
        $validated['condicion_pago'] = 'Contado';
        $validated['comprobante_predeterminado'] = 'Boleta';
        $validated['estado'] = 1; // Activo
        $validated['acceso_app_estado'] = Cliente::ACCESO_ACTIVO;
        $validated['acceso_app_activado_at'] = now();
        $validated['email_verified_at'] = now();
        $validated['creado_como_express'] = false;

        // 3.1 Si el cliente usa el mismo número para llamadas y WhatsApp, se
        // conserva el teléfono de llamada y se deja el WhatsApp como respaldo.
        $whatsapp = trim((string) ($validated['telefono_whatsapp'] ?? ''));
        $validated['telefono_whatsapp'] = ($whatsapp !== '' && $whatsapp !== ($validated['telefono'] ?? null))
            ? $whatsapp
            : null;

        // 4. Guardar y emitir un token personal para Flutter.
        $cliente = DB::transaction(function () use ($validated): Cliente {
            $cliente = Cliente::create($validated);
            if (filled($validated['direccion'] ?? null)) {
                $this->territorios->crearDireccion($cliente, [
                    'alias' => $validated['direccion_alias'] ?? 'Casa',
                    'direccion' => $validated['direccion'],
                    'referencia' => $validated['referencia'] ?? null,
                    'zona_reparto_id' => $validated['zona_reparto_id'] ?? null,
                    'zona_sugerida' => $validated['zona_sugerida'] ?? null,
                    'latitud' => $validated['latitud'] ?? null,
                    'longitud' => $validated['longitud'] ?? null,
                    'precision_metros' => $validated['precision_metros'] ?? null,
                    'ubicacion_fuente' => $validated['ubicacion_fuente'] ?? null,
                    'ubicacion_capturada_at' => $validated['ubicacion_capturada_at'] ?? null,
                    'es_predeterminada' => true,
                ]);
            }

            return $cliente;
        }, 3);
        $token = $cliente->createToken('flutter_app', ['role:cliente'])->plainTextToken;

        // 5. Responder a la app de Flutter que todo salió bien
        return response()->json([
            'success' => true,
            'message' => '¡Cuenta creada exitosamente!',
            'data' => [
                'cliente' => AuthController::datosPublicos($cliente, 'cliente'),
                'usuario' => AuthController::datosPublicos($cliente, 'cliente'),
                'role' => 'cliente',
                'token' => $token,
                'token_type' => 'Bearer',
            ],
        ], 201);
    }

    public function reenviarActivacion(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate([
            'documento' => ['required', 'string', 'regex:/^(\\d{8}|\\d{11})$/'],
            'email' => ['required', 'email:rfc', 'max:255'],
        ]);

        $cliente = Cliente::query()
            ->where('documento', $data['documento'])
            ->where('acceso_app_estado', Cliente::ACCESO_PENDIENTE)
            ->first();
        if (! $cliente) {
            return response()->json([
                'success' => false,
                'message' => 'No encontramos una cuenta de cliente pendiente de activación con ese documento.',
                'data' => null,
            ], 404);
        }

        // El correo ingresado en la activación es el correo final del cliente. Sólo
        // se permite definirlo mientras la cuenta está en PENDIENTE_ACTIVACION.
        $emailFinal = mb_strtolower(trim($data['email']));

        $correoEnUso = Cliente::query()
            ->where('email', $emailFinal)
            ->whereKeyNot($cliente->getKey())
            ->exists();
        if ($correoEnUso) {
            return response()->json([
                'success' => false,
                'message' => 'Ese correo ya está asociado a otra cuenta. Usa un correo diferente.',
                'data' => null,
            ], 422);
        }

        $correoActualizado = ($cliente->email ?? '') !== $emailFinal;
        $enviado = app(ClienteActivationService::class)->enviarInvitacion($cliente, emailFinal: $emailFinal);

        return response()->json([
            'success' => $enviado,
            'message' => $enviado
                ? ($correoActualizado
                    ? 'Listo: registramos tu correo final y reenviamos el enlace de activación.'
                    : 'Listo: reenviamos el enlace de activación a tu correo.')
                : 'No fue posible reenviar el enlace de activación en este momento.',
            'data' => $enviado ? ['reenviado' => true] : null,
        ], $enviado ? 200 : 409);
    }

    public function consultarDocumento($numero)
    {
        $longitud = strlen($numero);
        $token = config('services.apis_net_pe.token');

        if (! preg_match('/^(?:\d{8}|\d{11})$/', $numero)) {
            return response()->json(['success' => false, 'message' => 'El documento debe tener 8 u 11 dígitos.', 'data' => null], 422);
        }

        if (! $token) {
            return response()->json(['success' => false, 'message' => 'El servicio de consulta documental no está configurado.', 'data' => null], 503);
        }

        // ==========================================
        // 1. CONSULTA PARA DNI (8 dígitos)
        // ==========================================
        if ($longitud == 8) {
            try {
                $response = Http::withToken($token)->connectTimeout(3)->timeout(8)
                    ->get('https://api.apis.net.pe/v2/reniec/dni', ['numero' => $numero]);

                if ($response->successful()) {
                    $data = $response->json();

                    return response()->json([
                        'success' => true,
                        'message' => 'Documento consultado.',
                        'data' => ['nombre' => trim(($data['nombres'] ?? '').' '.($data['apellidoPaterno'] ?? '').' '.($data['apellidoMaterno'] ?? ''))],
                    ]);
                }
            } catch (\Exception $e) {
                // Si hay error de red, pasa al mock de prueba de abajo
            }

            return response()->json(['success' => false, 'message' => 'No fue posible consultar RENIEC.', 'data' => null], 502);
        }

        // ==========================================
        // 2. CONSULTA PARA RUC (11 dígitos)
        // ==========================================
        elseif ($longitud == 11) {
            try {
                $response = Http::withToken($token)->connectTimeout(3)->timeout(8)
                    ->get('https://api.apis.net.pe/v2/sunat/ruc', ['numero' => $numero]);

                if ($response->successful()) {
                    $data = $response->json();

                    return response()->json([
                        'success' => true,
                        'message' => 'Documento consultado.',
                        'data' => ['nombre' => $data['razonSocial'] ?? $data['nombre'] ?? ''],
                    ]);
                }
            } catch (\Exception $e) {
                // Si hay error de red, pasa al mock de respaldo de abajo
            }

            return response()->json(['success' => false, 'message' => 'No fue posible consultar SUNAT.', 'data' => null], 502);
        }

        // ==========================================
        // 3. SI NO CUMPLE NINGUNA LONGITUD VÁLIDA
        // ==========================================
        return response()->json([
            'success' => false,
            'message' => 'Número de documento inválido. Debe tener 8 o 11 dígitos.',
            'data' => null,
        ], 404);
    }
}
