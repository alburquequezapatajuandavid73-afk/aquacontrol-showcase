<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Catálogo comercial de documentos solicitables en AquaVida.
 *
 * Mantiene separados los documentos conocidos por el dominio de aquellos que
 * pueden emitirse actualmente. Habilitar BOLETA o FACTURA aquí solo deberá
 * hacerse cuando exista un emisor electrónico operativo y verificado.
 */
final class TipoComprobante
{
    public const NOTA_VENTA = 'NOTA_VENTA';

    public const BOLETA = 'BOLETA';

    public const FACTURA = 'FACTURA';

    /** @return array<int, string> */
    public static function conocidos(): array
    {
        return [self::NOTA_VENTA, self::BOLETA, self::FACTURA];
    }

    /** @return array<int, string> */
    public static function habilitados(): array
    {
        return [self::NOTA_VENTA];
    }

    /** @return array<int, array{codigo: string, nombre: string, descripcion: string, habilitado: bool}> */
    public static function catalogo(): array
    {
        return [
            [
                'codigo' => self::NOTA_VENTA,
                'nombre' => 'Nota de venta interna',
                'descripcion' => 'Control comercial interno; no es un comprobante electrónico.',
                'habilitado' => true,
            ],
            [
                'codigo' => self::BOLETA,
                'nombre' => 'Boleta',
                'descripcion' => 'Disponible cuando se integre la emisión electrónica.',
                'habilitado' => false,
            ],
            [
                'codigo' => self::FACTURA,
                'nombre' => 'Factura',
                'descripcion' => 'Disponible cuando se integre la emisión electrónica.',
                'habilitado' => false,
            ],
        ];
    }

    public static function normalizar(mixed $tipo): string
    {
        return strtoupper(trim((string) $tipo));
    }

    public static function asegurarHabilitado(mixed $tipo): string
    {
        $normalizado = self::normalizar($tipo);

        if (! in_array($normalizado, self::habilitados(), true)) {
            throw new InvalidArgumentException(
                'Por ahora AquaVida solo permite emitir Nota de venta interna. Boleta y Factura estarán disponibles con la futura integración electrónica.'
            );
        }

        return $normalizado;
    }
}
