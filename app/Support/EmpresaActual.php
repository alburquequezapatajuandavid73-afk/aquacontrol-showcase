<?php

namespace App\Support;

use App\Models\Empresa;
use Closure;

/**
 * Contexto de la empresa (inquilino) con la que se está operando.
 *
 * Mientras exista una empresa establecida, los modelos que usan PerteneceAEmpresa
 * filtran sus consultas por ella. Sin contexto (consola, colas, migraciones) no se
 * filtra: esos procesos trabajan por identificador o recorren cada empresa con paraCada().
 */
final class EmpresaActual
{
    private ?int $id = null;

    private ?Empresa $modelo = null;

    /** El personal de plataforma navega su panel sin operar en ninguna empresa. */
    private bool $modoPlataforma = false;

    public function id(): ?int
    {
        return $this->id;
    }

    public function enModoPlataforma(): bool
    {
        return $this->modoPlataforma;
    }

    public function establecerModoPlataforma(bool $activo): void
    {
        $this->modoPlataforma = $activo;
        if ($activo) {
            $this->establecer(null);
        }
    }

    public function establecer(?int $id): void
    {
        if ($id !== $this->id) {
            $this->modelo = null;
        }

        $this->id = $id;
    }

    /** Empresa a la que se asignan los registros nuevos creados sin contexto explícito. */
    public function idParaRegistro(): ?int
    {
        return $this->id ?? $this->predeterminadaId();
    }

    /** Empresa activa más antigua: la operación histórica previa al modelo multiempresa. */
    public function predeterminadaId(): ?int
    {
        $id = Empresa::query()->where('activo', true)->orderBy('id')->value('id')
            ?? Empresa::query()->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** Datos fiscales y de marca de la empresa en contexto (o la predeterminada). */
    public function modelo(): ?Empresa
    {
        $id = $this->idParaRegistro();
        if ($id === null) {
            return null;
        }

        if ($this->modelo?->getKey() !== $id) {
            $this->modelo = Empresa::query()->find($id);
        }

        return $this->modelo;
    }

    public function olvidarModelo(): void
    {
        $this->modelo = null;
    }

    /**
     * Ejecuta una operación dentro de una empresa y restaura el contexto anterior.
     *
     * @template T
     *
     * @param  Closure(): T  $operacion
     * @return T
     */
    public function ejecutarComo(int $empresaId, Closure $operacion): mixed
    {
        $anterior = $this->id;
        $this->establecer($empresaId);

        try {
            return $operacion();
        } finally {
            $this->establecer($anterior);
        }
    }

    /** Recorre cada empresa activa para tareas programadas y comandos de mantenimiento. */
    public function paraCada(Closure $operacion): void
    {
        Empresa::query()->where('activo', true)->orderBy('id')->pluck('id')
            ->each(fn ($id) => $this->ejecutarComo((int) $id, fn () => $operacion((int) $id)));
    }
}
