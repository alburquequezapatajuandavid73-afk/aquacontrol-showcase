<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Formato de representación elegido para un documento comercial.
 *
 * No define la validez tributaria del documento; esa responsabilidad pertenece
 * a TipoComprobante y, en el futuro, al proveedor de emisión electrónica.
 */
final class FormatoComprobante
{
    public const TICKET_80MM = 'TICKET_80MM';

    public const PDF_A4 = 'PDF_A4';

    /** @return array<int, string> */
    public static function habilitados(): array
    {
        return [self::TICKET_80MM];
    }

    /** @return array<int, array{codigo: string, nombre: string, descripcion: string, habilitado: bool}> */
    public static function catalogo(): array
    {
        return [
            [
                'codigo' => self::TICKET_80MM,
                'nombre' => 'Ticket térmico 80 mm',
                'descripcion' => 'Formato compacto disponible para imprimir o visualizar.',
                'habilitado' => true,
            ],
            [
                'codigo' => self::PDF_A4,
                'nombre' => 'Documento PDF A4',
                'descripcion' => 'Formato preparado para una próxima implementación.',
                'habilitado' => false,
            ],
        ];
    }

    public static function normalizar(mixed $formato): string
    {
        return strtoupper(trim((string) $formato));
    }

    public static function asegurarHabilitado(mixed $formato): string
    {
        $normalizado = self::normalizar($formato);

        if (! in_array($normalizado, self::habilitados(), true)) {
            throw new InvalidArgumentException(
                'Por ahora AquaVida solo permite el formato Ticket térmico 80 mm.'
            );
        }

        return $normalizado;
    }
}
