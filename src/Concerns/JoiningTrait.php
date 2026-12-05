<?php

declare(strict_types=1);

namespace HeliomarPM\LinqPHP\Concerns;

use HeliomarPM\LinqPHP\JoinType;
use HeliomarPM\LinqPHP\LinqPHP;
use InvalidArgumentException;

/**
 * @internal Métodos de junção e união de coleções.
 */
trait JoiningTrait
{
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

        if ($unionData !== []) {
            $unionData = $this->normalizeCollection($unionData);
            $this->data = $this->canFastMergeUnion($unionData)
                ? array_merge($this->data, $unionData)
                : $this->mergeHeterogeneousCollections($this->data, $unionData);
        }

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

            $this->data = match ($joinType) {
                JoinType::INNER => $this->joinSingleKeyInner($rightIndex, $singleLeft),
                JoinType::LEFT => $this->joinSingleKeyLeft($joinData, $rightIndex, $singleLeft),
                default => $this->joinSingleKeyRightOrFull($joinData, $joinType, $rightIndex, $singleLeft, $singleRight),
            };
        } else {
            $this->data = $this->joinCompositeKey($joinData, $joinType, $leftFields, $rightFields);
        }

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
     * @param list<array<string, mixed>> $unionData
     */
    private function canFastMergeUnion(array $unionData): bool
    {
        $firstLeft = reset($this->data);
        $firstRight = reset($unionData);

        if (!is_array($firstLeft) || !is_array($firstRight)) {
            return false;
        }

        $leftKeys = array_keys($firstLeft);
        if ($leftKeys === [] || $leftKeys !== array_keys($firstRight)) {
            return false;
        }

        $keyCount = count($leftKeys);

        return $this->hasUniformKeys($this->data, $leftKeys, $keyCount)
            && $this->hasUniformKeys($unionData, $leftKeys, $keyCount);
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
                $rightIndex[LinqInternal::encodeHashKey($val)][] = $r;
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
            if ($val === null) {
                continue;
            }
            $key = is_int($val) || is_string($val) ? $val : LinqInternal::encodeHashKey($val);
            if (!isset($rightIndex[$key])) {
                continue;
            }
            foreach ($rightIndex[$key] as $r) {
                $result[] = array_replace($l, $r);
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
        [$leftKeysCount, $rightNullTemplate] = $this->buildJoinNullTemplates($joinData, true, false);

        $result = [];
        foreach ($this->data as $l) {
            $val = $l[$singleLeft] ?? null;
            $key = $val === null || is_int($val) || is_string($val) ? $val : LinqInternal::encodeHashKey($val);
            if ($key !== null && isset($rightIndex[$key])) {
                foreach ($rightIndex[$key] as $r) {
                    $result[] = array_replace($l, $r);
                }
                continue;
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
        [$leftKeysCount, $rightNullTemplate, $rightKeysCount, $leftNullTemplate] = $this->buildJoinNullTemplates($joinData, true, true);

        $matchedRightKeys = [];
        $isFull = $joinType === JoinType::FULL;

        $result = [];
        foreach ($this->data as $l) {
            $val = $l[$singleLeft] ?? null;
            $key = $val === null || is_int($val) || is_string($val) ? $val : LinqInternal::encodeHashKey($val);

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

        return $this->appendUnmatchedRightSingleKey($result, $joinData, $singleRight, $matchedRightKeys, $rightKeysCount, $leftNullTemplate);
    }

    /**
     * @param list<array<string, mixed>> $result
     * @param list<array<string, mixed>> $joinData
     * @param array<int|string, true> $matchedRightKeys
     * @param array<string, null> $leftNullTemplate
     * @return list<array<string, mixed>>
     */
    private function appendUnmatchedRightSingleKey(
        array $result,
        array $joinData,
        string $singleRight,
        array $matchedRightKeys,
        int $rightKeysCount,
        array $leftNullTemplate
    ): array {
        foreach ($joinData as $r) {
            $val = $r[$singleRight] ?? null;
            $key = $val === null || is_int($val) || is_string($val) ? $val : LinqInternal::encodeHashKey($val);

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
        $rightIndex = $this->indexJoinRightComposite($joinData, $rightFields);
        $isLeftOrFull = in_array($joinType, [JoinType::LEFT, JoinType::FULL], true);
        $isRightOrFull = in_array($joinType, [JoinType::RIGHT, JoinType::FULL], true);

        [$leftKeysCount, $rightNullTemplate, $rightKeysCount, $leftNullTemplate] = $this->buildJoinNullTemplates(
            $joinData,
            $isLeftOrFull,
            $isRightOrFull
        );

        $result = [];
        $matchedRightKeys = [];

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
            $result = $this->appendUnmatchedRightComposite($result, $joinData, $rightFields, $matchedRightKeys, $rightKeysCount, $leftNullTemplate);
        }

        return $result;
    }

    /**
     * @param list<array<string, mixed>> $joinData
     * @param list<string> $rightFields
     * @return array<string, list<array<string, mixed>>>
     */
    private function indexJoinRightComposite(array $joinData, array $rightFields): array
    {
        $rightIndex = [];
        foreach ($joinData as $r) {
            $key = $this->buildJoinCompositeKey($r, $rightFields);
            if ($key !== null) {
                $rightIndex[$key][] = $r;
            }
        }

        return $rightIndex;
    }

    /**
     * @param list<array<string, mixed>> $result
     * @param list<array<string, mixed>> $joinData
     * @param list<string> $rightFields
     * @param array<string, true> $matchedRightKeys
     * @param array<string, null> $leftNullTemplate
     * @return list<array<string, mixed>>
     */
    private function appendUnmatchedRightComposite(
        array $result,
        array $joinData,
        array $rightFields,
        array $matchedRightKeys,
        int $rightKeysCount,
        array $leftNullTemplate
    ): array {
        foreach ($joinData as $r) {
            $key = $this->buildJoinCompositeKey($r, $rightFields);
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
     * @return array{0: int, 1: array<string, null>, 2: int, 3: array<string, null>}
     */
    private function buildJoinNullTemplates(array $joinData, bool $needRightNull, bool $needLeftNull): array
    {
        if (!$needRightNull && !$needLeftNull) {
            return [0, [], 0, []];
        }

        $rightKeys = $joinData !== [] ? array_keys($joinData[0]) : [];
        $leftKeysSample = $this->data !== [] ? array_keys($this->data[0]) : [];

        $rightNullTemplate = $needRightNull && $joinData !== []
            ? array_fill_keys(array_diff($rightKeys, $leftKeysSample), null)
            : [];
        $leftNullTemplate = $needLeftNull && $this->data !== []
            ? array_fill_keys(array_diff($leftKeysSample, $rightKeys), null)
            : [];

        return [count($leftKeysSample), $rightNullTemplate, count($rightKeys), $leftNullTemplate];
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
     * @param list<array<string, mixed>>|non-empty-array<string, mixed> $data
     * @return list<array<string, mixed>>
     */
    private function normalizeCollection(array $data): array
    {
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
}
