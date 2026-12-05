<?php

declare(strict_types=1);

namespace HeliomarPM\LinqPHP;

use ArrayIterator;
use Closure;
use Countable;
use InvalidArgumentException;
use IteratorAggregate;
use JsonSerializable;
use OverflowException;
use ReflectionFunction;
use stdClass;
use Traversable;
use UnderflowException;

/**
 * @implements IteratorAggregate<int, array<string, mixed>>
 */
class LinqPHP implements Countable, IteratorAggregate, JsonSerializable
{
    private const AGG_SUM = 0;
    private const AGG_COUNT = 1;
    private const AGG_MAX = 2;
    private const AGG_MIN = 3;
    private const AGG_AVG = 4;
    private const AGG_COUNT_ALL = 5;

    private static ?bool $hasMbString = null;

    /** @var list<array<string, mixed>> */
    private array $data;
    private readonly float $startTime;
    private readonly int $startMemory;

    /**
     * Inicializa uma nova instância da classe com a coleção fornecida.
     *
     * @param list<array<string, mixed>> $data Coleção inicial de registros associativos.
     *
     * Exemplo de uso:
     * ```php
     * $linq = new LinqPHP([
     *     ['id' => 1, 'name' => 'John'],
     *     ['id' => 2, 'name' => 'Jane'],
     * ]);
     * ```
     */
    public function __construct(array $data)
    {
        $this->startTime = microtime(true);
        $this->startMemory = memory_get_usage(false);
        $this->setData($data);
    }

    /**
     * Cria uma nova instância da classe usando os dados fornecidos.
     *
     * @param list<array<string, mixed>> $data Os dados para inicializar o objeto.
     * @return LinqPHP O objeto recém-criado.
     *
     * * Exemplo de uso:
     *
     * ```php
     * $data = [
     *     ['id' => 1, 'name' => 'John'],
     *     ['id' => 2, 'name' => 'Jane'],
     * ];
     *
     * $linq = LinqPHP::from($data);
     *
     * Resultado: [
     *     ['id' => 1, 'name' => 'John'],
     *     ['id' => 2, 'name' => 'Jane'],
     * ]
     * ```
     */
    public static function from(array $data): self
    {
        return new self($data);
    }


    /**
     * Concatena dois arrays em um único array preservando todos os elementos e chaves.
     *
     * @param list<array<string, mixed>>|non-empty-array<string, mixed> $unionData O array a ser concatenado com o array atual.
     * @return LinqPHP Retorna a instância atual da classe.
     *
     * * Exemplo de uso:
     * ```php
     * $data = [
     *     ['id' => 1, 'name' => 'John'],
     *     ['id' => 2, 'name' => 'Jane'],
     * ];
     *
     * $array2 = [
     *     ['id' => 1, 'age' => 25],
     *     ['id' => 3, 'age' => 30],
     * ];
     *
     * $result = LinqPHP::from($data)->unionAll($array2)->toArray();
     *
     * Resultado: [
     *     ['id' => 1, 'name' => 'John', 'age' => null],
     *     ['id' => 1, 'name' => null, 'age' => 25],
     *     ['id' => 2, 'name' => 'Jane', 'age' => null],
     *     ['id' => 3, 'name' => null, 'age' => 30],
     * ]
     * ```
     */
    public function unionAll(array $unionData): self
    {
        if ($this->data === []) {
            $this->data = $this->normalizeCollection($unionData);
            return $this;
        }

        if ($unionData === []) {
            return $this;
        }

        $unionData = $this->normalizeCollection($unionData);

        $firstLeft = reset($this->data);
        $firstRight = reset($unionData);

        if (is_array($firstLeft) && is_array($firstRight)) {
            $leftKeys = array_keys($firstLeft);
            $rightKeys = array_keys($firstRight);

            if ($leftKeys === $rightKeys && $leftKeys !== []) {
                $keyCount = count($leftKeys);
                if (
                    $this->hasUniformKeys($this->data, $leftKeys, $keyCount)
                    && $this->hasUniformKeys($unionData, $leftKeys, $keyCount)
                ) {
                    $this->data = array_merge($this->data, $unionData);
                    return $this;
                }
            }
        }

        $this->data = $this->mergeHeterogeneousCollections($this->data, $unionData);
        return $this;
    }

    /**
     * Junta o array atual com outro array com base em campos relacionados.
     *
     * @param list<array<string, mixed>> $joinData O array a ser unido.
     * @param JoinType $joinType O tipo de união a ser realizada. Os valores válidos são "INNER", "LEFT", "RIGHT" ou "FULL". O padrão é "INNER".
     * @param string|array<int|string, string> $relatedFields Os campos (ou nome de campo único) usados para determinar a relação entre os arrays. O padrão é um array vazio.
     * @return LinqPHP O objeto atual com o array unido.
     *
     * * Exemplo de uso:
     * ```php
     * $data = [
     *     ['id' => 1, 'name' => 'John', 'id_course' => 1],
     *     ['id' => 2, 'name' => 'Jane', 'id_course' => 1],
     * ];
     *
     * $array2 = [
     *     ['id' => 1, 'age' => 25, 'course_id' => 1],
     *     ['id' => 1, 'age' => 25, 'course_id' => 2],
     *     ['id' => 3, 'age' => 30, 'course_id' => 1],
     * ];
     *
     * $result = LinqPHP::from($data)->join($array2, JoinType::INNER, ['id', 'id_course'=>'course_id'])->toArray();;
     *
     * Resultado: [
     *     ['id' => 1, 'name' => 'John', 'id_course' => 1, 'age' => 25, 'course_id' => 1],
     * ]
     * ```
     */
    public function join(array $joinData, JoinType $joinType, string|array $relatedFields): self
    {
        [$leftFields, $rightFields] = $this->normalizeJoinFields($relatedFields);

        if (count($rightFields) === 1 && count($leftFields) === 1) {
            $singleRight = $rightFields[0];
            $singleLeft = $leftFields[0];
            $rightIndex = $this->indexJoinRightSingleKey($joinData, $singleRight);

            if ($joinType === JoinType::INNER) {
                $this->data = $this->joinSingleKeyInner($rightIndex, $singleLeft);
                return $this;
            }

            if ($joinType === JoinType::LEFT) {
                $this->data = $this->joinSingleKeyLeft($joinData, $rightIndex, $singleLeft);
                return $this;
            }

            $this->data = $this->joinSingleKeyRightOrFull($joinData, $joinType, $rightIndex, $singleLeft, $singleRight);
            return $this;
        }

        $this->data = $this->joinCompositeKey($joinData, $joinType, $leftFields, $rightFields);
        return $this;
    }

    /**
     * Realiza uma união do tipo LEFT JOIN com outro array com base em campos relacionados.
     * Preserva todos os registros da coleção atual e preenche colunas ausentes do array unido com null.
     *
     * @param list<array<string, mixed>> $joinData O array a ser unido.
     * @param string|array<int|string, string> $relatedFields Os campos (ou campo único) usados para determinar a relação entre os arrays.
     * @return LinqPHP O objeto atual com o array unido.
     *
     * * Exemplo de uso:
     * ```php
     * $result = LinqPHP::from($users)
     *     ->leftJoin($courses, ['course_id' => 'id_course'])
     *     ->toArray();
     * ```
     */
    public function leftJoin(array $joinData, string|array $relatedFields): self
    {
        return $this->join($joinData, JoinType::LEFT, $relatedFields);
    }

    /**
     * Realiza uma união do tipo RIGHT JOIN com outro array com base em campos relacionados.
     * Preserva todos os registros do array da direita e preenche colunas ausentes da coleção atual com null.
     *
     * @param list<array<string, mixed>> $joinData O array a ser unido.
     * @param string|array<int|string, string> $relatedFields Os campos (ou campo único) usados para determinar a relação entre os arrays.
     * @return LinqPHP O objeto atual com o array unido.
     *
     * * Exemplo de uso:
     * ```php
     * $result = LinqPHP::from($users)
     *     ->rightJoin($courses, ['course_id' => 'id_course'])
     *     ->toArray();
     * ```
     */
    public function rightJoin(array $joinData, string|array $relatedFields): self
    {
        return $this->join($joinData, JoinType::RIGHT, $relatedFields);
    }

    /**
     * Realiza uma união do tipo FULL JOIN com outro array com base em campos relacionados.
     * Retorna todos os registros de ambos os arrays, preenchendo correspondências ausentes com null.
     *
     * @param list<array<string, mixed>> $joinData O array a ser unido.
     * @param string|array<int|string, string> $relatedFields Os campos (ou campo único) usados para determinar a relação entre os arrays.
     * @return LinqPHP O objeto atual com o array unido.
     *
     * * Exemplo de uso:
     * ```php
     * $result = LinqPHP::from($users)
     *     ->fullJoin($courses, ['course_id' => 'id_course'])
     *     ->toArray();
     * ```
     */
    public function fullJoin(array $joinData, string|array $relatedFields): self
    {
        return $this->join($joinData, JoinType::FULL, $relatedFields);
    }

    /**
     * Realiza uma união do tipo INNER JOIN com outro array com base em campos relacionados.
     * Retorna apenas os registros que possuem correspondência em ambas as coleções.
     *
     * @param list<array<string, mixed>> $joinData O array a ser unido.
     * @param string|array<int|string, string> $relatedFields Os campos (ou campo único) usados para determinar a relação entre os arrays.
     * @return LinqPHP O objeto atual com o array unido.
     *
     * * Exemplo de uso:
     * ```php
     * $result = LinqPHP::from($users)
     *     ->innerJoin($courses, ['course_id' => 'id_course'])
     *     ->toArray();
     * ```
     */
    public function innerJoin(array $joinData, string|array $relatedFields): self
    {
        return $this->join($joinData, JoinType::INNER, $relatedFields);
    }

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
        return $this->where([$field, 'not in', $values], $caseSensitive);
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
        return $this->where([$field, 'is null', null]);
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
        return $this->where([$field, 'is not null', null]);
    }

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
        } elseif (!is_array($selectors)) {
            return $this->projectWithCallable($selectors);
        }

        if ($selectors === []) {
            return $this;
        }

        if (count($selectors) === 2 && isset($selectors[0]) && is_object($selectors[0]) && is_callable($selectors)) {
            return $this->projectWithCallable($selectors);
        }

        if (array_is_list($selectors)) {
            $projected = $this->selectColumnList($selectors, $strict);
            if ($projected !== null) {
                $this->data = $projected;
                return $this;
            }
        }

        $hasComputed = false;
        foreach ($selectors as $aliasOrField) {
            if ($this->isCallableObjectOrArray($aliasOrField)) {
                $hasComputed = true;
                break;
            }
        }

        $this->data = $hasComputed
            ? $this->selectComputedPlan($selectors, $strict)
            : $this->selectAliasedColumns($selectors, $strict);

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
        $seenItems = [];
        $resultItems = [];

        if (is_string($keySelector)) {
            // Fast-path: deduplicação por coluna escalar — O(1) via lookup direto sem colisão null/''/false
            foreach ($this->data as $item) {
                $val = $item[$keySelector] ?? null;
                $key = is_int($val) || is_string($val) ? $val : $this->encodeHashKey($val);
                if (!isset($seenItems[$key])) {
                    $seenItems[$key] = true;
                    $resultItems[] = $item;
                }
            }
        } elseif ($this->isCallableObjectOrArray($keySelector)) {
            // Deduplicação por closure projetora de chave
            foreach ($this->data as $item) {
                $key = $this->encodeHashKey($keySelector($item));
                if (!isset($seenItems[$key])) {
                    $seenItems[$key] = true;
                    $resultItems[] = $item;
                }
            }
        } else {
            // Fallback integral: deduplicação completa do registro via serialize()
            foreach ($this->data as $item) {
                $itemHash = serialize($item);
                if (!isset($seenItems[$itemHash])) {
                    $seenItems[$itemHash] = true;
                    $resultItems[] = $item;
                }
            }
        }

        $this->data = $resultItems;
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

        if ($this->isCallableObjectOrArray($key)) {
            $this->sortWithCallable($key, $isDesc);
            return $this;
        }

        $field = (string)$key;
        $data = array_column($this->data, $field);

        if ($data === []) {
            throw new InvalidArgumentException('This field does not exist for sorting.');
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

        if (is_string($fields) || $this->isCallableObjectOrArray($fields)) {
            return $this->orderByKey($fields);
        }

        $singleComparator = $this->resolveSingleComparator($fields);
        if ($singleComparator !== null) {
            return $this->orderByKey($singleComparator[0], $singleComparator[1]);
        }

        $sortOrders = [];
        foreach ($fields as $key => $value) {
            $callable = null;
            $sort = SORT_ASC;
            $field = null;

            if ($this->isCallableObjectOrArray($value)) {
                $callable = $value;
            } elseif (is_array($value) && isset($value[0]) && $this->isCallableObjectOrArray($value[0])) {
                $callable = $value[0];
                $sort = $this->resolveSortDirection($value[1] ?? false);
            } elseif (is_numeric($key)) {
                $field = (string)$value;
            } else {
                $field = (string)$key;
                $sort = $this->resolveSortDirection($value);
            }

            if ($callable !== null) {
                $column = $this->extractOrderByColumn($callable);
            } else {
                $column = array_column($this->data, (string)$field);
                if ($column === []) {
                    throw new InvalidArgumentException('This field does not exist for sorting.');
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
     * Retorna a coleção processada como uma lista de arrays associativos.
     *
     * @return list<array<string, mixed>>
     *
     * Exemplo de uso:
     * ```php
     * $dados = LinqPHP::from($users)
     *     ->where(['status', 'active'])
     *     ->toArray();
     * ```
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * Permite iterar diretamente sobre a instância com `foreach ($linq as $item)`.
     *
     * @return Traversable<int, array<string, mixed>>
     *
     * Exemplo de uso:
     * ```php
     * $consulta = LinqPHP::from($users)->where(['status', 'active']);
     * foreach ($consulta as $item) {
     *     // iteração direta via IteratorAggregate
     * }
     * ```
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->data);
    }

    /**
     * Permite serializar diretamente a instância com `json_encode($linq)`.
     *
     * @return list<array<string, mixed>>
     *
     * Exemplo de uso:
     * ```php
     * $json = json_encode(LinqPHP::from($users)->where(['status', 'active']));
     * ```
     */
    public function jsonSerialize(): array
    {
        return $this->data;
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
        $isCallable = $this->isCallableObjectOrArray($keySelector);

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
     * Converte o objeto atual em um objeto stdClass.
     *
     * @return stdClass {elapsedTime: string, memoryUsed: string, count: int, data: list<array<string, mixed>>} O objeto convertido.
     *
     * * Exemplo de saída:
     * ```php
     * $result = LinqPHP::from($data)->toObject();
     * echo $result->elapsedTime; // Output: 0.016000
     * echo $result->memoryUsed; // Output: 12.50 MD
     * echo $result->count; // Output: 10_000
     * echo $result->data; // Output: list<array<string, mixed>>
     * ```
     */
    public function toObject(): stdClass
    {
        $statistic = $this->statisticUsage();

        $result = new stdClass();
        $result->elapsedTime = $statistic['elapsedTime'];
        $result->memoryUsed = $statistic['memoryUsed'];
        $result->count = count($this->data);
        $result->data = $this->data;

        /** @deprecated use $result->data instead */
        $result->rows = $this->data;

        return $result;
    }

    /**
     * Retorna o primeiro elemento da coleção, ou um valor padrão caso a coleção esteja vazia
     * ou nenhum elemento satisfaça o predicado fornecido.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para testar cada elemento.
     * @param mixed $default Valor retornado caso nenhum elemento corresponda. Padrão é null.
     * @return mixed O primeiro item correspondente ou o valor padrão.
     *
     * * Exemplo de uso:
     * ```php
     * // Retorna o primeiro item ou null se vazio:
     * $primeiro = LinqPHP::from($users)->firstOrDefault();
     *
     * // Retorna o primeiro item que satisfaz o predicado:
     * $user = LinqPHP::from($users)->firstOrDefault(fn($u) => $u['id'] === 10);
     *
     * // Com valor padrão customizado quando não encontrar:
     * $user = LinqPHP::from($users)->firstOrDefault(fn($u) => $u['id'] === 999, default: ['id' => 0]);
     * ```
     */
    public function firstOrDefault(?callable $predicate = null, mixed $default = null): mixed
    {
        if ($this->data === []) {
            return $default;
        }

        if ($predicate === null) {
            $firstKey = array_key_first($this->data);
            return $firstKey !== null ? $this->data[$firstKey] : $default;
        }

        foreach ($this->data as $item) {
            if ($predicate($item)) {
                return $item;
            }
        }

        return $default;
    }

    /**
     * Retorna o primeiro elemento da coleção ou que satisfaça o predicado.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para testar cada elemento.
     * @return mixed O primeiro item correspondente.
     * @throws UnderflowException Quando a coleção está vazia ou nenhum item corresponde.
     *
     * Exemplo de uso:
     * ```php
     * $primeiro = LinqPHP::from($users)->first();
     * $admin    = LinqPHP::from($users)->first(fn(array $u): bool => $u['role'] === 'admin');
     * ```
     */
    public function first(?callable $predicate = null): mixed
    {
        foreach ($this->data as $item) {
            if ($predicate === null || $predicate($item)) {
                return $item;
            }
        }

        throw new UnderflowException(
            $predicate === null
            ? 'A coleção está vazia.'
            : 'Nenhum elemento da coleção satisfaz o predicado.'
        );
    }

    /**
     * Retorna o último elemento da coleção ou que satisfaça o predicado.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para testar cada elemento.
     * @return mixed O último item correspondente.
     * @throws UnderflowException Quando a coleção está vazia ou nenhum item corresponde.
     *
     * Exemplo de uso:
     * ```php
     * $ultimo      = LinqPHP::from($users)->last();
     * $ultimoAtivo = LinqPHP::from($users)->last(fn(array $u): bool => $u['status'] === 'active');
     * ```
     */
    public function last(?callable $predicate = null): mixed
    {
        $count = count($this->data);
        if ($count === 0) {
            throw new UnderflowException('A coleção está vazia.');
        }

        if ($predicate === null) {
            return $this->data[$count - 1];
        }

        for ($i = $count - 1; $i >= 0; $i--) {
            $item = $this->data[$i];
            if ($predicate($item)) {
                return $item;
            }
        }

        throw new UnderflowException('Nenhum elemento da coleção satisfaz o predicado.');
    }

    /**
     * Retorna o último elemento da coleção, ou um valor padrão se nenhum item corresponder.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para testar cada elemento.
     * @param mixed $default Valor retornado quando não houver correspondência. Padrão é null.
     * @return mixed O último item correspondente ou o valor padrão.
     *
     * Exemplo de uso:
     * ```php
     * $ultimo = LinqPHP::from($users)->lastOrDefault(
     *     fn(array $u): bool => $u['status'] === 'active',
     *     default: ['id' => 0, 'name' => 'Visitante']
     * );
     * ```
     */
    public function lastOrDefault(?callable $predicate = null, mixed $default = null): mixed
    {
        $count = count($this->data);
        if ($count === 0) {
            return $default;
        }

        if ($predicate === null) {
            return $this->data[$count - 1];
        }

        for ($i = $count - 1; $i >= 0; $i--) {
            $item = $this->data[$i];
            if ($predicate($item)) {
                return $item;
            }
        }

        return $default;
    }

    /**
     * Retorna o único elemento da coleção (ou que satisfaça o predicado), lançando exceção se houver 0 ou mais de 1.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para testar cada elemento.
     * @return mixed O único item correspondente.
     * @throws UnderflowException Quando a coleção está vazia ou nenhum item corresponde.
     * @throws OverflowException Quando mais de um item corresponde.
     *
     * Exemplo de uso:
     * ```php
     * $usuario = LinqPHP::from($users)->single(fn(array $u): bool => $u['id'] === 10);
     * ```
     */
    public function single(?callable $predicate = null): mixed
    {
        $found = false;
        $match = null;

        if ($predicate === null) {
            $count = count($this->data);
            if ($count === 0) {
                throw new UnderflowException('A coleção está vazia.');
            }
            if ($count > 1) {
                throw new OverflowException('A coleção contém mais de um elemento.');
            }
            return $this->data[0];
        }

        foreach ($this->data as $item) {
            if ($predicate($item)) {
                if ($found) {
                    throw new OverflowException('Mais de um elemento da coleção satisfaz o predicado.');
                }
                $match = $item;
                $found = true;
            }
        }

        if (!$found) {
            throw new UnderflowException('Nenhum elemento da coleção satisfaz o predicado.');
        }

        return $match;
    }

    /**
     * Retorna o único elemento correspondente, ou um valor padrão se não houver correspondência.
     * Lança OverflowException caso mais de um elemento corresponda.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para testar cada elemento.
     * @param mixed $default Valor retornado quando nenhum item corresponder.
     * @return mixed O único item correspondente ou $default.
     * @throws OverflowException Quando mais de um item corresponde.
     *
     * Exemplo de uso:
     * ```php
     * $usuario = LinqPHP::from($users)->singleOrDefault(
     *     fn(array $u): bool => $u['email'] === 'admin@empresa.com',
     *     default: null
     * );
     * ```
     */
    public function singleOrDefault(?callable $predicate = null, mixed $default = null): mixed
    {
        if ($predicate === null) {
            $count = count($this->data);
            if ($count === 0) {
                return $default;
            }
            if ($count > 1) {
                throw new OverflowException('A coleção contém mais de um elemento.');
            }
            return $this->data[0];
        }

        $found = false;
        $match = null;

        foreach ($this->data as $item) {
            if ($predicate($item)) {
                if ($found) {
                    throw new OverflowException('Mais de um elemento da coleção satisfaz o predicado.');
                }
                $match = $item;
                $found = true;
            }
        }

        return $found ? $match : $default;
    }

    /**
     * Verifica se a coleção possui algum elemento correspondente.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para testar cada elemento.
     * @return bool True quando algum elemento corresponder; sem predicado, indica se a coleção não está vazia.
     *
     * Exemplo de uso:
     * ```php
     * $temAdmin = LinqPHP::from($users)->any(fn(array $u): bool => $u['role'] === 'admin');
     * ```
     */
    public function any(?callable $predicate = null): bool
    {
        if ($predicate === null) {
            return $this->data !== [];
        }

        foreach ($this->data as $item) {
            if ($predicate($item)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verifica se todos os elementos da coleção satisfazem o predicado.
     *
     * @param callable(array<string, mixed>): bool $predicate Função para testar cada elemento.
     * @return bool False ao encontrar o primeiro elemento que não corresponder; true para coleção vazia.
     *
     * Exemplo de uso:
     * ```php
     * $todosAtivos = LinqPHP::from($users)->all(fn(array $u): bool => $u['status'] === 'active');
     * ```
     */
    public function all(callable $predicate): bool
    {
        foreach ($this->data as $item) {
            if (!$predicate($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Retorna o número de elementos na coleção, opcionalmente filtrados por um predicado.
     *
     * @param (callable(array<string, mixed>): bool)|null $predicate Função opcional para contar apenas itens correspondentes.
     * @return int O número de itens.
     *
     * * Exemplo de uso:
     * ```php
     * $total = LinqPHP::from($vendas)->count();
     * $concluidas = LinqPHP::from($vendas)->count(fn($v) => $v['status'] === 'concluido');
     * ```
     */
    public function count(?callable $predicate = null): int
    {
        if ($predicate === null) {
            return count($this->data);
        }

        $c = 0;
        foreach ($this->data as $item) {
            if ($predicate($item)) {
                $c++;
            }
        }

        return $c;
    }

    /**
     * Conta os registros em que o campo informado não é null (equivale a `COUNT(campo)` do SQL).
     * Não altera a coleção. Para contar todos os registros, use `count()`.
     *
     * @param string $field Nome do campo a verificar.
     * @return int Quantidade de registros com valor não nulo.
     * @throws InvalidArgumentException Quando o campo não existe no registro.
     *
     * Exemplo de uso:
     * ```php
     * $comEmail = LinqPHP::from($users)->countNotNull('email');
     * ```
     */
    public function countNotNull(string $field): int
    {
        $c = 0;

        foreach ($this->data as $item) {
            if (($item[$field] ?? null) !== null) {
                $c++;
            } elseif (!array_key_exists($field, $item)) {
                throw new InvalidArgumentException("Missing field '{$field}' in countNotNull aggregation.");
            }
        }

        return $c;
    }

    /**
     * Calcula a soma numérica de uma coluna ou valor projetado por uma função.
     *
     * @param string|(callable(array<string, mixed>): mixed) $field Nome da coluna ou closure que retorna o valor numérico.
     * @param bool $strict Quando true, aceita apenas `int` e `float` finitos (rejeita strings numéricas).
     * @return int|float O total somado (retorna 0 para coleção vazia).
     * @throws InvalidArgumentException Quando o campo está ausente ou o valor é não numérico / não finito.
     *
     * * Exemplo de uso:
     * ```php
     * $totalQtd = LinqPHP::from($itens)->sum('qtd');
     * $totalFaturado = LinqPHP::from($itens)->sum(fn($i) => $i['qtd'] * $i['preco'], strict: true);
     * ```
     */
    public function sum(string|callable $field, bool $strict = false): int|float
    {
        if ($this->data === []) {
            return 0;
        }

        return $this->isCallableObjectOrArray($field)
            ? $this->sumWithCallable($field, $strict)
            : $this->sumByField((string)$field, $strict);
    }

    /**
     * Calcula a média aritmética de uma coluna ou valor projetado por uma função, descartando valores null.
     *
     * @param string|(callable(array<string, mixed>): mixed) $field Nome da coluna ou closure que retorna o valor numérico.
     * @param bool $strict Quando true, aceita apenas `int` e `float` finitos (rejeita strings numéricas).
     * @return float|null A média aritmética ou null caso a coleção esteja vazia ou todos os valores sejam null.
     * @throws InvalidArgumentException Quando o campo está ausente ou o valor é não numérico / não finito.
     *
     * * Exemplo de uso:
     * ```php
     * $ticketMedio = LinqPHP::from($vendas)->avg('valor');
     * ```
     */
    public function avg(string|callable $field, bool $strict = false): ?float
    {
        if ($this->data === []) {
            return null;
        }

        return $this->isCallableObjectOrArray($field)
            ? $this->avgWithCallable($field, $strict)
            : $this->avgByField((string)$field, $strict);
    }

    /**
     * Retorna o menor valor de uma coluna ou calculado por uma função.
     *
     * @param string|(callable(array<string, mixed>): mixed) $field Nome da coluna ou closure de projeção.
     * @return mixed O menor valor encontrado, ou null caso a coleção esteja vazia.
     * @throws InvalidArgumentException Quando o campo informado não existe no registro.
     *
     * * Exemplo de uso:
     * ```php
     * $menorPreco = LinqPHP::from($produtos)->min('preco');
     * ```
     */
    public function min(string|callable $field): mixed
    {
        if ($this->data === []) {
            return null;
        }

        $min = null;

        if ($this->isCallableObjectOrArray($field)) {
            foreach ($this->data as $item) {
                $v = $field($item);
                if ($v !== null && ($min === null || $v < $min)) {
                    $min = $v;
                }
            }
            return $min;
        }

        $name = (string)$field;
        foreach ($this->data as $item) {
            $v = $item[$name] ?? null;
            if ($v === null) {
                if (!array_key_exists($name, $item)) {
                    throw new InvalidArgumentException("Missing field '{$name}' in min aggregation.");
                }
                continue;
            }
            if ($min === null || $v < $min) {
                $min = $v;
            }
        }

        return $min;
    }

    /**
     * Retorna o maior valor de uma coluna ou calculado por uma função.
     *
     * @param string|(callable(array<string, mixed>): mixed) $field Nome da coluna ou closure de projeção.
     * @return mixed O maior valor encontrado, ou null caso a coleção esteja vazia.
     * @throws InvalidArgumentException Quando o campo informado não existe no registro.
     *
     * * Exemplo de uso:
     * ```php
     * $maiorPreco = LinqPHP::from($produtos)->max('preco');
     * ```
     */
    public function max(string|callable $field): mixed
    {
        if ($this->data === []) {
            return null;
        }

        $max = null;

        if ($this->isCallableObjectOrArray($field)) {
            foreach ($this->data as $item) {
                $v = $field($item);
                if ($v !== null && ($max === null || $v > $max)) {
                    $max = $v;
                }
            }
            return $max;
        }

        $name = (string)$field;
        foreach ($this->data as $item) {
            $v = $item[$name] ?? null;
            if ($v === null) {
                if (!array_key_exists($name, $item)) {
                    throw new InvalidArgumentException("Missing field '{$name}' in max aggregation.");
                }
                continue;
            }
            if ($max === null || $v > $max) {
                $max = $v;
            }
        }

        return $max;
    }

    /**
     * @param list<array<string, mixed>> $data
     */
    protected function setData(array $data, string $context = 'setData'): void
    {
        $this->data = $this->assertJsonCollection($data, $context);
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function assertJsonCollection(mixed $data, string $context = ''): array
    {
        if (!is_array($data)) {
            throw new InvalidArgumentException($context . ' deve ser um array');
        }

        if (!array_is_list($data)) {
            throw new InvalidArgumentException($context . ' deve ser um array indexado (lista)');
        }

        return $data;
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
     * @param list<array<string, mixed>>|non-empty-array<string, mixed> $data
     * @return list<array<string, mixed>>
     */
    private function normalizeCollection(array $data): array
    {
        // Caso venha um único objeto, converte em lista
        if (!array_is_list($data)) {
            $row = [];
            foreach ($data as $key => $value) {
                if (!is_string($key)) {
                    throw new InvalidArgumentException('A collection row must use string keys.');
                }
                $row[$key] = $value;
            }
            return [$row];
        }
        return $data;
    }

    /**
     * Verifica se o valor é um callable explícito (Closure, objeto invocável ou array callable),
     * excluindo strings para evitar execução acidental de funções globais PHP em nomes de coluna.
     *
     * @phpstan-assert-if-true callable $value
     */
    private function isCallableObjectOrArray(mixed $value): bool
    {
        return $value instanceof Closure || (!is_string($value) && is_callable($value));
    }

    /**
     * Codifica um valor escalar/nulo para chave de hashmap sem colisão entre null, '' e false.
     */
    private function encodeHashKey(mixed $value): int|string
    {
        if (is_int($value) || is_string($value)) {
            return $value;
        }

        if ($value === null) {
            return "\0N";
        }

        if ($value === false) {
            return "\0F";
        }

        if ($value === true) {
            return "\0T";
        }

        if (is_float($value)) {
            return (string)$value;
        }

        return serialize($value);
    }

    /**
     * Resolve a chave de identidade de um item para operações de conjunto (except/intersect).
     *
     * @param array<string, mixed> $item
     */
    private function resolveItemSetKey(array $item, string|callable|null $keySelector): int|string
    {
        if (is_string($keySelector)) {
            return $this->encodeHashKey($item[$keySelector] ?? null);
        }

        if ($this->isCallableObjectOrArray($keySelector)) {
            return $this->encodeHashKey($keySelector($item));
        }

        return serialize($item);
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
     * Constrói chave composta para JOIN, retornando null caso qualquer campo da chave seja null (NULL != NULL).
     *
     * @param array<string, mixed> $item
     * @param list<string> $fields
     */
    private function buildJoinCompositeKey(array $item, array $fields): ?string
    {
        $keyParts = [];
        foreach ($fields as $field) {
            $val = $item[$field] ?? null;
            if ($val === null) {
                return null;
            }
            if (is_string($val)) {
                $keyParts[] = $val;
            } elseif (is_int($val) || is_float($val)) {
                $keyParts[] = (string)$val;
            } elseif ($val === false) {
                $keyParts[] = "\1F";
            } else {
                $keyParts[] = $val === true ? "\1T" : serialize($val);
            }
        }
        return implode("\0", $keyParts);
    }

    /**
     * @param array<string, mixed> $leftItem
     * @param list<array<string, mixed>> $rightSample
     * @return array<string, null>
     */
    private function nullFillRightOnly(array $leftItem, array $rightSample): array
    {
        if ($rightSample === []) {
            return [];
        }
        $rightKeys = array_keys($rightSample[0]);

        // Remove chaves que já existem no LEFT
        $keysToNull = array_diff($rightKeys, array_keys($leftItem));
        return array_fill_keys($keysToNull, null);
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

            if (is_array($condition)) {
                $key = $condition[0];
                $operator = $condition[1];
                $value = $condition[2];
                $needsLower = (bool)($condition[3] ?? false);

                $itemValue = $item[$key] ?? null;
                if ($needsLower && is_string($itemValue)) {
                    if (isset($lowerCache[$itemValue])) {
                        $itemValue = $lowerCache[$itemValue];
                    } else {
                        if (count($lowerCache) > 2048) {
                            $lowerCache = [];
                        }
                        $itemValue = $lowerCache[$itemValue] = $this->toLower($itemValue);
                    }
                }

                if (!$this->evaluateOperatorMatch($itemValue, $operator, $value)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function toLower(string $str): string
    {
        self::$hasMbString ??= function_exists('mb_strtolower');

        return self::$hasMbString ? mb_strtolower($str, 'UTF-8') : strtolower($str);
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
            'not in' => !$this->evaluateIn($itemValue, $value),
            'between' => is_array($value) && count($value) === 2
                && $itemValue !== null
                && $itemValue >= $value[0]
                && $itemValue <= $value[1],
            'not between' => is_array($value) && count($value) === 2
                && ($itemValue === null || $itemValue < $value[0] || $itemValue > $value[1]),
            'is null' => $itemValue === null,
            'is not null' => $itemValue !== null,
            'startswith' => is_string($itemValue) && is_string($value) && str_starts_with($itemValue, $value),
            'endswith' => is_string($itemValue) && is_string($value) && str_ends_with($itemValue, $value),
            'contains' => is_string($itemValue) && is_string($value) && str_contains($itemValue, $value),
            default => throw new InvalidArgumentException("Unsupported operator: {$operator}"),
        };
    }

    private function evaluateIn(mixed $itemValue, mixed $value): bool
    {
        if (is_array($value) && isset($value['map'], $value['raw'])) {
            if (!is_int($itemValue) && !is_string($itemValue)) {
                return false;
            }

            if (isset($value['map'][$itemValue])) {
                if ($value['raw'][$value['map'][$itemValue]] === $itemValue) {
                    return true;
                }

                return in_array($itemValue, $value['raw'], true);
            }

            return false;
        }

        return is_array($value) && in_array($itemValue, $value, true);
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
        if ($this->isCallableObjectOrArray($fieldOrCallable)) {
            if ($this->getCallableParamCount($fieldOrCallable) === 2) {
                throw new InvalidArgumentException(
                    'Comparator callables with two parameters cannot be combined with multiple fields in orderBy.'
                );
            }
            return array_map($fieldOrCallable, $this->data);
        }

        throw new InvalidArgumentException('This field does not exist for sorting.');
    }

    /**
     * @param string|array<int|string, string> $relatedFields
     * @return array{0: list<string>, 1: list<string>}
     */
    private function normalizeJoinFields(string|array $relatedFields): array
    {
        if (is_string($relatedFields)) {
            $relatedFields = [$relatedFields];
        }

        $leftFields = [];
        $rightFields = [];

        foreach ($relatedFields as $l => $r) {
            if (is_int($l)) {
                $leftFields[] = $r;
                $rightFields[] = $r;
            } else {
                $leftFields[] = $l;
                $rightFields[] = $r;
            }
        }

        return [$leftFields, $rightFields];
    }

    /**
     * @param list<array<string, mixed>> $joinData
     * @return array<int|string, list<array<string, mixed>>>
     */
    private function indexJoinRightSingleKey(array $joinData, string $singleRight): array
    {
        $rightIndex = [];
        foreach ($joinData as $r) {
            $val = $r[$singleRight] ?? null;
            if (is_int($val) || is_string($val)) {
                $rightIndex[$val][] = $r;
            } elseif ($val !== null) {
                $rightIndex[$this->encodeHashKey($val)][] = $r;
            }
        }

        return $rightIndex;
    }

    /**
     * @param array<int|string, list<array<string, mixed>>> $rightIndex
     * @return list<array<string, mixed>>
     */
    private function joinSingleKeyInner(array $rightIndex, string $singleLeft): array
    {
        $result = [];
        foreach ($this->data as $l) {
            $val = $l[$singleLeft] ?? null;
            if (is_int($val) || is_string($val)) {
                if (isset($rightIndex[$val])) {
                    foreach ($rightIndex[$val] as $r) {
                        $result[] = array_replace($l, $r);
                    }
                }
            } elseif ($val !== null) {
                $key = $this->encodeHashKey($val);
                if (isset($rightIndex[$key])) {
                    foreach ($rightIndex[$key] as $r) {
                        $result[] = array_replace($l, $r);
                    }
                }
            }
        }

        return $result;
    }

    /**
     * @param list<array<string, mixed>> $joinData
     * @param array<int|string, list<array<string, mixed>>> $rightIndex
     * @return list<array<string, mixed>>
     */
    private function joinSingleKeyLeft(array $joinData, array $rightIndex, string $singleLeft): array
    {
        $rightKeys = $joinData !== [] ? array_keys($joinData[0]) : [];
        $leftKeysSample = $this->data !== [] ? array_keys($this->data[0]) : [];
        $leftKeysCount = count($leftKeysSample);
        $rightNullTemplate = $joinData !== []
            ? array_fill_keys(array_diff($rightKeys, $leftKeysSample), null)
            : [];

        $result = [];
        foreach ($this->data as $l) {
            $val = $l[$singleLeft] ?? null;
            if (is_int($val) || is_string($val)) {
                if (isset($rightIndex[$val])) {
                    foreach ($rightIndex[$val] as $r) {
                        $result[] = array_replace($l, $r);
                    }
                    continue;
                }
            } elseif ($val !== null) {
                $key = $this->encodeHashKey($val);
                if (isset($rightIndex[$key])) {
                    foreach ($rightIndex[$key] as $r) {
                        $result[] = array_replace($l, $r);
                    }
                    continue;
                }
            }

            $nullFill = count($l) === $leftKeysCount
                ? $rightNullTemplate
                : $this->nullFillRightOnly($l, $joinData);
            $result[] = array_replace($l, $nullFill);
        }

        return $result;
    }

    /**
     * @param list<array<string, mixed>> $joinData
     * @param array<int|string, list<array<string, mixed>>> $rightIndex
     * @return list<array<string, mixed>>
     */
    private function joinSingleKeyRightOrFull(
        array $joinData,
        JoinType $joinType,
        array $rightIndex,
        string $singleLeft,
        string $singleRight
    ): array {
        $rightKeys = $joinData !== [] ? array_keys($joinData[0]) : [];
        $leftKeysSample = $this->data !== [] ? array_keys($this->data[0]) : [];
        $leftKeysCount = count($leftKeysSample);
        $rightNullTemplate = $joinData !== []
            ? array_fill_keys(array_diff($rightKeys, $leftKeysSample), null)
            : [];

        $matchedRightKeys = [];
        $isFull = $joinType === JoinType::FULL;
        $rightKeysCount = count($rightKeys);
        $leftNullTemplate = $this->data !== []
            ? array_fill_keys(array_diff($leftKeysSample, $rightKeys), null)
            : [];

        $result = [];
        foreach ($this->data as $l) {
            $val = $l[$singleLeft] ?? null;
            $key = is_int($val) || is_string($val) ? $val : ($val === null ? null : $this->encodeHashKey($val));

            if ($key !== null && isset($rightIndex[$key])) {
                foreach ($rightIndex[$key] as $r) {
                    $result[] = array_replace($l, $r);
                }
                $matchedRightKeys[$key] = true;
            } elseif ($isFull) {
                $nullFill = count($l) === $leftKeysCount
                    ? $rightNullTemplate
                    : $this->nullFillRightOnly($l, $joinData);
                $result[] = array_replace($l, $nullFill);
            }
        }

        foreach ($joinData as $r) {
            $val = $r[$singleRight] ?? null;
            $key = is_int($val) || is_string($val) ? $val : ($val === null ? null : $this->encodeHashKey($val));

            if ($key === null || !isset($matchedRightKeys[$key])) {
                $nullFill = count($r) === $rightKeysCount
                    ? $leftNullTemplate
                    : $this->nullFillRightOnly($r, $this->data);
                $result[] = array_replace($nullFill, $r);
            }
        }

        return $result;
    }

    /**
     * @param list<array<string, mixed>> $joinData
     * @param list<string> $leftFields
     * @param list<string> $rightFields
     * @return list<array<string, mixed>>
     */
    private function joinCompositeKey(array $joinData, JoinType $joinType, array $leftFields, array $rightFields): array
    {
        $rightIndex = [];
        foreach ($joinData as $r) {
            $key = $this->buildJoinCompositeKey($r, $rightFields);
            if ($key !== null) {
                $rightIndex[$key][] = $r;
            }
        }

        $result = [];
        $matchedRightKeys = [];

        $isLeftOrFull = in_array($joinType, [JoinType::LEFT, JoinType::FULL], true);
        $isRightOrFull = in_array($joinType, [JoinType::RIGHT, JoinType::FULL], true);

        $rightKeys = ($isLeftOrFull || $isRightOrFull) && $joinData !== [] ? array_keys($joinData[0]) : [];
        $leftKeysSample = ($isLeftOrFull || $isRightOrFull) && $this->data !== [] ? array_keys($this->data[0]) : [];
        $rightKeysCount = count($rightKeys);
        $leftKeysCount = count($leftKeysSample);

        $rightNullTemplate = $isLeftOrFull && $joinData !== []
            ? array_fill_keys(array_diff($rightKeys, $leftKeysSample), null)
            : [];
        $leftNullTemplate = $isRightOrFull && $this->data !== []
            ? array_fill_keys(array_diff($leftKeysSample, $rightKeys), null)
            : [];

        foreach ($this->data as $l) {
            $key = $this->buildJoinCompositeKey($l, $leftFields);

            if ($key !== null && isset($rightIndex[$key])) {
                foreach ($rightIndex[$key] as $r) {
                    $result[] = array_replace($l, $r);
                }
                if ($isRightOrFull) {
                    $matchedRightKeys[$key] = true;
                }
            } elseif ($isLeftOrFull) {
                $nullFill = count($l) === $leftKeysCount
                    ? $rightNullTemplate
                    : $this->nullFillRightOnly($l, $joinData);
                $result[] = array_replace($l, $nullFill);
            }
        }

        if ($isRightOrFull) {
            foreach ($joinData as $r) {
                $key = $this->buildJoinCompositeKey($r, $rightFields);

                if ($key === null || !isset($matchedRightKeys[$key])) {
                    $nullFill = count($r) === $rightKeysCount
                        ? $leftNullTemplate
                        : $this->nullFillRightOnly($r, $this->data);
                    $result[] = array_replace($nullFill, $r);
                }
            }
        }

        return $result;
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
                return $filtered;
            case '===':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) === $value) {
                        $filtered[] = $item;
                    }
                }
                return $filtered;
            case '!=':
            case '<>':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) != $value) {
                        $filtered[] = $item;
                    }
                }
                return $filtered;
            case '!==':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) !== $value) {
                        $filtered[] = $item;
                    }
                }
                return $filtered;
            case '>':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) > $value) {
                        $filtered[] = $item;
                    }
                }
                return $filtered;
            case '>=':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) >= $value) {
                        $filtered[] = $item;
                    }
                }
                return $filtered;
            case '<':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) < $value) {
                        $filtered[] = $item;
                    }
                }
                return $filtered;
            case '<=':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) <= $value) {
                        $filtered[] = $item;
                    }
                }
                return $filtered;
            case 'is null':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) === null) {
                        $filtered[] = $item;
                    }
                }
                return $filtered;
            case 'is not null':
                foreach ($this->data as $item) {
                    if (($item[$key] ?? null) !== null) {
                        $filtered[] = $item;
                    }
                }
                return $filtered;
            case 'in':
                return $this->filterSingleConditionIn($key, $value, false);
            case 'not in':
                return $this->filterSingleConditionIn($key, $value, true);
            default:
                foreach ($this->data as $item) {
                    if ($this->evaluateOperatorMatch($item[$key] ?? null, $operator, $value)) {
                        $filtered[] = $item;
                    }
                }
                return $filtered;
        }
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
                return $filtered;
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
                return $filtered;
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
                return $filtered;
        }
    }

    /**
     * @param list<mixed> $selectors
     * @return list<array<string, mixed>>|null
     */
    private function selectColumnList(array $selectors, bool $strict): ?array
    {
        $selCount = count($selectors);

        if (!$strict) {
            if ($selCount === 1 && is_string($selectors[0])) {
                $c0 = $selectors[0];
                $resultItems = [];
                foreach ($this->data as $item) {
                    $resultItems[] = [$c0 => $item[$c0] ?? null];
                }
                return $resultItems;
            }

            if ($selCount === 2 && is_string($selectors[0]) && is_string($selectors[1])) {
                [$c0, $c1] = $selectors;
                $resultItems = [];
                foreach ($this->data as $item) {
                    $resultItems[] = [$c0 => $item[$c0] ?? null, $c1 => $item[$c1] ?? null];
                }
                return $resultItems;
            }

            if ($selCount === 3 && is_string($selectors[0]) && is_string($selectors[1]) && is_string($selectors[2])) {
                [$c0, $c1, $c2] = $selectors;
                $resultItems = [];
                foreach ($this->data as $item) {
                    $resultItems[] = [
                        $c0 => $item[$c0] ?? null,
                        $c1 => $item[$c1] ?? null,
                        $c2 => $item[$c2] ?? null,
                    ];
                }
                return $resultItems;
            }

            if ($selCount === 4 && is_string($selectors[0]) && is_string($selectors[1]) && is_string($selectors[2]) && is_string($selectors[3])) {
                [$c0, $c1, $c2, $c3] = $selectors;
                $resultItems = [];
                foreach ($this->data as $item) {
                    $resultItems[] = [
                        $c0 => $item[$c0] ?? null,
                        $c1 => $item[$c1] ?? null,
                        $c2 => $item[$c2] ?? null,
                        $c3 => $item[$c3] ?? null,
                    ];
                }
                return $resultItems;
            }
        }

        foreach ($selectors as $sel) {
            if (!is_string($sel)) {
                return null;
            }
        }

        /** @var list<string> $stringSelectors */
        $stringSelectors = $selectors;
        $resultItems = [];

        if ($selCount === 1) {
            $col = $stringSelectors[0];
            foreach ($this->data as $item) {
                if (!array_key_exists($col, $item)) {
                    throw new InvalidArgumentException(
                        'Select strict mode error. Missing keys: ' . $col
                    );
                }
                $resultItems[] = [$col => $item[$col]];
            }
        } elseif ($strict) {
            $selectorKeys = array_flip($stringSelectors);
            foreach ($this->data as $item) {
                $missingKeys = array_diff_key($selectorKeys, $item);
                if ($missingKeys !== []) {
                    throw new InvalidArgumentException(
                        'Select strict mode error. Missing keys: ' . implode(', ', array_keys($missingKeys))
                    );
                }

                $row = [];
                foreach ($stringSelectors as $col) {
                    $row[$col] = $item[$col];
                }
                $resultItems[] = $row;
            }
        } else {
            foreach ($this->data as $item) {
                $row = [];
                foreach ($stringSelectors as $col) {
                    $row[$col] = $item[$col] ?? null;
                }
                $resultItems[] = $row;
            }
        }

        return $resultItems;
    }

    /**
     * @param array<int|string, mixed> $selectors
     * @return list<array<string, mixed>>
     */
    private function selectAliasedColumns(array $selectors, bool $strict): array
    {
        /** @var array<string, string> $mapping */
        $mapping = [];
        foreach ($selectors as $origKey => $aliasOrField) {
            if (!is_string($aliasOrField)) {
                throw new InvalidArgumentException('Select field or alias must be a string or callable.');
            }
            if (is_int($origKey)) {
                $mapping[$aliasOrField] = $aliasOrField;
            } else {
                $mapping[(string)$origKey] = $aliasOrField;
            }
        }

        $resultItems = [];

        if ($strict) {
            $origKeysFlip = array_flip(array_keys($mapping));
            foreach ($this->data as $item) {
                $missingKeys = array_diff_key($origKeysFlip, $item);
                if ($missingKeys !== []) {
                    throw new InvalidArgumentException(
                        'Select strict mode error. Missing keys: ' . implode(', ', array_keys($missingKeys))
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

        $mapCount = count($mapping);
        if ($mapCount === 2) {
            $origFields = array_keys($mapping);
            $s0 = $origFields[0];
            $s1 = $origFields[1];
            $a0 = $mapping[$s0];
            $a1 = $mapping[$s1];
            foreach ($this->data as $item) {
                $resultItems[] = [
                    $a0 => $item[$s0] ?? null,
                    $a1 => $item[$s1] ?? null,
                ];
            }
        } elseif ($mapCount === 3) {
            $origFields = array_keys($mapping);
            $s0 = $origFields[0];
            $s1 = $origFields[1];
            $s2 = $origFields[2];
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
     * @return list<array<string, mixed>>
     */
    private function selectComputedPlan(array $selectors, bool $strict): array
    {
        /** @var list<array{type: 'field'|'computed', source: string|null, alias: string, callable: callable|null}> $plan */
        $plan = [];
        /** @var list<string> $requiredSourceFields */
        $requiredSourceFields = [];

        foreach ($selectors as $origKey => $aliasOrField) {
            if ($this->isCallableObjectOrArray($aliasOrField)) {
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
            } elseif (is_int($origKey)) {
                $plan[] = [
                    'type' => 'field',
                    'source' => $aliasOrField,
                    'alias' => $aliasOrField,
                    'callable' => null,
                ];
                $requiredSourceFields[] = $aliasOrField;
            } else {
                $source = (string)$origKey;
                $plan[] = [
                    'type' => 'field',
                    'source' => $source,
                    'alias' => $aliasOrField,
                    'callable' => null,
                ];
                $requiredSourceFields[] = $source;
            }
        }

        $resultItems = [];

        if ($strict) {
            $origKeysFlip = array_flip($requiredSourceFields);
            foreach ($this->data as $item) {
                $missingKeys = array_diff_key($origKeysFlip, $item);
                if ($missingKeys !== []) {
                    throw new InvalidArgumentException(
                        'Select strict mode error. Missing keys: ' . implode(', ', array_keys($missingKeys))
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
     * @param list<array<string, mixed>> $rows
     * @param list<int|string> $expectedKeys
     */
    private function hasUniformKeys(array $rows, array $expectedKeys, int $keyCount): bool
    {
        foreach ($rows as $row) {
            if (!is_array($row) || count($row) !== $keyCount || array_keys($row) !== $expectedKeys) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<array<string, mixed>> $left
     * @param list<array<string, mixed>> $right
     * @return list<array<string, mixed>>
     */
    private function mergeHeterogeneousCollections(array $left, array $right): array
    {
        $allKeys = [];

        foreach ($left as $row) {
            foreach ($row as $key => $_) {
                $allKeys[$key] = true;
            }
        }

        foreach ($right as $row) {
            foreach ($row as $key => $_) {
                $allKeys[$key] = true;
            }
        }

        $nullTemplate = array_fill_keys(array_keys($allKeys), null);
        $result = [];

        foreach ($left as $row) {
            $result[] = array_replace($nullTemplate, $row);
        }

        foreach ($right as $row) {
            $result[] = array_replace($nullTemplate, $row);
        }

        return $result;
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

        if ($this->isCallableObjectOrArray($firstValue)) {
            $candCallable = $firstValue;
        } elseif (is_array($firstValue) && isset($firstValue[0]) && $this->isCallableObjectOrArray($firstValue[0])) {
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
            if ($secondLower === 'is null' || $secondLower === 'is not null') {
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

        if ($operator === 'between' || $operator === 'not between') {
            if (!is_array($val) || count($val) !== 2 || !array_key_exists(0, $val) || !array_key_exists(1, $val)) {
                throw new InvalidArgumentException("Operator '{$operator}' requires an array with exactly two bounds [min, max].");
            }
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

        if (($operator === 'in' || $operator === 'not in') && is_array($val)) {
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

    private function sumWithCallable(callable $field, bool $strict): int|float
    {
        $total = 0;

        foreach ($this->data as $item) {
            $v = $field($item);
            if (is_int($v) || is_float($v)) {
                $total += $v;
            } elseif (!$strict && is_string($v) && is_numeric($v)) {
                $total += $v + 0;
            } elseif ($v !== null) {
                throw new InvalidArgumentException('Invalid non-numeric value in sum.');
            }
        }

        if (is_float($total) && !is_finite($total)) {
            throw new InvalidArgumentException("sum field 'closure' produced a non-finite result.");
        }

        return $total;
    }

    private function sumByField(string $name, bool $strict): int|float
    {
        $total = 0;

        foreach ($this->data as $item) {
            $v = $item[$name] ?? null;
            if (is_int($v) || is_float($v)) {
                $total += $v;
            } elseif (!$strict && is_string($v) && is_numeric($v)) {
                $total += $v + 0;
            } elseif ($v === null) {
                if (!array_key_exists($name, $item)) {
                    throw new InvalidArgumentException("Missing field '{$name}' in sum aggregation.");
                }
            } else {
                throw new InvalidArgumentException("Invalid non-numeric value in sum for field '{$name}'.");
            }
        }

        if (is_float($total) && !is_finite($total)) {
            throw new InvalidArgumentException("sum field '{$name}' produced a non-finite result.");
        }

        return $total;
    }

    private function avgWithCallable(callable $field, bool $strict): ?float
    {
        $total = 0;
        $n = 0;

        foreach ($this->data as $item) {
            $v = $field($item);
            if (is_int($v) || is_float($v)) {
                $total += $v;
                $n++;
            } elseif (!$strict && is_string($v) && is_numeric($v)) {
                $total += $v + 0;
                $n++;
            } elseif ($v !== null) {
                throw new InvalidArgumentException('Invalid non-numeric value in avg.');
            }
        }

        if (is_float($total) && !is_finite($total)) {
            throw new InvalidArgumentException("avg field 'closure' produced a non-finite result.");
        }

        return $n > 0 ? (float)($total / $n) : null;
    }

    private function avgByField(string $name, bool $strict): ?float
    {
        $total = 0;
        $n = 0;

        foreach ($this->data as $item) {
            $v = $item[$name] ?? null;
            if (is_int($v) || is_float($v)) {
                $total += $v;
                $n++;
            } elseif (!$strict && is_string($v) && is_numeric($v)) {
                $total += $v + 0;
                $n++;
            } elseif ($v === null) {
                if (!array_key_exists($name, $item)) {
                    throw new InvalidArgumentException("Missing field '{$name}' in avg aggregation.");
                }
            } else {
                throw new InvalidArgumentException("Invalid non-numeric value in avg for field '{$name}'.");
            }
        }

        if (is_float($total) && !is_finite($total)) {
            throw new InvalidArgumentException("avg field '{$name}' produced a non-finite result.");
        }

        return $n > 0 ? (float)($total / $n) : null;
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

    /**
     * @return array{elapsedTime: string, memoryUsed: string}
     */
    private function statisticUsage(): array
    {
        $endTime = microtime(true);
        $memoryBytes = max(0, memory_get_peak_usage(false) - $this->startMemory);

        return [
            'elapsedTime' => number_format($endTime - $this->startTime, 6),
            'memoryUsed' => sprintf('%5.2f MB', $memoryBytes / 1024 / 1024),
        ];
    }
}
