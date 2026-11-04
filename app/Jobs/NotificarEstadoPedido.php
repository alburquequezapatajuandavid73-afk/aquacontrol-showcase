<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\TrackingEvento;
use App\Services\FirebasePushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

final class NotificarEstadoPedido implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $eventoId) {}

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [10, 30, 60, 120, 300];
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        $evento = TrackingEvento::query()->find($this->eventoId);

        return [
            (new WithoutOverlapping('push-pedido-'.($evento?->pedido_id ?? $this->eventoId)))
                ->releaseAfter(5)
                ->expireAfter(60),
        ];
    }

    public function uniqueId(): string
    {
        return (string) $this->eventoId;
    }

    public function handle(FirebasePushService $push): void
    {
        $evento = DB::transaction(function (): ?TrackingEvento {
            $evento = TrackingEvento::query()->lockForUpdate()->find($this->eventoId);
            if (! $evento || in_array($evento->push_estado, [TrackingEvento::PUBLICADO, TrackingEvento::OMITIDO], true)) {
                return null;
            }

            $hayVersionPosterior = TrackingEvento::query()
                ->where('pedido_id', $evento->pedido_id)
                ->where('version', '>', $evento->version)
                ->exists();
            if ($hayVersionPosterior) {
                $evento->update([
                    'push_estado' => TrackingEvento::OMITIDO,
                    'push_error' => 'Omitido porque existe una versión posterior del pedido.',
                ]);

                return null;
            }

            $evento->update([
                'push_estado' => TrackingEvento::PROCESANDO,
                'push_intentos' => $evento->push_intentos + 1,
                'push_error' => null,
            ]);

            return $evento->fresh();
        }, 3);

        if (! $evento) {
            return;
        }

        try {
            $enviados = $push->enviarEstadoPedido($evento);
            if ($enviados === 0) {
                $evento->update([
                    'push_estado' => TrackingEvento::OMITIDO,
                    'push_publicado_at' => null,
                    'push_error' => 'Omitido porque el cliente no tiene un dispositivo activo registrado.',
                ]);

                return;
            }

            $evento->update([
                'push_estado' => TrackingEvento::PUBLICADO,
                'push_publicado_at' => now(),
                'push_error' => null,
            ]);
        } catch (Throwable $exception) {
            $evento->update([
                'push_estado' => TrackingEvento::FALLIDO,
                'push_error' => mb_substr($exception->getMessage(), 0, 1000),
            ]);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        TrackingEvento::query()->whereKey($this->eventoId)->update([
            'push_estado' => TrackingEvento::FALLIDO,
            'push_error' => mb_substr($exception?->getMessage() ?? 'La cola agotó los reintentos de FCM.', 0, 1000),
        ]);
    }
}
