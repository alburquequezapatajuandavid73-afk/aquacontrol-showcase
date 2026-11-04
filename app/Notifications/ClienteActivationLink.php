<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ClienteActivationLink extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $token,
        private readonly int $expiresInMinutes,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Activa tu cuenta móvil de AquaVida')
            ->greeting('Tu registro comercial está listo')
            ->line('La planta registró tus datos para atender una compra o un pedido.')
            ->line('Crea personalmente tu contraseña para habilitar el acceso a la aplicación móvil.')
            ->action('Activar mi cuenta', route('cliente.activacion.show', ['token' => $this->token]))
            ->line("Este enlace vence en {$this->expiresInMinutes} minutos y solo puede utilizarse una vez.")
            ->line('Si no reconoces este registro, no abras el enlace y comunícate con la planta.');
    }
}
