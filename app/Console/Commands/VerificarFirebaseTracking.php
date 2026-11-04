<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\FirestoreTrackingPublisher;
use Illuminate\Console\Command;
use Throwable;

final class VerificarFirebaseTracking extends Command
{
    protected $signature = 'tracking:verificar-firebase';

    protected $description = 'Verifica credencial, autenticación y acceso de lectura a Firestore sin crear datos';

    public function handle(FirestoreTrackingPublisher $publisher): int
    {
        try {
            $publisher->verificarConexion();
            $this->info('Conexión con Firestore verificada correctamente.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error('No fue posible verificar Firestore: '.$exception->getMessage());

            return self::FAILURE;
        }
    }
}
