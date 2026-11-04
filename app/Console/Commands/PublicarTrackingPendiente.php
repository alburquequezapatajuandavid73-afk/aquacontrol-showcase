<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\NotificarEstadoPedido;
use App\Jobs\PublicarTrackingPedido;
use App\Models\TrackingEvento;
use Illuminate\Console\Command;
use Throwable;

final class PublicarTrackingPendiente extends Command
{
    protected $signature = 'tracking:publicar-pendientes
        {--limite=100 : Máximo de eventos a enviar}
        {--recuperar-en-cola : Recupera eventos encolados cuyo trabajo fue eliminado manualmente}';

    protected $description = 'Reencola publicaciones Firestore y notificaciones push pendientes o fallidas';

    public function handle(): int
    {
        if (! (bool) config('firebase_tracking.enabled') && ! (bool) config('firebase_tracking.push_enabled')) {
            $this->warn('El tracking y las notificaciones Firebase están desactivados.');

            return self::SUCCESS;
        }

        TrackingEvento::query()
            ->where('estado_publicacion', TrackingEvento::PROCESANDO)
            ->where('updated_at', '<', now()->subMinutes(5))
            ->update([
                'estado_publicacion' => TrackingEvento::FALLIDO,
                'ultimo_error' => 'Recuperado después de una ejecución interrumpida.',
            ]);

        if ((bool) $this->option('recuperar-en-cola')) {
            TrackingEvento::query()
                ->where('estado_publicacion', TrackingEvento::ENCOLADO)
                ->update([
                    'estado_publicacion' => TrackingEvento::FALLIDO,
                    'ultimo_error' => 'Recuperado manualmente desde una cola perdida.',
                ]);
            TrackingEvento::query()
                ->where('push_estado', TrackingEvento::ENCOLADO)
                ->update([
                    'push_estado' => TrackingEvento::FALLIDO,
                    'push_error' => 'Recuperado manualmente desde una cola perdida.',
                ]);
        }

        TrackingEvento::query()
            ->where('push_estado', TrackingEvento::PROCESANDO)
            ->where('updated_at', '<', now()->subMinutes(5))
            ->update([
                'push_estado' => TrackingEvento::FALLIDO,
                'push_error' => 'Recuperado después de una ejecución interrumpida.',
            ]);

        $eventos = TrackingEvento::query()
            ->whereIn('estado_publicacion', [TrackingEvento::PENDIENTE, TrackingEvento::FALLIDO])
            ->where('intentos', '<', 5)
            ->oldest('id')
            ->limit(max(1, min(500, (int) $this->option('limite'))))
            ->pluck('id');

        foreach ($eventos as $eventoId) {
            if ((bool) config('firebase_tracking.enabled')) {
                $actualizado = TrackingEvento::query()->whereKey($eventoId)
                    ->whereIn('estado_publicacion', [TrackingEvento::PENDIENTE, TrackingEvento::FALLIDO])
                    ->update(['estado_publicacion' => TrackingEvento::ENCOLADO, 'ultimo_error' => null]);
                if (! $actualizado) {
                    continue;
                }
                try {
                    PublicarTrackingPedido::dispatch((int) $eventoId)
                        ->onQueue((string) config('firebase_tracking.queue', 'tracking'));
                } catch (Throwable $exception) {
                    TrackingEvento::query()->whereKey($eventoId)->update([
                        'estado_publicacion' => TrackingEvento::FALLIDO,
                        'ultimo_error' => mb_substr($exception->getMessage(), 0, 1000),
                    ]);
                }
            }
        }

        $eventosPush = TrackingEvento::query()
            ->whereIn('push_estado', [TrackingEvento::PENDIENTE, TrackingEvento::FALLIDO])
            ->where('push_intentos', '<', 5)
            ->oldest('id')
            ->limit(max(1, min(500, (int) $this->option('limite'))))
            ->pluck('id');

        foreach ($eventosPush as $eventoId) {
            if ((bool) config('firebase_tracking.push_enabled')) {
                $actualizado = TrackingEvento::query()->whereKey($eventoId)
                    ->whereIn('push_estado', [TrackingEvento::PENDIENTE, TrackingEvento::FALLIDO])
                    ->update(['push_estado' => TrackingEvento::ENCOLADO, 'push_error' => null]);
                if (! $actualizado) {
                    continue;
                }
                try {
                    NotificarEstadoPedido::dispatch((int) $eventoId)
                        ->onQueue((string) config('firebase_tracking.push_queue', 'tracking'));
                } catch (Throwable $exception) {
                    TrackingEvento::query()->whereKey($eventoId)->update([
                        'push_estado' => TrackingEvento::FALLIDO,
                        'push_error' => mb_substr($exception->getMessage(), 0, 1000),
                    ]);
                }
            }
        }

        $this->info("{$eventos->count()} publicación(es) Firestore y {$eventosPush->count()} notificación(es) push encoladas.");

        return self::SUCCESS;
    }
}
