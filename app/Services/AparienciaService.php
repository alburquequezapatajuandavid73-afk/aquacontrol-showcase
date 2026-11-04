<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ConfiguracionPlataforma;
use App\Models\Empresa;
use App\Models\Sede;
use App\Support\EmpresaActual;

/**
 * Resuelve la apariencia por capas (predeterminada → plataforma → empresa → sucursal)
 * y la traduce a variables CSS que alimentan la paleta de Tailwind.
 *
 * Cada capa guarda solo lo que personaliza: un valor ausente o nulo hereda de la capa superior.
 */
final class AparienciaService
{
    public const PREDETERMINADA = [
        'color_primario' => '#0369a1',
        'color_acento' => '#22d3ee',
        'color_menu' => '#10283f',
        'modo' => 'claro',
        'tipografia' => 'Figtree',
        'bordes' => 'redondeado',
    ];

    public const MODOS = ['claro' => 'Claro', 'oscuro' => 'Oscuro', 'sistema' => 'Según el dispositivo'];

    public const BORDES = ['redondeado' => 'Redondeados', 'suave' => 'Suaves', 'recto' => 'Rectos'];

    /** Fuentes disponibles en Google Fonts; "Sistema" usa la fuente nativa del dispositivo. */
    public const TIPOGRAFIAS = ['Figtree', 'Inter', 'Nunito', 'Poppins', 'Roboto', 'Montserrat', 'Sistema'];

    private const ESCALA = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    /**
     * Mezcla para generar la escala a partir del color elegido. Positivo: hacia blanco;
     * negativo: hacia negro. El color elegido ocupa el tono que usa la interfaz
     * (700 para el principal, en botones y enlaces; 400 para el acento).
     */
    private const MEZCLA_PRIMARIO = [50 => .94, 100 => .87, 200 => .74, 300 => .56, 400 => .36, 500 => .18, 600 => .08, 700 => 0, 800 => -.18, 900 => -.32, 950 => -.5];

    private const MEZCLA_ACENTO = [50 => .9, 100 => .8, 200 => .62, 300 => .35, 400 => 0, 500 => -.12, 600 => -.25, 700 => -.38, 800 => -.5, 900 => -.6, 950 => -.72];

    /**
     * Apariencia de la solicitud en curso: la plataforma en su propio panel; en el resto,
     * la empresa en contexto y la sucursal operativa. Se calcula una vez por solicitud.
     */
    public function actual(): array
    {
        $request = request();
        if ($request->attributes->has('apariencia')) {
            return $request->attributes->get('apariencia');
        }

        $enPanelPlataforma = app(EmpresaActual::class)->enModoPlataforma() || $request->routeIs('plataforma.*');
        $empresa = $enPanelPlataforma ? null : $this->empresaVisible();
        $apariencia = $empresa === null
            ? $this->resolverPlataforma()
            : $this->resolver($empresa, $request->attributes->get(SedeOperativaService::REQUEST_ATTRIBUTE));
        $request->attributes->set('apariencia', $apariencia);

        return $apariencia;
    }

    /**
     * Marca de las pantallas públicas (acceso, recuperación de contraseña): la de la
     * empresa si opera una sola, o la de la plataforma cuando hay varias.
     *
     * @return array{nombre: string, icono: ?string}
     */
    public function marcaPublica(): array
    {
        $empresa = $this->empresaVisible();
        if ($empresa !== null) {
            return [
                'nombre' => trim((string) ($empresa->nombre_comercial ?: $empresa->razon_social)) ?: 'AquaControl',
                'icono' => $empresa->icono_marca,
            ];
        }

        $plataforma = ConfiguracionPlataforma::actual();

        return ['nombre' => $plataforma->nombre ?: 'AquaControl', 'icono' => $plataforma->icono];
    }

    /** Empresa cuya marca corresponde mostrar: la del contexto o la única activa. */
    private function empresaVisible(): ?Empresa
    {
        $empresaActual = app(EmpresaActual::class);
        if ($empresaActual->id() !== null) {
            return $empresaActual->modelo();
        }

        return Empresa::query()->activas()->count() === 1 ? $empresaActual->modelo() : null;
    }

    /** Apariencia efectiva para una empresa y, opcionalmente, una de sus sucursales. */
    public function resolver(?Empresa $empresa = null, ?Sede $sede = null): array
    {
        return array_merge(
            $this->resolverPlataforma(),
            $this->limpiar($empresa?->apariencia),
            $sede && $empresa && (int) $sede->empresa_id === (int) $empresa->id ? $this->limpiar($sede->apariencia) : [],
        );
    }

    public function resolverPlataforma(): array
    {
        return array_merge(self::PREDETERMINADA, $this->limpiar(ConfiguracionPlataforma::actual()->apariencia));
    }

    /** Conserva solo los valores válidos y personalizados de una capa. */
    public function limpiar(?array $capa): array
    {
        $capa = array_filter($capa ?? [], fn ($valor) => $valor !== null && $valor !== '');

        return array_filter([
            'color_primario' => $this->colorValido($capa['color_primario'] ?? null),
            'color_acento' => $this->colorValido($capa['color_acento'] ?? null),
            'color_menu' => $this->colorValido($capa['color_menu'] ?? null),
            'modo' => array_key_exists($capa['modo'] ?? '', self::MODOS) ? $capa['modo'] : null,
            'tipografia' => in_array($capa['tipografia'] ?? null, self::TIPOGRAFIAS, true) ? $capa['tipografia'] : null,
            'bordes' => array_key_exists($capa['bordes'] ?? '', self::BORDES) ? $capa['bordes'] : null,
        ], fn ($valor) => $valor !== null);
    }

    /**
     * Variables CSS de la apariencia. Solo se emiten los colores distintos de los
     * predeterminados para conservar exactamente la paleta original de Tailwind.
     */
    public function variablesCss(array $apariencia): string
    {
        $variables = [];
        if (strtolower($apariencia['color_primario']) !== self::PREDETERMINADA['color_primario']) {
            $variables += $this->escala('primario', $apariencia['color_primario'], self::MEZCLA_PRIMARIO);
        }
        if (strtolower($apariencia['color_acento']) !== self::PREDETERMINADA['color_acento']) {
            $variables += $this->escala('acento', $apariencia['color_acento'], self::MEZCLA_ACENTO);
        }
        $variables['--ac-menu'] = $this->rgb($apariencia['color_menu']);
        if ($apariencia['tipografia'] !== 'Sistema') {
            $variables['--ac-fuente'] = "'{$apariencia['tipografia']}'";
        }

        return collect($variables)->map(fn (string $valor, string $nombre) => "{$nombre}: {$valor};")->implode(' ');
    }

    public function urlFuente(array $apariencia): ?string
    {
        if ($apariencia['tipografia'] === 'Sistema') {
            return null;
        }

        return 'https://fonts.googleapis.com/css2?family='.str_replace(' ', '+', $apariencia['tipografia']).':wght@400;500;600;700;800;900&display=swap';
    }

    private function escala(string $nombre, string $hex, array $mezclas): array
    {
        $base = $this->componentes($hex);
        $variables = [];
        foreach (self::ESCALA as $tono) {
            $proporcion = $mezclas[$tono];
            $destino = $proporcion >= 0 ? 255 : 0;
            $color = array_map(fn (int $canal) => (int) round($canal + ($destino - $canal) * abs($proporcion)), $base);
            $variables["--ac-{$nombre}-{$tono}"] = implode(' ', $color);
        }

        return $variables;
    }

    private function rgb(string $hex): string
    {
        return implode(' ', $this->componentes($hex));
    }

    /** @return array{int, int, int} */
    private function componentes(string $hex): array
    {
        return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    }

    private function colorValido(mixed $valor): ?string
    {
        return is_string($valor) && preg_match('/^#[0-9a-fA-F]{6}$/', $valor) ? strtolower($valor) : null;
    }
}
