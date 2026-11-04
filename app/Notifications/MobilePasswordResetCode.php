<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class MobilePasswordResetCode extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $code,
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
            ->subject('Código para restablecer tu contraseña')
            ->greeting('Recuperación segura de contraseña')
            ->line('Recibimos una solicitud para cambiar la contraseña de tu cuenta móvil.')
            ->line("Tu código de verificación es: {$this->code}")
            ->line("El código vence en {$this->expiresInMinutes} minutos y solo puede utilizarse una vez.")
            ->line('Si no solicitaste este cambio, ignora este mensaje. Tu contraseña seguirá siendo la misma.');
    }
}
