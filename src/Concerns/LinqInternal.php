<?php

declare(strict_types=1);

namespace HeliomarPM\LinqPHP\Concerns;

use Closure;

/**
 * @internal Constantes e utilitários estáticos compartilhados entre os traits internos do LinqPHP.
 */
final class LinqInternal
{
    public const AGG_SUM = 0;
    public const AGG_COUNT = 1;
    public const AGG_MAX = 2;
    public const AGG_MIN = 3;
    public const AGG_AVG = 4;
    public const AGG_COUNT_ALL = 5;

    public const OP_IS_NULL = 'is null';
    public const OP_IS_NOT_NULL = 'is not null';
    public const OP_NOT_IN = 'not in';

    public const ERR_SELECT_STRICT_MISSING = 'Select strict mode error. Missing keys: ';
    public const ERR_SORT_FIELD_MISSING = 'This field does not exist for sorting.';
    public const ERR_COLLECTION_EMPTY = 'A coleção está vazia.';
    public const ERR_PREDICATE_NO_MATCH = 'Nenhum elemento da coleção satisfaz o predicado.';

    /**
     * Verifica se o valor é um callable explícito (Closure, objeto invocável ou array callable),
     * excluindo strings para evitar execução acidental de funções globais PHP em nomes de coluna.
     *
     * @phpstan-assert-if-true callable $value
     */
    public static function isCallableObjectOrArray(mixed $value): bool
    {
        return $value instanceof Closure || (!is_string($value) && is_callable($value));
    }

    /**
     * Codifica um valor escalar/nulo para chave de hashmap sem colisão entre null, '' e false.
     */
    public static function encodeHashKey(mixed $value): int|string
    {
        if (is_int($value) || is_string($value)) {
            return $value;
        }

        return match (true) {
            $value === null => "\0N",
            $value === false => "\0F",
            $value === true => "\0T",
            is_float($value) => (string)$value,
            default => serialize($value),
        };
    }
}
