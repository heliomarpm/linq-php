<?php

declare(strict_types=1);

namespace HeliomarPM\LinqPHP\Concerns;

use HeliomarPM\LinqPHP\LinqPHP;
use InvalidArgumentException;

/**
 * @internal Métodos de agrupamento e compilação de agregações.
 */
trait GroupingTrait
{
    /**
     * Agrupa os dados com base nos campos especificados e realiza agregações (sum, count, max, min, avg).
     * Suporta aliases nas agregações via `['campo_origem' => 'alias_destino']`.
     *
     * Semântica de nulos (alinhada ao SQL):
     * - `sum`, `avg`, `max`, `min`: valores `null` são ignorados.
     * - `count` com `'*'`: conta todas as linhas do grupo.
     * - `count` com um campo: conta apenas as linhas em que o campo **não é null** (equivale a `COUNT(campo)`).
     * - Se o campo não existir na linha, lança InvalidArgumentException (exceto em `count` com `'*'`).
     *
     * Sem `$aggregations`: cada coluna que não é chave de grupo é agregada pelo tipo do valor.
     * Valores `int`/`float` são somados; qualquer outro tipo (inclusive strings numéricas, como CPF e CEP)
     * mantém o maior valor do grupo. Colunas que misturam os dois casos lançam exceção.
     * Para controle total (ex.: `count`, `avg`, `min`), informe `$aggregations`.
     *
     * @param string|list<string> $groupingFields Campo único ou lista de campos para agrupar os dados.
     * @param array<string, string|array<int|string, string>> $aggregations As agregações a serem realizadas nos dados.
     * @param bool $strict Quando true, `sum` e `avg` aceitam apenas `int` e `float` (rejeita strings numéricas).
     *
     * @return LinqPHP A instância atual da classe.
     * @throws InvalidArgumentException Quando uma operação de agregação não for suportada, um campo estiver ausente,
     *                                  um valor numérico for inválido ou um total de `sum`/`avg` não for finito.
     *
     * Exemplo de uso:
     * ```php
     * $resumo = LinqPHP::from($vendas)
     *     ->groupBy('vendedor', [
     *         'sum'   => ['valor' => 'total_vendido'],
     *         'count' => ['*' => 'qtd_vendas', 'desconto' => 'qtd_com_desconto'],
     *     ])
     *     ->toArray();
     * ```
     */
    public function groupBy(string|array $groupingFields, array $aggregations = [], bool $strict = false): self
    {
        if ($this->data === []) {
            return $this;
        }

        if (is_string($groupingFields)) {
            $groupingFields = [$groupingFields];
        }

        if ($aggregations === []) {
            $this->data = $this->accumulateDefaultGroups($groupingFields);
        } else {
            [$specs, $template] = $this->compileAggregations($aggregations);

            if (count($groupingFields) === 1 && count($specs) === 1 && $specs[0][0] === LinqInternal::AGG_SUM) {
                [, $sumField, $outField] = $specs[0];
                $this->data = $this->accumulateSingleKeySum($groupingFields[0], $sumField, $outField, $strict);
            } else {
                $this->data = $this->accumulateCustomGroups($groupingFields, $specs, $template, $strict);
            }
        }

        return $this;
    }

    /**
     * @param array<string, string|array<int|string, string>> $aggregations
     * @return array{0: list<array{0:int,1:string,2:string}>, 1: array<string,mixed>}
     */
    private function compileAggregations(array $aggregations): array
    {
        $opMap = [
            'sum' => LinqInternal::AGG_SUM,
            'count' => LinqInternal::AGG_COUNT,
            'max' => LinqInternal::AGG_MAX,
            'min' => LinqInternal::AGG_MIN,
            'avg' => LinqInternal::AGG_AVG,
        ];

        $unaliased = $this->countUnaliasedAggregations($aggregations, $opMap);
        $specs = [];
        $template = [];

        foreach ($aggregations as $operation => $fields) {
            $fieldList = is_string($fields) ? [$fields] : (is_array($fields) ? $fields : null);
            if ($fieldList === null) {
                continue;
            }

            $op = strtolower((string)$operation);
            foreach ($fieldList as $key => $fieldOrAlias) {
                [$spec, $out, $init] = $this->resolveAggregationEntry($key, $fieldOrAlias, $op, $opMap, $unaliased);
                $specs[] = $spec;
                $template[$out] = $init;
            }
        }

        return [$specs, $template];
    }

    /**
     * @param array<string, int> $opMap
     * @param array<string, int> $unaliased
     * @return array{0: array{0:int,1:string,2:string}, 1: string, 2: mixed}
     */
    private function resolveAggregationEntry(
        int|string $key,
        string $fieldOrAlias,
        string $op,
        array $opMap,
        array $unaliased
    ): array {
        if (is_int($key)) {
            $field = $fieldOrAlias;
            $out = ($unaliased[$field] ?? 0) > 1 ? "{$field}_({$op})" : $field;
        } else {
            $field = $key;
            $out = $fieldOrAlias;
        }

        $opCode = $opMap[$op];
        if ($opCode === LinqInternal::AGG_COUNT && $field === '*') {
            $opCode = LinqInternal::AGG_COUNT_ALL;
        }

        $init = match ($opCode) {
            LinqInternal::AGG_SUM => 0.0,
            LinqInternal::AGG_COUNT, LinqInternal::AGG_COUNT_ALL, LinqInternal::AGG_AVG => 0,
            default => null,
        };

        return [[$opCode, $field, $out], $out, $init];
    }

    /**
     * @param array<int|string, mixed> $aggregations
     * @param array<string, int> $opMap
     * @return array<string, int>
     */
    private function countUnaliasedAggregations(array $aggregations, array $opMap): array
    {
        $unaliased = [];
        foreach ($aggregations as $operation => $fields) {
            if (!isset($opMap[strtolower((string)$operation)])) {
                throw new InvalidArgumentException("Unsupported aggregation operation: {$operation}");
            }
            if (is_string($fields)) {
                $unaliased[$fields] = ($unaliased[$fields] ?? 0) + 1;
            } elseif (is_array($fields)) {
                foreach ($fields as $key => $fieldOrAlias) {
                    if (is_int($key)) {
                        $unaliased[$fieldOrAlias] = ($unaliased[$fieldOrAlias] ?? 0) + 1;
                    }
                }
            }
        }

        return $unaliased;
    }

    /**
     * @param array<string, mixed> $item
     * @param list<string> $fields
     */
    private function buildCompositeKey(array $item, array $fields): string
    {
        if (count($fields) === 1) {
            return (string)LinqInternal::encodeHashKey($item[$fields[0]] ?? null);
        }

        $keyParts = [];
        foreach ($fields as $field) {
            $val = $item[$field] ?? null;
            if (is_string($val)) {
                $keyParts[] = $val;
            } elseif (is_int($val) || is_float($val)) {
                $keyParts[] = (string)$val;
            } elseif ($val === null) {
                $keyParts[] = "\1N";
            } elseif ($val === false) {
                $keyParts[] = "\1F";
            } else {
                $keyParts[] = $val === true ? "\1T" : serialize($val);
            }
        }
        return implode("\0", $keyParts);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function accumulateSingleKeySum(string $groupField, string $sumField, string $outField, bool $strict): array
    {
        $groups = [];

        foreach ($this->data as $item) {
            $v = $item[$sumField] ?? null;
            $num = (is_int($v) || is_float($v))
                ? $v
                : $this->resolveNonNativeSumValue($v, $item, $sumField, $strict);

            $val = $item[$groupField] ?? null;
            $gk = is_int($val) || is_string($val) ? $val : LinqInternal::encodeHashKey($val);

            if (isset($groups[$gk])) {
                $groups[$gk][$outField] += $num;
            } else {
                $groups[$gk] = [$groupField => $val, $outField => (float)$num];
            }
        }

        $this->assertFiniteGroupField($groups, $outField);

        return array_values($groups);
    }

    /**
     * @param array<string, mixed> $item
     */
    private function resolveNonNativeSumValue(mixed $v, array $item, string $sumField, bool $strict): int|float
    {
        if ($v === null) {
            if (!array_key_exists($sumField, $item)) {
                throw new InvalidArgumentException("Missing field '{$sumField}' in groupBy aggregation.");
            }
            return 0;
        }

        if (!$strict && is_string($v) && is_numeric($v)) {
            return $v + 0;
        }

        throw new InvalidArgumentException("Invalid non-numeric value in groupBy sum for field '{$sumField}'.");
    }

    /**
     * @param array<int|string, array<string, mixed>> $groups
     */
    private function assertFiniteGroupField(array $groups, string $outField): void
    {
        foreach ($groups as $g) {
            if (!is_finite($g[$outField])) {
                throw new InvalidArgumentException("groupBy sum field '{$outField}' produced a non-finite result.");
            }
        }
    }

    /**
     * Agrupamento padrão (sem agregações explícitas), em uma única passada.
     *
     * @param list<string> $groupingFields
     * @return list<array<string, mixed>>
     * @throws InvalidArgumentException Quando uma coluna mistura valores numéricos reais e não numéricos,
     *                                  ou quando uma soma produz resultado não finito.
     */
    private function accumulateDefaultGroups(array $groupingFields): array
    {
        $groupingMap = array_flip($groupingFields);

        $groups = count($groupingFields) === 1
            ? $this->accumulateDefaultGroupsSingleKey($groupingFields[0], $groupingMap)
            : $this->accumulateDefaultGroupsMultiKey($groupingFields, $groupingMap);

        $this->validateDefaultGroupSums($groups, $groupingMap);

        return array_values($groups);
    }

    /**
     * @param array<string, int> $groupingMap
     * @return array<int|string, array<string, mixed>>
     */
    private function accumulateDefaultGroupsSingleKey(string $single, array $groupingMap): array
    {
        $groups = [];

        foreach ($this->data as $item) {
            $val = $item[$single] ?? null;
            $gk = is_int($val) || is_string($val) ? $val : LinqInternal::encodeHashKey($val);
            $groups[$gk] ??= [$single => $val];

            $row = &$groups[$gk];
            $this->accumulateDefaultRow($row, $item, $groupingMap);
        }
        unset($row);

        return $groups;
    }

    /**
     * @param list<string> $groupingFields
     * @param array<string, int> $groupingMap
     * @return array<int|string, array<string, mixed>>
     */
    private function accumulateDefaultGroupsMultiKey(array $groupingFields, array $groupingMap): array
    {
        $groups = [];
        $hasKeys = $groupingFields !== [];

        foreach ($this->data as $item) {
            if (!$hasKeys) {
                $gk = 0;
                $groups[0] ??= [];
            } else {
                $gk = $this->buildCompositeKey($item, $groupingFields);
                $groups[$gk] ??= $this->initCompositeGroupHeader($item, $groupingFields);
            }

            $row = &$groups[$gk];
            $this->accumulateDefaultRow($row, $item, $groupingMap);
        }
        unset($row);

        return $groups;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $item
     * @param array<string, int> $groupingMap
     */
    private function accumulateDefaultRow(array &$row, array $item, array $groupingMap): void
    {
        foreach ($item as $key => $value) {
            if (isset($groupingMap[$key])) {
                continue;
            }

            if (is_int($value) || is_float($value)) {
                $cur = $row[$key] ?? 0.0;
                if (!is_float($cur)) {
                    throw new InvalidArgumentException(
                        "groupBy: column '{$key}' mixes numeric and non-numeric values; use explicit aggregations."
                    );
                }
                $row[$key] = $cur + $value;
            } elseif ($value === null) {
                $row[$key] ??= null;
            } else {
                $cur = $row[$key] ?? null;
                if ($cur === null) {
                    $row[$key] = $value;
                } elseif (is_float($cur)) {
                    throw new InvalidArgumentException(
                        "groupBy: column '{$key}' mixes numeric and non-numeric values; use explicit aggregations."
                    );
                } elseif ($value > $cur) {
                    $row[$key] = $value;
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $item
     * @param list<string> $groupingFields
     * @return array<string, mixed>
     */
    private function initCompositeGroupHeader(array $item, array $groupingFields): array
    {
        $header = [];
        foreach ($groupingFields as $f) {
            $header[$f] = $item[$f] ?? null;
        }

        return $header;
    }

    /**
     * Executa o agrupamento com agregações compiladas, em uma única passada.
     *
     * @param list<string> $groupingFields
     * @param list<array{0: int, 1: string, 2: string}> $specs [opCode, campoOrigem, campoSaida]
     * @param array<string, mixed> $template Valores iniciais por campo de saída.
     * @return list<array<string, mixed>>
     */
    private function accumulateCustomGroups(
        array $groupingFields,
        array $specs,
        array $template,
        bool $strict
    ): array {
        [$sumOuts, $avgOuts, $cntKeys, $template] = $this->prepareCustomGroupMeta($specs, $template);

        $groups = [];
        $fieldCount = count($groupingFields);
        $single = $groupingFields[0] ?? null;

        foreach ($this->data as $item) {
            if ($fieldCount === 1) {
                $val = $item[$single] ?? null;
                $gk = is_int($val) || is_string($val) ? $val : LinqInternal::encodeHashKey($val);
                $groups[$gk] ??= array_replace([$single => $val], $template);
            } elseif ($fieldCount === 0) {
                $gk = 0;
                $groups[0] ??= $template;
            } else {
                $gk = $this->buildCompositeKey($item, $groupingFields);
                $groups[$gk] ??= array_replace($this->initCompositeGroupHeader($item, $groupingFields), $template);
            }

            $row = &$groups[$gk];
            $this->accumulateCustomRow($row, $item, $specs, $cntKeys, $strict);
        }
        unset($row);

        if ($sumOuts !== [] || $avgOuts !== []) {
            $this->finalizeCustomGroupAggregations($groups, $sumOuts, $avgOuts, $cntKeys);
        }

        return array_values($groups);
    }

    /**
     * @param list<array{0: int, 1: string, 2: string}> $specs
     * @param array<string, mixed> $template
     * @return array{0: list<string>, 1: list<string>, 2: array<string, string>, 3: array<string, mixed>}
     */
    private function prepareCustomGroupMeta(array $specs, array $template): array
    {
        $sumOuts = [];
        $avgOuts = [];

        foreach ($specs as [$op, , $out]) {
            if ($op === LinqInternal::AGG_SUM) {
                $sumOuts[] = $out;
            } elseif ($op === LinqInternal::AGG_AVG) {
                $avgOuts[] = $out;
            }
        }

        $cntKeys = [];
        foreach ($avgOuts as $avgOut) {
            $cntKeys[$avgOut] = "\0n:" . $avgOut;
            $template[$cntKeys[$avgOut]] = 0;
        }

        return [$sumOuts, $avgOuts, $cntKeys, $template];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $item
     * @param list<array{0: int, 1: string, 2: string}> $specs
     * @param array<string, string> $cntKeys
     */
    private function accumulateCustomRow(array &$row, array $item, array $specs, array $cntKeys, bool $strict): void
    {
        foreach ($specs as [$op, $field, $out]) {
            if ($op === LinqInternal::AGG_COUNT_ALL) {
                $row[$out]++;
                continue;
            }

            $v = $item[$field] ?? null;
            if ($v === null && !array_key_exists($field, $item)) {
                throw new InvalidArgumentException("Missing field '{$field}' in groupBy aggregation.");
            }

            switch ($op) {
                case LinqInternal::AGG_SUM:
                    if ($v !== null) {
                        $row[$out] += (is_int($v) || is_float($v)) ? $v : $this->resolveNonNativeGroupValue($v, $field, 'sum', $strict);
                    }
                    break;
                case LinqInternal::AGG_COUNT:
                    if ($v !== null) {
                        $row[$out]++;
                    }
                    break;
                case LinqInternal::AGG_MAX:
                    if ($v !== null && ($row[$out] === null || $v > $row[$out])) {
                        $row[$out] = $v;
                    }
                    break;
                case LinqInternal::AGG_MIN:
                    if ($v !== null && ($row[$out] === null || $v < $row[$out])) {
                        $row[$out] = $v;
                    }
                    break;
                default: // AGG_AVG
                    if ($v !== null) {
                        $row[$out] += (is_int($v) || is_float($v)) ? $v : $this->resolveNonNativeGroupValue($v, $field, 'avg', $strict);
                        $row[$cntKeys[$out]]++;
                    }
                    break;
            }
        }
    }

    private function resolveNonNativeGroupValue(mixed $v, string $field, string $opName, bool $strict): int|float
    {
        if (!$strict && is_string($v) && is_numeric($v)) {
            return $v + 0;
        }

        throw new InvalidArgumentException("Invalid non-numeric value in groupBy {$opName} for field '{$field}'.");
    }

    /**
     * @param array<int|string, array<string, mixed>> $groups
     * @param array<string, int> $groupingMap
     */
    private function validateDefaultGroupSums(array $groups, array $groupingMap): void
    {
        foreach ($groups as $g) {
            foreach ($g as $col => $v) {
                if (is_float($v) && !isset($groupingMap[$col]) && !is_finite($v)) {
                    throw new InvalidArgumentException("groupBy: column '{$col}' produced a non-finite sum.");
                }
            }
        }
    }

    /**
     * @param array<int|string, array<string, mixed>> $groups
     * @param list<string> $sumOuts
     * @param list<string> $avgOuts
     * @param array<string, string> $cntKeys
     */
    private function finalizeCustomGroupAggregations(array &$groups, array $sumOuts, array $avgOuts, array $cntKeys): void
    {
        foreach ($groups as &$g) {
            foreach ($sumOuts as $out) {
                if (!is_finite($g[$out])) {
                    throw new InvalidArgumentException("groupBy sum field '{$out}' produced a non-finite result.");
                }
            }
            foreach ($avgOuts as $out) {
                $ck = $cntKeys[$out];
                $c = $g[$ck];
                unset($g[$ck]);

                if ($c === 0) {
                    $g[$out] = null;
                    continue;
                }

                $avg = $g[$out] / $c;
                if (!is_finite($avg)) {
                    throw new InvalidArgumentException("groupBy avg field '{$out}' produced a non-finite result.");
                }
                $g[$out] = (float)$avg;
            }
        }
        unset($g);
    }
}
