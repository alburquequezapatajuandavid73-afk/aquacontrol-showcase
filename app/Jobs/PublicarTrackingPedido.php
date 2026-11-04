<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\TrackingEvento;
use App\Services\FirestoreTrackingPublisher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

final class PublicarTrackingPedido implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $uniqueFor = 300;

    public function __construct(
        public readonly int $eventoId,
    ) {}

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
            (new WithoutOverlapping('tracking-pedido-'.($evento?->pedido_id ?? $this->eventoId)))
                ->releaseAfter(5)
                ->expireAfter(60),
        ];
    }

    public function uniqueId(): string
    {
        return (string) $this->eventoId;
    }

    public function handle(FirestoreTrackingPublisher $publisher): void
    {
        $evento = DB::transaction(function (): ?TrackingEvento {
            $evento = TrackingEvento::query()->lockForUpdate()->find($this->eventoId);
            if (! $evento || in_array($evento->estado_publicacion, [TrackingEvento::PUBLICADO, TrackingEvento::OMITIDO], true)) {
                return null;
            }

            $existeVersionNueva = TrackingEvento::query()
                ->where('pedido_id', $evento->pedido_id)
                ->where('version', '>', $evento->version)
                ->exists();
            if ($existeVersionNueva) {
                $evento->update([
                    'estado_publicacion' => TrackingEvento::OMITIDO,
                    'ultimo_error' => 'Omitido porque existe una versión posterior.',
                ]);

                return null;
            }

            $evento->update([
                'estado_publicacion' => TrackingEvento::PROCESANDO,
                'intentos' => $evento->intentos + 1,
                'ultimo_error' => null,
            ]);

            return $evento->fresh();
        }, 3);

        if (! $evento) {
            return;
        }

        try {
            $publisher->publicar($evento);
            $evento->update([
                'estado_publicacion' => TrackingEvento::PUBLICADO,
                'publicado_at' => now(),
                'ultimo_error' => null,
            ]);
        } catch (Throwable $exception) {
            $evento->update([
                'estado_publicacion' => TrackingEvento::FALLIDO,
                'ultimo_error' => mb_substr($exception->getMessage(), 0, 1000),
            ]);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        TrackingEvento::query()->whereKey($this->eventoId)->update([
            'estado_publicacion' => TrackingEvento::FALLIDO,
            'ultimo_error' => mb_substr($exception?->getMessage() ?? 'La cola agotó sus reintentos.', 0, 1000),
        ]);
    }
}
