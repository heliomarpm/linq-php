<?php

declare(strict_types=1);

namespace HeliomarPM\LinqPHP\Concerns;

use HeliomarPM\LinqPHP\LinqPHP;
use InvalidArgumentException;

/**
 * @internal Métodos de projeção, paginação e operações de conjunto.
 */
trait ProjectionTrait
{
    /**
     * Seleciona os elementos do array de dados com base nas chaves fornecidas ou projeta cada linha via closure.
     *
     * @param string|array<int|string, string|callable>|(callable(array<string, mixed>): array<string, mixed>) $selectors Nome de coluna única, lista de colunas, mapa de aliases/closures ou closure de linha inteira.
     * @param bool $strict Define o comportamento estrito da seleção.
     *
     * @return LinqPHP Retorna a instância atual para encadeamento (fluent interface).
     * @throws InvalidArgumentException Quando strict = true e uma ou mais chaves não existem, ou quando uma closure de linha não retorna array.
     *
     * Exemplo de uso:
     * ```php
     * // Seleção simples, aliases e campo calculado
     * $result = LinqPHP::from($users)
     *     ->select([
     *         'id',
     *         'name'  => 'nome_completo',
     *         'faixa' => fn(array $r): string => $r['age'] >= 30 ? 'Sênior' : 'Pleno',
     *     ])
     *     ->toArray();
     * ```
     */
    public function select(string|array|callable $selectors = [], bool $strict = false): self
    {
        if (is_string($selectors)) {
            $selectors = [$selectors];
        }

        if (!is_array($selectors)) {
            return $this->projectWithCallable($selectors);
        }

        if (count($selectors) === 2 && isset($selectors[0]) && is_object($selectors[0]) && is_callable($selectors)) {
            return $this->projectWithCallable($selectors);
        }

        if ($selectors !== []) {
            $projected = array_is_list($selectors) ? $this->selectColumnList($selectors, $strict) : null;
            if ($projected !== null) {
                $this->data = $projected;
            } else {
                $hasComputed = false;
                foreach ($selectors as $aliasOrField) {
                    if (LinqInternal::isCallableObjectOrArray($aliasOrField)) {
                        $hasComputed = true;
                        break;
                    }
                }
                $this->data = $hasComputed
                    ? $this->selectComputedPlan($selectors, $strict)
                    : $this->selectAliasedColumns($selectors, $strict);
            }
        }

        return $this;
    }

    /**
     * Remove elementos duplicados da coleção, com suporte a projeção de chave por coluna ou closure.
     *
     * Modos de operação:
     * - `null` (padrão): Deduplicação integral do registro via `serialize()` — compatível com arrays aninhados.
     * - `string $keySelector`: Deduplicação por coluna única via lookup direto `O(1)`, eliminando `serialize()` e reduzindo memória em até 80%.
     * - `callable $keySelector`: Deduplicação por chave projetada via closure `fn($item) => $chave` — útil para chaves calculadas.
     *
     * @param string|callable|null $keySelector Campo escalar (string), closure projetora ou null para deduplicação integral.
     * @return self A própria instância fluente com os dados deduplicados.
     *
     * Exemplo de uso:
     * ```php
     * $data = [
     *     ['id' => 1, 'cpf' => '111', 'name' => 'Ana'],
     *     ['id' => 2, 'cpf' => '222', 'name' => 'Bob'],
     *     ['id' => 3, 'cpf' => '111', 'name' => 'Ana Clone'],
     * ];
     *
     * // Deduplicação por coluna (O(1), sem serialize)
     * $result = LinqPHP::from($data)->distinct('cpf')->toArray(); // retorna id=1 e id=2
     *
     * // Deduplicação por closure
     * $result = LinqPHP::from($data)->distinct(fn($item) => strtolower($item['name']))->toArray();
     *
     * // Deduplicação integral (comportamento legado)
     * $result = LinqPHP::from($data)->distinct()->toArray();
     * ```
     */
    public function distinct(string|callable|null $keySelector = null): self
    {
        if (is_string($keySelector)) {
            $this->data = $this->distinctByColumn($keySelector);
        } elseif (LinqInternal::isCallableObjectOrArray($keySelector)) {
            $this->data = $this->distinctByCallable($keySelector);
        } else {
            $this->data = $this->distinctFullRow();
        }

        return $this;
    }

    /**
     * Obtém um número especificado de itens do array de dados.
     *
     * @param int $maxItens O número máximo de itens a serem obtidos.
     * @return LinqPHP A instância atual da classe.
     *
     * * Exemplo de uso:
     * ```php
     * $data = [
     *     ['id' => 1, 'name' => 'John'],
     *     ['id' => 2, 'name' => 'Jane'],
     *     ['id' => 3, 'name' => 'John'],
     * ];
     *
     * $result = LinqPHP::from($data)->take(2)->toArray();
     * // Resultado: [['id' => 1, 'name' => 'John'], ['id' => 2, 'name' => 'Jane']]
     * ```
     */
    public function take(int $maxItens): self
    {
        if ($maxItens <= 0) {
            $this->data = [];
            return $this;
        }

        if ($maxItens >= count($this->data)) {
            return $this;
        }

        $this->data = array_slice($this->data, 0, $maxItens);
        return $this;
    }

    /**
     * Ignora os primeiros itens da coleção, mantendo a interface fluente.
     *
     * @param int $count Quantidade de itens a ignorar.
     * @return self A própria instância com os itens restantes.
     * @throws InvalidArgumentException Quando $count for negativo.
     *
     * Exemplo de uso:
     * ```php
     * $result = LinqPHP::from($data)
     *     ->skip(10)
     *     ->take(5)
     *     ->toArray();
     * ```
     */
    public function skip(int $count): self
    {
        if ($count < 0) {
            throw new InvalidArgumentException('O número de itens a ignorar não pode ser negativo.');
        }

        if ($count === 0) {
            return $this;
        }

        $this->data = array_slice($this->data, $count);
        return $this;
    }

    /**
     * Pagina a coleção utilizando página 1-based e quantidade de itens por página.
     *
     * @param int $page Número da página (mínimo 1).
     * @param int $perPage Quantidade de registros por página (mínimo 1).
     * @return self A própria instância contendo apenas a fatia da página.
     * @throws InvalidArgumentException Quando $page ou $perPage forem menores que 1.
     *
     * Exemplo de uso:
     * ```php
     * $pagina2 = LinqPHP::from($vendas)
     *     ->orderByKey('id')
     *     ->page(2, 10)
     *     ->toArray();
     * ```
     */
    public function page(int $page, int $perPage): self
    {
        if ($page < 1) {
            throw new InvalidArgumentException('O número da página deve ser maior ou igual a 1.');
        }

        if ($perPage < 1) {
            throw new InvalidArgumentException('O número de itens por página deve ser maior ou igual a 1.');
        }

        $offset = ($page - 1) * $perPage;
        $this->data = array_slice($this->data, $offset, $perPage);
        return $this;
    }

    /**
     * Remove da coleção atual os registros presentes em $other (diferença de conjuntos em O(N + M)).
     *
     * @param list<array<string, mixed>> $other Coleção cujos elementos devem ser excluídos.
     * @param string|callable|null $keySelector Coluna escalar, closure projetora ou null para comparação integral.
     * @return self A própria instância contendo os elementos exclusivos da coleção atual.
     *
     * Exemplo de uso:
     * ```php
     * $exclusivos = LinqPHP::from($usuariosA)
     *     ->except($usuariosB, 'id')
     *     ->toArray();
     * ```
     */
    public function except(array $other, string|callable|null $keySelector = null): self
    {
        if ($this->data === []) {
            return $this;
        }

        $otherKeys = [];
        foreach ($other as $item) {
            $otherKeys[$this->resolveItemSetKey($item, $keySelector)] = true;
        }

        $seen = [];
        $result = [];
        foreach ($this->data as $item) {
            $key = $this->resolveItemSetKey($item, $keySelector);
            if (!isset($otherKeys[$key]) && !isset($seen[$key])) {
                $seen[$key] = true;
                $result[] = $item;
            }
        }

        $this->data = $result;
        return $this;
    }

    /**
     * Mantém na coleção atual apenas os registros também presentes em $other (interseção em O(N + M)).
     *
     * @param list<array<string, mixed>> $other Coleção usada para interseção.
     * @param string|callable|null $keySelector Coluna escalar, closure projetora ou null para comparação integral.
     * @return self A própria instância contendo os elementos comuns às duas coleções.
     *
     * Exemplo de uso:
     * ```php
     * $comuns = LinqPHP::from($usuariosA)
     *     ->intersect($usuariosB, 'id')
     *     ->toArray();
     * ```
     */
    public function intersect(array $other, string|callable|null $keySelector = null): self
    {
        if ($this->data === [] || $other === []) {
            $this->data = [];
            return $this;
        }

        $otherKeys = [];
        foreach ($other as $item) {
            $otherKeys[$this->resolveItemSetKey($item, $keySelector)] = true;
        }

        $seen = [];
        $result = [];
        foreach ($this->data as $item) {
            $key = $this->resolveItemSetKey($item, $keySelector);
            if (isset($otherKeys[$key]) && !isset($seen[$key])) {
                $seen[$key] = true;
                $result[] = $item;
            }
        }

        $this->data = $result;
        return $this;
    }

    /**
     * Indexa os registros completos da coleção por uma coluna ou closure projetora de chave.
     *
     * @param string|(callable(array<string, mixed>): (int|string)) $keySelector Coluna escalar ou closure que retorna chave int|string.
     * @return array<int|string, array<string, mixed>> Mapa indexado pela chave extraída.
     * @throws InvalidArgumentException Quando a chave extraída for ausente ou não for int|string.
     *
     * Exemplo de uso:
     * ```php
     * $porId = LinqPHP::from($users)->indexBy('id');
     * // [1 => ['id' => 1, 'name' => 'John'], ...]
     * ```
     */
    public function indexBy(string|callable $keySelector): array
    {
        $indexed = [];
        $isCallable = LinqInternal::isCallableObjectOrArray($keySelector);

        foreach ($this->data as $item) {
            if ($isCallable) {
                $key = $keySelector($item);
            } else {
                $col = (string)$keySelector;
                if (!array_key_exists($col, $item)) {
                    throw new InvalidArgumentException("Index key '{$col}' does not exist in item.");
                }
                $key = $item[$col];
            }

            if (!is_int($key) && !is_string($key)) {
                throw new InvalidArgumentException('Index key must be an int or string.');
            }

            $indexed[$key] = $item;
        }

        return $indexed;
    }

    /**
     * Divide a coleção em lotes (chunks) de tamanho fixo sem mutar a coleção atual.
     *
     * @param int $size Tamanho máximo de cada lote (mínimo 1).
     * @return list<list<array<string, mixed>>> Lista de lotes.
     * @throws InvalidArgumentException Quando $size for menor que 1.
     *
     * Exemplo de uso:
     * ```php
     * $lotes = LinqPHP::from($users)->chunk(50);
     * ```
     */
    public function chunk(int $size): array
    {
        if ($size < 1) {
            throw new InvalidArgumentException('O tamanho do lote (chunk) deve ser maior ou igual a 1.');
        }

        if ($this->data === []) {
            return [];
        }

        return array_chunk($this->data, $size);
    }

    /**
     * Extrai uma coluna da coleção, opcionalmente indexando os valores por outra coluna.
     *
     * @param string $column Nome da coluna a extrair.
     * @param string|null $key Nome da coluna usada como chave, quando informado.
     * @return array<int|string, mixed> Valores extraídos em lista ou indexados por $key.
     *
     * @example
     * ```php
     * $nomes = LinqPHP::from($data)->pluck('name');
     * //output: ['John', 'Jane', 'Bob']
     *
     * // Informe uma segunda coluna para indexar os valores:
     * $nomesPorId = LinqPHP::from($data)->pluck('name', 'id');
     * //output: [1 => 'John', 2 => 'Jane', 3 => 'Bob']
     * ```
     */
    public function pluck(string $column, ?string $key = null): array
    {
        return array_column($this->data, $column, $key);
    }

    /**
     * Projeta cada item da coleção usando uma closure/callable.
     */
    private function projectWithCallable(callable $projector): self
    {
        $resultItems = [];
        foreach ($this->data as $item) {
            $projected = $projector($item);
            if (!is_array($projected)) {
                throw new InvalidArgumentException('Select projection callable must return an array.');
            }
            $resultItems[] = $projected;
        }
        $this->data = $resultItems;
        return $this;
    }

    /**
     * @param list<mixed> $selectors
     * @return list<array<string, mixed>>|null
     */
    private function selectColumnList(array $selectors, bool $strict): ?array
    {
        $selCount = count($selectors);

        if (!$strict) {
            $unrolled = $this->selectColumnListUnrolled($selectors, $selCount);
            if ($unrolled !== null) {
                return $unrolled;
            }
        }

        foreach ($selectors as $sel) {
            if (!is_string($sel)) {
                return null;
            }
        }

        /** @var list<string> $stringSelectors */
        $stringSelectors = $selectors;

        if ($selCount === 1) {
            return $this->selectColumnListStrictSingle($stringSelectors[0]);
        }

        return $strict
            ? $this->selectColumnListStrictMulti($stringSelectors)
            : $this->selectColumnListPermissive($stringSelectors);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function selectColumnListStrictSingle(string $col): array
    {
        $resultItems = [];
        foreach ($this->data as $item) {
            if (!array_key_exists($col, $item)) {
                throw new InvalidArgumentException(
                    LinqInternal::ERR_SELECT_STRICT_MISSING . $col
                );
            }
            $resultItems[] = [$col => $item[$col]];
        }

        return $resultItems;
    }

    /**
     * @param list<string> $stringSelectors
     * @return list<array<string, mixed>>
     */
    private function selectColumnListStrictMulti(array $stringSelectors): array
    {
        $selectorKeys = array_flip($stringSelectors);
        $resultItems = [];

        foreach ($this->data as $item) {
            $missingKeys = array_diff_key($selectorKeys, $item);
            if ($missingKeys !== []) {
                throw new InvalidArgumentException(
                    LinqInternal::ERR_SELECT_STRICT_MISSING . implode(', ', array_keys($missingKeys))
                );
            }

            $row = [];
            foreach ($stringSelectors as $col) {
                $row[$col] = $item[$col];
            }
            $resultItems[] = $row;
        }

        return $resultItems;
    }

    /**
     * @param list<string> $stringSelectors
     * @return list<array<string, mixed>>
     */
    private function selectColumnListPermissive(array $stringSelectors): array
    {
        $resultItems = [];
        foreach ($this->data as $item) {
            $row = [];
            foreach ($stringSelectors as $col) {
                $row[$col] = $item[$col] ?? null;
            }
            $resultItems[] = $row;
        }

        return $resultItems;
    }

    /**
     * @param list<mixed> $selectors
     * @return list<array<string, mixed>>|null
     */
    private function selectColumnListUnrolled(array $selectors, int $selCount): ?array
    {
        if ($selCount < 1 || $selCount > 4) {
            return null;
        }

        foreach ($selectors as $sel) {
            if (!is_string($sel)) {
                return null;
            }
        }

        /** @var list<string> $cols */
        $cols = $selectors;
        $resultItems = [];

        switch ($selCount) {
            case 1:
                $c0 = $cols[0];
                foreach ($this->data as $item) {
                    $resultItems[] = [$c0 => $item[$c0] ?? null];
                }
                break;
            case 2:
                [$c0, $c1] = $cols;
                foreach ($this->data as $item) {
                    $resultItems[] = [$c0 => $item[$c0] ?? null, $c1 => $item[$c1] ?? null];
                }
                break;
            case 3:
                [$c0, $c1, $c2] = $cols;
                foreach ($this->data as $item) {
                    $resultItems[] = [$c0 => $item[$c0] ?? null, $c1 => $item[$c1] ?? null, $c2 => $item[$c2] ?? null];
                }
                break;
            default:
                [$c0, $c1, $c2, $c3] = $cols;
                foreach ($this->data as $item) {
                    $resultItems[] = [
                        $c0 => $item[$c0] ?? null,
                        $c1 => $item[$c1] ?? null,
                        $c2 => $item[$c2] ?? null,
                        $c3 => $item[$c3] ?? null,
                    ];
                }
                break;
        }

        return $resultItems;
    }

    /**
     * @param array<int|string, mixed> $selectors
     * @return list<array<string, mixed>>
     */
    private function selectAliasedColumns(array $selectors, bool $strict): array
    {
        $mapping = $this->buildAliasMapping($selectors);

        if ($strict) {
            return $this->selectAliasedStrict($mapping);
        }

        $resultItems = [];
        $mapCount = count($mapping);

        if ($mapCount === 2) {
            $origFields = array_keys($mapping);
            [$s0, $s1] = $origFields;
            $a0 = $mapping[$s0];
            $a1 = $mapping[$s1];
            foreach ($this->data as $item) {
                $resultItems[] = [$a0 => $item[$s0] ?? null, $a1 => $item[$s1] ?? null];
            }
        } elseif ($mapCount === 3) {
            $origFields = array_keys($mapping);
            [$s0, $s1, $s2] = $origFields;
            $a0 = $mapping[$s0];
            $a1 = $mapping[$s1];
            $a2 = $mapping[$s2];
            foreach ($this->data as $item) {
                $resultItems[] = [
                    $a0 => $item[$s0] ?? null,
                    $a1 => $item[$s1] ?? null,
                    $a2 => $item[$s2] ?? null,
                ];
            }
        } else {
            foreach ($this->data as $item) {
                $selectedItem = [];
                foreach ($mapping as $origField => $aliasField) {
                    $selectedItem[$aliasField] = $item[$origField] ?? null;
                }
                $resultItems[] = $selectedItem;
            }
        }

        return $resultItems;
    }

    /**
     * @param array<int|string, mixed> $selectors
     * @return array<string, string>
     */
    private function buildAliasMapping(array $selectors): array
    {
        $mapping = [];
        foreach ($selectors as $origKey => $aliasOrField) {
            if (!is_string($aliasOrField)) {
                throw new InvalidArgumentException('Select field or alias must be a string or callable.');
            }
            $mapping[is_int($origKey) ? $aliasOrField : $origKey] = $aliasOrField;
        }

        return $mapping;
    }

    /**
     * @param array<string, string> $mapping
     * @return list<array<string, mixed>>
     */
    private function selectAliasedStrict(array $mapping): array
    {
        $origKeysFlip = array_flip(array_keys($mapping));
        $resultItems = [];

        foreach ($this->data as $item) {
            $missingKeys = array_diff_key($origKeysFlip, $item);
            if ($missingKeys !== []) {
                throw new InvalidArgumentException(
                    LinqInternal::ERR_SELECT_STRICT_MISSING . implode(', ', array_keys($missingKeys))
                );
            }

            $selectedItem = [];
            foreach ($mapping as $origField => $aliasField) {
                $selectedItem[$aliasField] = $item[$origField];
            }
            $resultItems[] = $selectedItem;
        }

        return $resultItems;
    }

    /**
     * @param array<int|string, mixed> $selectors
     * @return list<array<string, mixed>>
     */
    private function selectComputedPlan(array $selectors, bool $strict): array
    {
        [$plan, $requiredSourceFields] = $this->compileComputedPlan($selectors);

        if ($strict) {
            return $this->executeComputedPlanStrict($plan, $requiredSourceFields);
        }

        $resultItems = [];
        foreach ($this->data as $item) {
            $selectedItem = [];
            foreach ($plan as $entry) {
                if ($entry['type'] === 'computed' && $entry['callable'] !== null) {
                    $selectedItem[$entry['alias']] = ($entry['callable'])($item);
                } elseif ($entry['source'] !== null) {
                    $selectedItem[$entry['alias']] = $item[$entry['source']] ?? null;
                }
            }
            $resultItems[] = $selectedItem;
        }

        return $resultItems;
    }

    /**
     * @param array<int|string, mixed> $selectors
     * @return array{0: list<array{type: 'field'|'computed', source: string|null, alias: string, callable: callable|null}>, 1: list<string>}
     */
    private function compileComputedPlan(array $selectors): array
    {
        $plan = [];
        $requiredSourceFields = [];

        foreach ($selectors as $origKey => $aliasOrField) {
            if (LinqInternal::isCallableObjectOrArray($aliasOrField)) {
                if (!is_string($origKey) || $origKey === '') {
                    throw new InvalidArgumentException('Computed select columns must define a non-empty string alias.');
                }
                $plan[] = [
                    'type' => 'computed',
                    'source' => null,
                    'alias' => $origKey,
                    'callable' => $aliasOrField,
                ];
            } elseif (!is_string($aliasOrField)) {
                throw new InvalidArgumentException('Select field or alias must be a string or callable.');
            } else {
                $source = is_int($origKey) ? $aliasOrField : $origKey;
                $plan[] = [
                    'type' => 'field',
                    'source' => $source,
                    'alias' => $aliasOrField,
                    'callable' => null,
                ];
                $requiredSourceFields[] = $source;
            }
        }

        return [$plan, $requiredSourceFields];
    }

    /**
     * @param list<array{type: 'field'|'computed', source: string|null, alias: string, callable: callable|null}> $plan
     * @param list<string> $requiredSourceFields
     * @return list<array<string, mixed>>
     */
    private function executeComputedPlanStrict(array $plan, array $requiredSourceFields): array
    {
        $origKeysFlip = array_flip($requiredSourceFields);
        $resultItems = [];

        foreach ($this->data as $item) {
            $missingKeys = array_diff_key($origKeysFlip, $item);
            if ($missingKeys !== []) {
                throw new InvalidArgumentException(
                    LinqInternal::ERR_SELECT_STRICT_MISSING . implode(', ', array_keys($missingKeys))
                );
            }

            $selectedItem = [];
            foreach ($plan as $entry) {
                if ($entry['type'] === 'computed' && $entry['callable'] !== null) {
                    $selectedItem[$entry['alias']] = ($entry['callable'])($item);
                } elseif ($entry['source'] !== null) {
                    $selectedItem[$entry['alias']] = $item[$entry['source']];
                }
            }
            $resultItems[] = $selectedItem;
        }

        return $resultItems;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function distinctByColumn(string $keySelector): array
    {
        $seenItems = [];
        $resultItems = [];

        foreach ($this->data as $item) {
            $val = $item[$keySelector] ?? null;
            $key = is_int($val) || is_string($val) ? $val : LinqInternal::encodeHashKey($val);
            if (!isset($seenItems[$key])) {
                $seenItems[$key] = true;
                $resultItems[] = $item;
            }
        }

        return $resultItems;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function distinctByCallable(callable $keySelector): array
    {
        $seenItems = [];
        $resultItems = [];

        foreach ($this->data as $item) {
            $key = LinqInternal::encodeHashKey($keySelector($item));
            if (!isset($seenItems[$key])) {
                $seenItems[$key] = true;
                $resultItems[] = $item;
            }
        }

        return $resultItems;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function distinctFullRow(): array
    {
        $seenItems = [];
        $resultItems = [];

        foreach ($this->data as $item) {
            $itemHash = serialize($item);
            if (!isset($seenItems[$itemHash])) {
                $seenItems[$itemHash] = true;
                $resultItems[] = $item;
            }
        }

        return $resultItems;
    }

    /**
     * Resolve a chave de identidade de um item para operações de conjunto (except/intersect).
     *
     * @param array<string, mixed> $item
     */
    private function resolveItemSetKey(array $item, string|callable|null $keySelector): int|string
    {
        if (is_string($keySelector)) {
            return LinqInternal::encodeHashKey($item[$keySelector] ?? null);
        }

        if (LinqInternal::isCallableObjectOrArray($keySelector)) {
            return LinqInternal::encodeHashKey($keySelector($item));
        }

        return serialize($item);
    }
}
