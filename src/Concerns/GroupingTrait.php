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
            return $this;
        }

        [$specs, $template] = $this->compileAggregations($aggregations);

        // Ultra fast-path: 1 chave + 1 soma
        if (count($groupingFields) === 1 && count($specs) === 1 && $specs[0][0] === self::AGG_SUM) {
            [, $sumField, $outField] = $specs[0];
            $this->data = $this->accumulateSingleKeySum($groupingFields[0], $sumField, $outField, $strict);
            return $this;
        }

        $this->data = $this->accumulateCustomGroups($groupingFields, $specs, $template, $strict);
        return $this;
    }

    /**
     * @param array<string, string|array<int|string, string>> $aggregations
     * @return array{0: list<array{0:int,1:string,2:string}>, 1: array<string,mixed>}
     */
    private function compileAggregations(array $aggregations): array
    {
        $opMap = [
            'sum' => self::AGG_SUM,
            'count' => self::AGG_COUNT,
            'max' => self::AGG_MAX,
            'min' => self::AGG_MIN,
            'avg' => self::AGG_AVG,
        ];

        $unaliased = $this->countUnaliasedAggregations($aggregations, $opMap);
        $specs = [];
        $template = [];

        foreach ($aggregations as $operation => $fields) {
            if (is_string($fields)) {
                $fields = [$fields];
            } elseif (!is_array($fields)) {
                continue;
            }
            $op = strtolower((string)$operation);

            foreach ($fields as $key => $fieldOrAlias) {
                if (is_int($key)) {
                    $field = $fieldOrAlias;
                    $out = ($unaliased[$field] ?? 0) > 1 ? "{$field}_({$op})" : $field;
                } else {
                    $field = (string)$key;
                    $out = $fieldOrAlias;
                }

                $opCode = $opMap[$op];
                if ($opCode === self::AGG_COUNT && $field === '*') {
                    $opCode = self::AGG_COUNT_ALL;
                }

                $specs[] = [$opCode, $field, $out];
                $template[$out] = match ($opCode) {
                    self::AGG_SUM => 0.0,
                    self::AGG_COUNT, self::AGG_COUNT_ALL, self::AGG_AVG => 0,
                    default => null,
                };
            }
        }

        return [$specs, $template];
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
            return (string)$this->encodeHashKey($item[$fields[0]] ?? null);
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
            if (is_int($v) || is_float($v)) {
                $num = $v;
            } elseif ($v === null) {
                if (!array_key_exists($sumField, $item)) {
                    throw new InvalidArgumentException("Missing field '{$sumField}' in groupBy aggregation.");
                }
                $num = 0;
            } elseif (!$strict && is_string($v) && is_numeric($v)) {
                $num = $v + 0;
            } else {
                throw new InvalidArgumentException("Invalid non-numeric value in groupBy sum for field '{$sumField}'.");
            }

            $val = $item[$groupField] ?? null;
            $gk = is_int($val) || is_string($val) ? $val : $this->encodeHashKey($val);

            if (isset($groups[$gk])) {
                $groups[$gk][$outField] += $num;
            } else {
                $groups[$gk] = [$groupField => $val, $outField => (float)$num];
            }
        }

        foreach ($groups as $g) {
            if (!is_finite($g[$outField])) {
                throw new InvalidArgumentException("groupBy sum field '{$outField}' produced a non-finite result.");
            }
        }

        return array_values($groups);
    }

    /**
     * Agrupamento padrão (sem agregações explícitas), em uma única passada.
     *
     * Regra por tipo PHP (nunca pelo conteúdo da string):
     * - `int` e `float`: somados (resultado `float`).
     * - Qualquer outro tipo, inclusive strings numéricas como CPF/CEP: maior valor do grupo.
     * - `null`: ignorado (a coluna permanece no resultado como null se não houver outro valor).
     *
     * @param list<string> $groupingFields
     * @return list<array<string, mixed>>
     * @throws InvalidArgumentException Quando uma coluna mistura valores numéricos reais e não numéricos,
     *                                  ou quando uma soma produz resultado não finito.
     */
    private function accumulateDefaultGroups(array $groupingFields): array
    {
        $groups = [];
        $groupingMap = array_flip($groupingFields);
        $fieldCount = count($groupingFields);
        $single = $groupingFields[0] ?? null;

        foreach ($this->data as $item) {
            // 1) Resolve o grupo (única parte que varia conforme o nº de campos)
            if ($fieldCount === 1) {
                $val = $item[$single] ?? null;
                $gk = is_int($val) || is_string($val) ? $val : $this->encodeHashKey($val);
                if (!isset($groups[$gk])) {
                    $groups[$gk] = [$single => $val];
                }
            } elseif ($fieldCount === 0) {
                $gk = 0;
                if (!isset($groups[0])) {
                    $groups[0] = [];
                }
            } else {
                $gk = $this->buildCompositeKey($item, $groupingFields);
                if (!isset($groups[$gk])) {
                    $header = [];
                    foreach ($groupingFields as $f) {
                        $header[$f] = $item[$f] ?? null;
                    }
                    $groups[$gk] = $header;
                }
            }

            // 2) Agrega as colunas que não são chave de grupo
            $row = &$groups[$gk];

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
                    $row[$key] ??= null; // garante a coluna no resultado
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
        unset($row);

        $this->validateDefaultGroupSums($groups, $groupingMap);

        return array_values($groups);
    }

    /**
     * Executa o agrupamento com agregações compiladas, em uma única passada.
     *
     * Para `avg`, o contador de valores válidos de cada grupo fica numa chave interna da própria linha
     * (`"\0n:<alias>"`), removida na finalização. Isso evita um array de contadores por grupo, que
     * dobrava o consumo de memória em agrupamentos de alta cardinalidade.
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
        $groups = [];
        $sumOuts = [];
        $avgOuts = [];

        foreach ($specs as [$op, , $out]) {
            if ($op === self::AGG_SUM) {
                $sumOuts[] = $out;
            } elseif ($op === self::AGG_AVG) {
                $avgOuts[] = $out;
            }
        }

        // Contadores internos de avg (chave oculta por campo de saída)
        $cntKeys = [];
        foreach ($avgOuts as $avgOut) {
            $cntKeys[$avgOut] = "\0n:" . $avgOut;
            $template[$cntKeys[$avgOut]] = 0;
        }

        $fieldCount = count($groupingFields);
        $single = $groupingFields[0] ?? null;

        foreach ($this->data as $item) {
            // 1) Resolve o grupo (única parte que varia conforme o nº de campos)
            if ($fieldCount === 1) {
                $val = $item[$single] ?? null;
                $gk = is_int($val) || is_string($val) ? $val : $this->encodeHashKey($val);
                if (!isset($groups[$gk])) {
                    $groups[$gk] = array_replace([$single => $val], $template);
                }
            } elseif ($fieldCount === 0) {
                $gk = 0;
                if (!isset($groups[0])) {
                    $groups[0] = $template;
                }
            } else {
                $gk = $this->buildCompositeKey($item, $groupingFields);
                if (!isset($groups[$gk])) {
                    $header = [];
                    foreach ($groupingFields as $f) {
                        $header[$f] = $item[$f] ?? null;
                    }
                    $groups[$gk] = array_replace($header, $template);
                }
            }

            // 2) Agrega (corpo único, sem duplicação)
            $row = &$groups[$gk];

            foreach ($specs as [$op, $field, $out]) {
                if ($op === self::AGG_COUNT_ALL) {
                    $row[$out]++;
                    continue;
                }

                $v = $item[$field] ?? null;
                if ($v === null && !array_key_exists($field, $item)) {
                    throw new InvalidArgumentException("Missing field '{$field}' in groupBy aggregation.");
                }

                if ($op === self::AGG_SUM) {
                    if (is_int($v) || is_float($v)) {
                        $row[$out] += $v;
                    } elseif (!$strict && is_string($v) && is_numeric($v)) {
                        $row[$out] += $v + 0;
                    } elseif ($v !== null) {
                        throw new InvalidArgumentException("Invalid non-numeric value in groupBy sum for field '{$field}'.");
                    }
                } elseif ($op === self::AGG_COUNT) {
                    // Semântica SQL: COUNT(campo) ignora null
                    if ($v !== null) {
                        $row[$out]++;
                    }
                } elseif ($op === self::AGG_MAX) {
                    if ($v !== null && ($row[$out] === null || $v > $row[$out])) {
                        $row[$out] = $v;
                    }
                } elseif ($op === self::AGG_MIN) {
                    if ($v !== null && ($row[$out] === null || $v < $row[$out])) {
                        $row[$out] = $v;
                    }
                } elseif ($v !== null) { // AGG_AVG
                    if (is_int($v) || is_float($v)) {
                        $row[$out] += $v;
                    } elseif (!$strict && is_string($v) && is_numeric($v)) {
                        $row[$out] += $v + 0;
                    } else {
                        throw new InvalidArgumentException("Invalid non-numeric value in groupBy avg for field '{$field}'.");
                    }
                    $row[$cntKeys[$out]]++;
                }
            }
        }
        unset($row);

        // 3) Finalização: valida overflow dos totais e resolve as médias
        if ($sumOuts !== [] || $avgOuts !== []) {
            $this->finalizeCustomGroupAggregations($groups, $sumOuts, $avgOuts, $cntKeys);
        }

        return array_values($groups);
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
