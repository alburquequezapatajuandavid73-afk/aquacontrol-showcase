<?php

declare(strict_types=1);

namespace App\Support;

final class MetodoPago
{
    public const EFECTIVO = 'EFECTIVO';

    public const BILLETERA_DIGITAL = 'BILLETERA_DIGITAL';

    public const TRANSFERENCIA = 'TRANSFERENCIA';

    public const CREDITO = 'CREDITO';

    public const YAPE = 'YAPE';

    public const PLIN = 'PLIN';

    /** @return array{metodo_pago: string, pasarela_pago: string|null} */
    public static function desdeOpcion(string $opcion): array
    {
        return match (self::limpiar($opcion)) {
            self::YAPE => ['metodo_pago' => self::BILLETERA_DIGITAL, 'pasarela_pago' => self::YAPE],
            self::PLIN => ['metodo_pago' => self::BILLETERA_DIGITAL, 'pasarela_pago' => self::PLIN],
            self::TRANSFERENCIA => ['metodo_pago' => self::TRANSFERENCIA, 'pasarela_pago' => null],
            self::CREDITO, 'CRÉDITO' => ['metodo_pago' => self::CREDITO, 'pasarela_pago' => null],
            default => ['metodo_pago' => self::EFECTIVO, 'pasarela_pago' => null],
        };
    }

    public static function normalizarReferencia(mixed $referencia): ?string
    {
        if (! is_string($referencia) && ! is_numeric($referencia)) {
            return null;
        }

        $normalizada = strtoupper(trim((string) $referencia));

        return $normalizada === '' ? null : $normalizada;
    }

    public static function esCredito(?string $metodo): bool
    {
        return in_array(self::limpiar((string) $metodo), [self::CREDITO, 'CRÉDITO'], true);
    }

    public static function categoriaResumen(?string $metodo, ?string $pasarela = null): string
    {
        $metodo = self::limpiar((string) $metodo);
        $pasarela = self::limpiar((string) $pasarela);

        if ($pasarela === self::YAPE || $metodo === self::YAPE) {
            return 'yape';
        }
        if ($pasarela === self::PLIN || $metodo === self::PLIN) {
            return 'plin';
        }
        if ($metodo === self::BILLETERA_DIGITAL || str_contains($metodo, 'YAPE/PLIN') || str_contains($metodo, 'DIGI')) {
            return 'digital_legacy';
        }
        if (str_contains($metodo, 'EFEC') || $metodo === 'EF' || str_contains($metodo, 'CASH')) {
            return 'efectivo';
        }
        if (str_contains($metodo, 'TRANS') || str_contains($metodo, 'BANC') || $metodo === 'TRA') {
            return 'transferencia';
        }
        if (str_contains($metodo, 'CRED') || str_contains($metodo, 'DEUD') || $metodo === 'CRE') {
            return 'credito';
        }

        return 'desconocido';
    }

    public static function etiqueta(?string $metodo, ?string $pasarela = null): string
    {
        return match (self::categoriaResumen($metodo, $pasarela)) {
            'efectivo' => 'Efectivo',
            'yape' => 'Yape',
            'plin' => 'Plin',
            'transferencia' => 'Transferencia',
            'credito' => 'Crédito',
            'digital_legacy' => 'Billetera digital',
            default => trim((string) $metodo) ?: 'No especificado',
        };
    }

    public static function descripcion(?string $metodo, ?string $pasarela = null, ?string $referencia = null): string
    {
        $etiqueta = self::etiqueta($metodo, $pasarela);
        $referencia = self::normalizarReferencia($referencia);
        if ($referencia === null) {
            return $etiqueta;
        }

        $prefijo = self::categoriaResumen($metodo, $pasarela) === 'transferencia' ? 'Ref.' : 'Op.';

        return "{$etiqueta} · {$prefijo} {$referencia}";
    }

    private static function limpiar(string $valor): string
    {
        return strtoupper(trim($valor));
    }
}
