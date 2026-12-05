<?php

declare(strict_types=1);

namespace HeliomarPM\LinqPHP\Concerns;

use Closure;
use HeliomarPM\LinqPHP\LinqPHP;
use InvalidArgumentException;
use ReflectionFunction;

/**
 * @internal Métodos de ordenação e resolução de comparadores.
 */
trait OrderingTrait
{
    /**
     * Ordena um array de dados por uma chave especificada em ordem ascendente ou descendente.
     *
     * @param callable|string $key A chave pela qual os dados devem ser ordenados ou uma função de ordenação.
     * @param bool|string $descending Se verdadeiro ou 'desc', ordena em ordem descendente. Padrão é false ('asc').
     * @return LinqPHP O objeto atual com os dados ordenados.
     *
     * * Exemplo de uso:
     * ```php
     * $data = [
     *     ['id' => 1, 'name' => 'John', 'age' => 25],
     *     ['id' => 2, 'name' => 'Jane', 'age' => 30],
     *     ['id' => 3, 'name' => 'John', 'age' => 35],
     * ];
     *
     * // Ordenação descendente com booleano:
     * $result = LinqPHP::from($data)->orderByKey('id', true)->toArray();
     *
     * // Ordenação com string (retrocompatibilidade):
     * $result = LinqPHP::from($data)->orderByKey('id', 'desc')->toArray();
     *
     * // Ordenação por closure de extração / campo calculado:
     * $result = LinqPHP::from($data)->orderByKey(fn($x) => $x['price'] * $x['qty'], true)->toArray();
     *
     * // Ordenação por closure comparadora (estilo usort):
     * $result = LinqPHP::from($data)->orderByKey(fn($a, $b) => strcmp($a['name'], $b['name']))->toArray();
     * ```
     */
    public function orderByKey(callable|string $key, bool|string $descending = false): self
    {
        if ($this->data === []) {
            return $this;
        }

        $isDesc = is_bool($descending) ? $descending : strtolower($descending) === 'desc';

        if (LinqInternal::isCallableObjectOrArray($key)) {
            $this->sortWithCallable($key, $isDesc);
            return $this;
        }

        $field = $key;
        $data = array_column($this->data, $field);

        if ($data === []) {
            throw new InvalidArgumentException(LinqInternal::ERR_SORT_FIELD_MISSING);
        }

        if (!$isDesc) {
            array_multisort($data, $this->data);
        } else {
            array_multisort($data, SORT_DESC, $this->data);
        }
        return $this;
    }

    /**
     * Atalho expressivo para ordenação descendente por chave ou closure.
     *
     * @param callable|string $key Nome da coluna ou closure de extração/comparação.
     * @return self A própria instância com os dados ordenados em ordem decrescente.
     *
     * Exemplo de uso:
     * ```php
     * $ranking = LinqPHP::from($vendas)
     *     ->orderByDescending('valor')
     *     ->toArray();
     * ```
     */
    public function orderByDescending(callable|string $key): self
    {
        return $this->orderByKey($key, true);
    }

    /**
     * Ordena o array de dados de acordo com os campos, direções e funções fornecidos.
     *
     * @param string|array<int|string, mixed>|callable $fields Os campos ou função de ordenação. Pode ser:
     *                                                  - Uma string única `'campo'` (atalho para `orderByKey('campo')`)
     *                                                  - Uma closure/função única (extração ou comparador)
     *                                                  - Uma lista de campos ['campo1', 'campo2'] (padrão ASC)
     *                                                  - Um array associativo ['campo1' => 'asc', 'campo2' => 'desc']
     *                                                  - Um array com booleanos ['campo1' => false, 'campo2' => true]
     *                                                  - Um array contendo closures: `[fn($x) => $x['total']]`, `[[fn($x) => $x['total'], 'desc']]`
     * @return LinqPHP Retorna a própria instância com os dados ordenados.
     *
     * * Exemplo de uso:
     * ```php
     * // Ordenação com strings:
     * $result = LinqPHP::from($data)->orderBy(['name' => 'asc', 'age' => 'desc'])->toArray();
     *
     * // Ordenação com booleanos (false = ASC, true = DESC):
     * $result = LinqPHP::from($data)->orderBy(['name' => false, 'age' => true])->toArray();
     *
     * // Lista simples (todos ASC por padrão):
     * $result = LinqPHP::from($data)->orderBy(['name', 'age'])->toArray();
     *
     * // Ordenação com closure única:
     * $result = LinqPHP::from($data)->orderBy(fn($x) => $x['price'] * $x['qty'])->toArray();
     *
     * // Misto: campo e closure calculada com direção:
     * $result = LinqPHP::from($data)->orderBy([
     *     'category' => false,
     *     [fn($x) => $x['price'] * $x['qty'], true],
     * ])->toArray();
     * ```
     */
    public function orderBy(string|array|callable $fields): self
    {
        if ($this->data === []) {
            return $this;
        }

        if (is_string($fields) || LinqInternal::isCallableObjectOrArray($fields)) {
            return $this->orderByKey($fields);
        }

        $singleComparator = $this->resolveSingleComparator($fields);
        if ($singleComparator !== null) {
            return $this->orderByKey($singleComparator[0], $singleComparator[1]);
        }

        $sortOrders = [];
        foreach ($fields as $key => $value) {
            [$callable, $field, $sort] = $this->parseOrderByEntry($key, $value);
            if ($callable !== null) {
                $column = $this->extractOrderByColumn($callable);
            } else {
                $column = array_column($this->data, (string)$field);
                if ($column === []) {
                    throw new InvalidArgumentException(LinqInternal::ERR_SORT_FIELD_MISSING);
                }
            }

            $sortOrders[] = $column;
            $sortOrders[] = $sort;
        }

        $sortOrders[] = &$this->data;
        $firstSortOrder = array_shift($sortOrders);
        if (!is_array($firstSortOrder)) {
            throw new InvalidArgumentException('At least one array is required to sort the collection.');
        }
        array_multisort($firstSortOrder, ...$sortOrders);
        return $this;
    }

    /**
     * @return array{0: callable|null, 1: string|null, 2: int}
     */
    private function parseOrderByEntry(int|string $key, mixed $value): array
    {
        if (LinqInternal::isCallableObjectOrArray($value)) {
            return [$value, null, SORT_ASC];
        }

        if (is_array($value) && isset($value[0]) && LinqInternal::isCallableObjectOrArray($value[0])) {
            return [$value[0], null, $this->resolveSortDirection($value[1] ?? false)];
        }

        if (is_numeric($key)) {
            return [null, (string)$value, SORT_ASC];
        }

        return [null, $key, $this->resolveSortDirection($value)];
    }

    private function getCallableParamCount(callable $callable): int
    {
        $ref = new ReflectionFunction(Closure::fromCallable($callable));
        return $ref->getNumberOfParameters();
    }

    private function sortWithCallable(callable $callable, bool $isDesc): void
    {
        if ($this->getCallableParamCount($callable) === 2) {
            if ($isDesc) {
                usort($this->data, static fn($a, $b) => $callable($b, $a));
            } else {
                usort($this->data, $callable);
            }
        } else {
            $values = array_map($callable, $this->data);
            if (!$isDesc) {
                array_multisort($values, $this->data);
            } else {
                array_multisort($values, SORT_DESC, $this->data);
            }
        }
    }

    /**
     * @return list<mixed>
     */
    private function extractOrderByColumn(mixed $fieldOrCallable): array
    {
        if (LinqInternal::isCallableObjectOrArray($fieldOrCallable)) {
            if ($this->getCallableParamCount($fieldOrCallable) === 2) {
                throw new InvalidArgumentException(
                    'Comparator callables with two parameters cannot be combined with multiple fields in orderBy.'
                );
            }
            return array_map($fieldOrCallable, $this->data);
        }

        throw new InvalidArgumentException(LinqInternal::ERR_SORT_FIELD_MISSING);
    }

    /**
     * @param array<int|string, mixed> $fields
     * @return array{0: callable, 1: bool|string}|null
     */
    private function resolveSingleComparator(array $fields): ?array
    {
        if (count($fields) !== 1) {
            return null;
        }

        $firstKey = array_key_first($fields);
        $firstValue = $fields[$firstKey];
        $candCallable = null;
        $candDir = false;

        if (LinqInternal::isCallableObjectOrArray($firstValue)) {
            $candCallable = $firstValue;
        } elseif (is_array($firstValue) && isset($firstValue[0]) && LinqInternal::isCallableObjectOrArray($firstValue[0])) {
            $candCallable = $firstValue[0];
            $candDir = $firstValue[1] ?? false;
        }

        if ($candCallable !== null && $this->getCallableParamCount($candCallable) === 2) {
            return [$candCallable, $candDir];
        }

        return null;
    }

    private function resolveSortDirection(mixed $direction): int
    {
        if (is_bool($direction)) {
            return $direction ? SORT_DESC : SORT_ASC;
        }

        return strtolower((string)$direction) === 'desc' ? SORT_DESC : SORT_ASC;
    }
}
