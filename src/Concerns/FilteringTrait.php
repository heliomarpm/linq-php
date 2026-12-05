<?php

declare(strict_types=1);

namespace HeliomarPM\LinqPHP\Concerns;

use HeliomarPM\LinqPHP\LinqPHP;
use InvalidArgumentException;

/**
 * @internal Métodos de filtragem e avaliação de predicados.
 */
trait FilteringTrait
{
    /**
     * Filtra a coleção de dados aceitando arrays de condições estruturadas, operadores relacionais ou closures customizadas.
     *
     * Regras de combinação lógica (`AND` e `OR`):
     * - Um array de múltiplas condições/closures é sempre combinado com **`AND`** (com curto-circuito).
     * - Para **`OR`**, utilize uma closure com `||` (sozinha ou combinada com tuplas dentro do mesmo array para expressar `AND` + `OR`).
     *
     * Formatos aceitos para condições:
     * - Tupla completa: `['campo', 'operador', $valor]` (ou `['campo', 'is null']` / `['campo', 'is not null']`).
     * - Tupla curta de igualdade: `['campo', $valor]` (equivalente a `['campo', '=', $valor]`).
     * - Mapa associativo de igualdade (`AND`): `['status' => 'active', 'city' => 'London']`.
     * - Closure: `fn(array $item): bool => ...` (em chamada única executa direto via `array_filter`).
     *
     * Operadores suportados nas tuplas de condição `['campo', 'operador', $valor]`:
     * - Igualdade e Desigualdade:
     *   - `=`, `==`: Igualdade ampla (`$item == $valor`).
     *   - `===`: Igualdade estrita por tipo e valor (`$item === $valor`).
     *   - `!=`, `<>`: Desigualdade ampla (`$item != $valor`).
     *   - `!==`: Desigualdade estrita (`$item !== $valor`).
     * - Comparações Relacionais e Numéricas:
     *   - `>`, `>=`: Maior que, maior ou igual a.
     *   - `<`, `<=`: Menor que, menor ou igual a.
     * - Conjuntos e Listas (Otimizados em O(1) com hashmap):
     *   - `in`: Pertence ao array fornecido (indexado via hashmap O(1) com checagem estrita de tipo).
     *   - `not in`: Não pertence ao array fornecido (negação estrita O(1)).
     * - Intervalos:
     *   - `between`: Valor contido no intervalo fechado `[$min, $max]` (inclusivo: `$min <= $item && $item <= $max`).
     *   - `not between`: Valor fora do intervalo `[$min, $max]` (exclusivo: `$item < $min || $item > $max`).
     * - Nulos:
     *   - `is null`: Campo ausente ou `null`.
     *   - `is not null`: Campo preenchido (não nulo).
     * - Busca em Strings:
     *   - `startswith`: String inicia com o prefixo especificado.
     *   - `endswith`: String termina com o sufixo especificado.
     *   - `contains`: String contém a substring especificada.
     *
     * @param array<array-key, mixed>|callable $conditions Condição única `['campo', 'op', $valor]`, tupla curta `['campo', $valor]`, mapa associativo `['campo' => $valor]`, closure `fn($item) => bool`, ou array combinando múltiplas condições/closures com `AND`.
     * @param bool $caseSensitive Define se comparações textuais diferenciam maiúsculas/minúsculas (padrão: false, com normalização UTF-8).
     * @return self A própria instância fluente com os dados filtrados.
     *
     * Exemplo de uso:
     * ```php
     * $data = [
     *     ['id' => 1, 'name' => 'John', 'age' => 25, 'status' => 'active', 'city' => 'London', 'price' => 50.0],
     *     ['id' => 2, 'name' => 'Jane', 'age' => 30, 'status' => 'pending', 'city' => 'New York', 'price' => 120.0],
     *     ['id' => 3, 'name' => 'John', 'age' => 35, 'status' => 'inactive', 'city' => 'Paris', 'price' => 200.0],
     * ];
     *
     * // Condição simples, tupla curta ou mapa associativo (AND)
     * $maiores = LinqPHP::from($data)->where(['age', '>', 30])->toArray();
     * $ativos  = LinqPHP::from($data)->where(['status', 'active'])->toArray();
     * $mapa    = LinqPHP::from($data)->where(['status' => 'active', 'city' => 'London'])->toArray();
     *
     * // Múltiplas condições combinadas com AND
     * $result = LinqPHP::from($data)
     *     ->where([
     *         ['price', 'between', [40.0, 150.0]],
     *         ['status', 'not in', ['inactive', 'banned']],
     *         ['name', 'startswith', 'J'],
     *     ])
     *     ->toArray();
     *
     * // OR e combinação AND + OR na mesma chamada
     * $orOnly = LinqPHP::from($data)
     *     ->where(fn(array $r): bool => $r['status'] === 'active' || $r['vip'] === true)
     *     ->toArray();
     *
     * $andComOr = LinqPHP::from($data)
     *     ->where([
     *         ['age', '>=', 18],
     *         fn(array $r): bool => $r['status'] === 'active' || $r['vip'] === true,
     *     ])
     *     ->toArray();
     *
     * // Condição simples direta em array
     * $result = LinqPHP::from($data)
     *     ->where(['age', '>', 30])
     *     ->toArray();
     * ```
     */
    public function where(array|callable $conditions, bool $caseSensitive = false): self
    {
        // Fast-path 1: Se for uma closure/função única, executa direto em C via array_filter
        if (!is_array($conditions)) {
            $this->data = array_values(array_filter($this->data, $conditions));
            return $this;
        }

        if ($conditions === []) {
            return $this;
        }

        $normalizedConditions = $this->normalizeWhereConditions($conditions, $caseSensitive);

        // Fast-path 2: Condição única estruturada (switch fora do loop para eliminar chamadas por item)
        if (count($normalizedConditions) === 1 && is_array($normalizedConditions[0]) && count($normalizedConditions[0]) === 4) {
            $cond = $normalizedConditions[0];
            $this->data = $this->filterSingleCondition(
                (string)$cond[0],
                (string)$cond[1],
                $cond[2],
                (bool)$cond[3]
            );
            return $this;
        }

        $filtered = [];
        $lowerCache = [];
        foreach ($this->data as $item) {
            if ($this->matchesConditions($item, $normalizedConditions, $lowerCache)) {
                $filtered[] = $item;
            }
        }

        $this->data = $filtered;
        return $this;
    }

    /**
     * Filtra registros cujo valor do campo pertença à lista informada (lookup O(1)).
     *
     * @param string $field Nome do campo a ser avaliado.
     * @param list<mixed> $values Lista de valores permitidos.
     * @param bool $caseSensitive Define se comparações textuais diferenciam maiúsculas/minúsculas (padrão: false).
     * @return self A própria instância fluente com os dados filtrados.
     *
     * Exemplo de uso:
     * ```php
     * $result = LinqPHP::from($users)
     *     ->whereIn('role', ['admin', 'manager'])
     *     ->toArray();
     * ```
     */
    public function whereIn(string $field, array $values, bool $caseSensitive = false): self
    {
        return $this->where([$field, 'in', $values], $caseSensitive);
    }

    /**
     * Filtra registros cujo valor do campo não pertença à lista informada (lookup O(1)).
     *
     * @param string $field Nome do campo a ser avaliado.
     * @param list<mixed> $values Lista de valores excluídos.
     * @param bool $caseSensitive Define se comparações textuais diferenciam maiúsculas/minúsculas (padrão: false).
     * @return self A própria instância fluente com os dados filtrados.
     *
     * Exemplo de uso:
     * ```php
     * $result = LinqPHP::from($users)
     *     ->whereNotIn('status', ['banned', 'inactive'])
     *     ->toArray();
     * ```
     */
    public function whereNotIn(string $field, array $values, bool $caseSensitive = false): self
    {
        return $this->where([$field, self::OP_NOT_IN, $values], $caseSensitive);
    }

    /**
     * Filtra registros cujo valor do campo esteja dentro do intervalo fechado [$min, $max].
     *
     * @param string $field Nome do campo a ser avaliado.
     * @param mixed $min Limite inferior inclusivo do intervalo.
     * @param mixed $max Limite superior inclusivo do intervalo.
     * @return self A própria instância fluente com os dados filtrados.
     *
     * Exemplo de uso:
     * ```php
     * $result = LinqPHP::from($users)
     *     ->whereBetween('age', 18, 40)
     *     ->toArray();
     * ```
     */
    public function whereBetween(string $field, mixed $min, mixed $max): self
    {
        return $this->where([$field, 'between', [$min, $max]]);
    }

    /**
     * Filtra registros cujo valor do campo seja null ou ausente.
     *
     * @param string $field Nome do campo a ser verificado.
     * @return self A própria instância fluente com os dados filtrados.
     *
     * Exemplo de uso:
     * ```php
     * $ativos = LinqPHP::from($users)
     *     ->whereNull('deleted_at')
     *     ->toArray();
     * ```
     */
    public function whereNull(string $field): self
    {
        return $this->where([$field, self::OP_IS_NULL, null]);
    }

    /**
     * Filtra registros cujo valor do campo não seja null.
     *
     * @param string $field Nome do campo a ser verificado.
     * @return self A própria instância fluente com os dados filtrados.
     *
     * Exemplo de uso:
     * ```php
     * $comEmail = LinqPHP::from($users)
     *     ->whereNotNull('email')
     *     ->toArray();
     * ```
     */
    public function whereNotNull(string $field): self
    {
        return $this->where([$field, self::OP_IS_NOT_NULL, null]);
    }

    /**
     * @return list<mixed>
     */
    private function normalizeWhereConditions(mixed $conditions, bool $caseSensitive = false): array
    {
        $conditions = $this->normalizeWhereEnvelope($conditions);

        $normalizedConditions = [];
        foreach ($conditions as $cond) {
            if ($this->isCallableObjectOrArray($cond)) {
                $normalizedConditions[] = $cond;
                continue;
            }

            $normalizedConditions[] = $this->normalizeSingleWhereCondition($cond, $caseSensitive);
        }

        return $normalizedConditions;
    }

    /**
     * @return array<int|string, mixed>
     */
    private function normalizeWhereEnvelope(mixed $conditions): array
    {
        if (is_callable($conditions) || !is_array($conditions)) {
            return [$conditions];
        }

        if ($conditions !== [] && !array_is_list($conditions)) {
            $mapped = [];
            foreach ($conditions as $field => $val) {
                $mapped[] = [(string)$field, '=', $val];
            }
            return $mapped;
        }

        $first = reset($conditions);
        if (!is_array($first) && !is_callable($first)) {
            return [$conditions];
        }

        return $conditions;
    }

    /**
     * @return array{0: string, 1: string, 2: mixed, 3: bool}
     */
    private function normalizeSingleWhereCondition(mixed $cond, bool $caseSensitive): array
    {
        if (!is_array($cond)) {
            throw new InvalidArgumentException('Invalid where condition format.');
        }

        $condCount = count($cond);
        if ($condCount === 2 && array_is_list($cond) && is_string($cond[0])) {
            $secondLower = is_string($cond[1]) ? strtolower(trim($cond[1])) : null;
            if ($secondLower === self::OP_IS_NULL || $secondLower === self::OP_IS_NOT_NULL) {
                $cond = [$cond[0], $secondLower, null];
                $condCount = 3;
            } else {
                $cond = [$cond[0], '=', $cond[1]];
                $condCount = 3;
            }
        }

        if ($condCount !== 3 || !array_is_list($cond) || !is_string($cond[0])) {
            throw new InvalidArgumentException('Invalid where condition tuple. Expected [field, operator, value] or [field, value].');
        }

        $val = $cond[2];
        $operator = strtolower(trim((string)$cond[1]));

        if (
            ($operator === 'between' || $operator === 'not between')
            && (!is_array($val) || count($val) !== 2 || !array_key_exists(0, $val) || !array_key_exists(1, $val))
        ) {
            throw new InvalidArgumentException("Operator '{$operator}' requires an array with exactly two bounds [min, max].");
        }

        $shouldLower = !$caseSensitive && $operator !== '===' && $operator !== '!==';
        $needsLower = false;
        if ($shouldLower) {
            if (is_string($val)) {
                $val = $this->toLower($val);
                $needsLower = true;
            } elseif (is_array($val)) {
                $hasStringInArray = false;
                foreach ($val as $k => $v) {
                    if (is_string($v)) {
                        $val[$k] = $this->toLower($v);
                        $hasStringInArray = true;
                    }
                }
                $needsLower = $hasStringInArray;
            }
        }

        if (($operator === 'in' || $operator === self::OP_NOT_IN) && is_array($val)) {
            $val = $this->buildInLookupMap($val);
        }

        return [
            $cond[0],
            $operator,
            $val,
            $needsLower,
        ];
    }

    /**
     * @param array<int|string, mixed> $values
     * @return array<int|string, mixed>
     */
    private function buildInLookupMap(array $values): array
    {
        foreach ($values as $v) {
            if (!is_string($v) && !is_int($v)) {
                return $values;
            }
        }

        return [
            'raw' => $values,
            'map' => array_flip($values),
        ];
    }

    /**
     * @param array<string, mixed> $item
     * @param list<mixed> $normalizedConditions
     * @param array<string, string> $lowerCache
     */
    private function matchesConditions(array $item, array $normalizedConditions, array &$lowerCache): bool
    {
        foreach ($normalizedConditions as $condition) {
            if (is_callable($condition) && !is_array($condition)) {
                if (!$condition($item)) {
                    return false;
                }
                continue;
            }

            if (!is_array($condition)) {
                continue;
            }

            $key = $condition[0];
            $operator = $condition[1];
            $value = $condition[2];
            $needsLower = (bool)($condition[3] ?? false);

            $itemValue = $item[$key] ?? null;
            if ($needsLower && is_string($itemValue)) {
                $itemValue = $this->resolveLowercasedValue($itemValue, $lowerCache);
            }

            if (!$this->evaluateOperatorMatch($itemValue, $operator, $value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, string> $lowerCache
     */
    private function resolveLowercasedValue(string $itemValue, array &$lowerCache): string
    {
        if (isset($lowerCache[$itemValue])) {
            return $lowerCache[$itemValue];
        }

        if (count($lowerCache) > 2048) {
            $lowerCache = [];
        }

        return $lowerCache[$itemValue] = $this->toLower($itemValue);
    }

    private function evaluateOperatorMatch(mixed $itemValue, string $operator, mixed $value): bool
    {
        return match ($operator) {
            '>' => $itemValue > $value,
            '>=' => $itemValue >= $value,
            '<' => $itemValue < $value,
            '<=' => $itemValue <= $value,
            '=', '==' => $itemValue == $value,
            '===' => $itemValue === $value,
            '!=', '<>' => $itemValue != $value,
            '!==' => $itemValue !== $value,
            'in' => $this->evaluateIn($itemValue, $value),
            self::OP_NOT_IN => !$this->evaluateIn($itemValue, $value),
            'between' => is_array($value) && count($value) === 2
                && $itemValue !== null
                && $itemValue >= $value[0]
                && $itemValue <= $value[1],
            'not between' => is_array($value) && count($value) === 2
                && ($itemValue === null || $itemValue < $value[0] || $itemValue > $value[1]),
            self::OP_IS_NULL => $itemValue === null,
            self::OP_IS_NOT_NULL => $itemValue !== null,
            'startswith' => is_string($itemValue) && is_string($value) && str_starts_with($itemValue, $value),
            'endswith' => is_string($itemValue) && is_string($value) && str_ends_with($itemValue, $value),
            'contains' => is_string($itemValue) && is_string($value) && str_contains($itemValue, $value),
            default => throw new InvalidArgumentException("Unsupported operator: {$operator}"),
        };
    }

    private function evaluateIn(mixed $itemValue, mixed $value): bool
    {
        if (is_array($value) && isset($value['map'], $value['raw'])) {
            if ((!is_int($itemValue) && !is_string($itemValue)) || !isset($value['map'][$itemValue])) {
                return false;
            }

            return $value['raw'][$value['map'][$itemValue]] === $itemValue
                || in_array($itemValue, $value['raw'], true);
        }

        return is_array($value) && in_array($itemValue, $value, true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function filterSingleCondition(string $key, string $operator, mixed $value, bool $needsLower): array
    {
        if ($needsLower) {
            return $this->filterSingleConditionCaseInsensitive($key, $operator, $value);
        }

        $filtered = [];
        switch ($operator) {
            case '=':
            case '==':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) == $value) {
                        $filtered[] = $item;
                    }
                }
                break;
            case '===':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) === $value) {
                        $filtered[] = $item;
                    }
                }
                break;
            case '!=':
            case '<>':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) != $value) {
                        $filtered[] = $item;
                    }
                }
                break;
            case '!==':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) !== $value) {
                        $filtered[] = $item;
                    }
                }
                break;
            case '>':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) > $value) {
                        $filtered[] = $item;
                    }
                }
                break;
            case '>=':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) >= $value) {
                        $filtered[] = $item;
                    }
                }
                break;
            case '<':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) < $value) {
                        $filtered[] = $item;
                    }
                }
                break;
            case '<=':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) <= $value) {
                        $filtered[] = $item;
                    }
                }
                break;
            case self::OP_IS_NULL:
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) === null) {
                        $filtered[] = $item;
                    }
                }
                break;
            case self::OP_IS_NOT_NULL:
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) !== null) {
                        $filtered[] = $item;
                    }
                }
                break;
            case 'in':
                $filtered = $this->filterSingleConditionIn($key, $value, false);
                break;
            case self::OP_NOT_IN:
                $filtered = $this->filterSingleConditionIn($key, $value, true);
                break;
            default:
                foreach ($this->data as $item) {
                    if ($this->evaluateOperatorMatch($item[$key] ?? null, $operator, $value)) {
                        $filtered[] = $item;
                    }
                }
                break;
        }

        return $filtered;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function filterSingleConditionIn(string $key, mixed $value, bool $negate): array
    {
        $filtered = [];
        $hasMap = is_array($value) && isset($value['map'], $value['raw']);

        if (!$negate) {
            if ($hasMap) {
                $map = $value['map'];
                $raw = $value['raw'];
                foreach ($this->data as $item) {
                    $iv = $item[$key] ?? null;
                    if ((is_int($iv) || is_string($iv)) && isset($map[$iv]) && ($raw[$map[$iv]] === $iv || in_array($iv, $raw, true))) {
                        $filtered[] = $item;
                    }
                }
            } else {
                foreach ($this->data as $item) {
                    if ($this->evaluateIn($item[$key] ?? null, $value)) {
                        $filtered[] = $item;
                    }
                }
            }
            return $filtered;
        }

        if ($hasMap) {
            $map = $value['map'];
            $raw = $value['raw'];
            foreach ($this->data as $item) {
                $iv = $item[$key] ?? null;
                if (!((is_int($iv) || is_string($iv)) && isset($map[$iv]) && ($raw[$map[$iv]] === $iv || in_array($iv, $raw, true)))) {
                    $filtered[] = $item;
                }
            }
        } else {
            foreach ($this->data as $item) {
                if (!$this->evaluateIn($item[$key] ?? null, $value)) {
                    $filtered[] = $item;
                }
            }
        }

        return $filtered;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function filterSingleConditionCaseInsensitive(string $key, string $operator, mixed $value): array
    {
        $filtered = [];
        $lowerCache = [];

        switch ($operator) {
            case '=':
            case '==':
                foreach ($this->data as $item) {
                    $itemValue = $item[$key] ?? null;
                    if (is_string($itemValue)) {
                        if (isset($lowerCache[$itemValue])) {
                            $itemValue = $lowerCache[$itemValue];
                        } else {
                            if (count($lowerCache) > 2048) {
                                $lowerCache = [];
                            }
                            $itemValue = $lowerCache[$itemValue] = $this->toLower($itemValue);
                        }
                    }
                    if ($itemValue == $value) {
                        $filtered[] = $item;
                    }
                }
                break;
            case '!=':
            case '<>':
                foreach ($this->data as $item) {
                    $itemValue = $item[$key] ?? null;
                    if (is_string($itemValue)) {
                        if (isset($lowerCache[$itemValue])) {
                            $itemValue = $lowerCache[$itemValue];
                        } else {
                            if (count($lowerCache) > 2048) {
                                $lowerCache = [];
                            }
                            $itemValue = $lowerCache[$itemValue] = $this->toLower($itemValue);
                        }
                    }
                    if ($itemValue != $value) {
                        $filtered[] = $item;
                    }
                }
                break;
            default:
                foreach ($this->data as $item) {
                    $itemValue = $item[$key] ?? null;
                    if (is_string($itemValue)) {
                        if (isset($lowerCache[$itemValue])) {
                            $itemValue = $lowerCache[$itemValue];
                        } else {
                            if (count($lowerCache) > 2048) {
                                $lowerCache = [];
                            }
                            $itemValue = $lowerCache[$itemValue] = $this->toLower($itemValue);
                        }
                    }
                    if ($this->evaluateOperatorMatch($itemValue, $operator, $value)) {
                        $filtered[] = $item;
                    }
                }
                break;
        }

        return $filtered;
    }
}
