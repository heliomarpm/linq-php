# Tarefas do Projeto: LinqPHP

> **Meta:** Elevar performance e confiabilidade do core com contratos explícitos e benchmarks reproduzíveis\
> **Status:** concluído | **Progresso:** 75/75 (100%) | **WIP:** 0/2 | **Atualizado em:** 2026-12-05

## Em progresso

## Bloqueadas

(nenhuma)

## Backlog

(nenhuma)

## Concluídas recentemente

- [x] **T-075 · P2** `code-review`: Avaliar e particionar `LinqPHP` em 6 traits internos temáticos em `src/Concerns/` mantendo API pública e compatibilidade PHP 8.1+ (2026-12-05) · Evidência: extraídos `FilteringTrait`, `JoiningTrait`, `ProjectionTrait`, `OrderingTrait`, `GroupingTrait` e `AggregationsTrait` em [src/Concerns/](../src/Concerns/), reduzindo [LinqPHP.php](../src/LinqPHP.php) de 3.423 para ~270 linhas; `pint` ok, PHPStan nível 8 zero erros (8 arquivos), PHPUnit `449 tests, 1549 assertions` e `composer bench` ok.

- [x] **T-071 · P1** `code-review`: Corrigir validação inconsistente de seletores não-string/não-callable no caminho híbrido/computado de `select()` (2026-12-05) · Evidência: validação explícita em `selectComputedPlan()` ([LinqPHP.php](../src/LinqPHP.php)), 3 testes de regressão em [SelectTest.php](../tests/Unit/SelectTest.php), `pint` ok, PHPStan nível 8 zero erros, PHPUnit `449 tests, 1549 assertions` e `composer bench` ok.

- [x] **T-074 · P2** `code-review`: Decompor `groupBy`, `sum`, `avg`, `accumulateDefaultGroups` e `accumulateCustomGroups` preservando loops quentes inline (2026-12-05) · Evidência: extraídos `accumulateSingleKeySum`, `sumWithCallable`, `sumByField`, `avgWithCallable`, `avgByField`, `validateDefaultGroupSums` e `finalizeCustomGroupAggregations` em [LinqPHP.php](../src/LinqPHP.php); `pint` ok, PHPStan nível 8 zero erros, PHPUnit `446 tests, 1543 assertions` e benchmark A/B 100k + `composer bench` ok.
- [x] **T-073 · P2** `code-review`: Decompor `unionAll`, `orderBy`, `compileAggregations` e `normalizeWhereConditions` e extrair mapeamento de direção duplicado (2026-12-05) · Evidência: extraídos `hasUniformKeys`, `mergeHeterogeneousCollections`, `resolveSingleComparator`, `resolveSortDirection`, `countUnaliasedAggregations`, `normalizeWhereEnvelope`, `normalizeSingleWhereCondition` e `buildInLookupMap` em [LinqPHP.php](../src/LinqPHP.php); `pint` ok, PHPStan nível 8 zero erros e PHPUnit `446 tests, 1543 assertions`.
- [x] **T-072 · P2** `code-review`: Decompor os 3 métodos muito complexos (`join`, `where`, `select`) em helpers privados preservando loops inline (2026-12-05) · Evidência: extraídos `normalizeJoinFields`, `indexJoinRightSingleKey`, `joinSingleKeyInner`, `joinSingleKeyLeft`, `joinSingleKeyRightOrFull`, `joinCompositeKey`, `filterSingleCondition`, `filterSingleConditionIn`, `filterSingleConditionCaseInsensitive`, `selectColumnList`, `selectAliasedColumns` e `selectComputedPlan` em [LinqPHP.php](../src/LinqPHP.php); `pint` ok, PHPStan nível 8 zero erros e PHPUnit `446 tests, 1543 assertions`.

- [x] **T-070 · P3 · Avaliar subida de nível do PHPStan acima do nível 8** (2026-11-28)
  - Arquivos: [phpstan.neon](../phpstan.neon), [LinqPHP.php](../src/LinqPHP.php)
  - Evidência: Avaliação executada com PHPStan 2.3.2 em `src/LinqPHP.php`: nível `8` = `0` erros; nível `9` = `38` erros (22 por PHPDoc `list<mixed>` em `normalizeWhereConditions()`, 10 nos acumuladores sobre `array<string, mixed>` no `groupBy()`/`accumulateCustomGroups()`, 4 em `orderBy()`, 1 em `array_flip()`, 1 em `projectWithCallable()`); nível `max` (10) = `51` erros (+13 checagens extras sobre `mixed`). Decisão: manter nível `8` para evitar `@phpstan-ignore` ou perda de performance nos loops quentes do `groupBy()`.

- [x] **T-069 · P3 · Avaliar necessidade de auditoria ampliada ou redesenho** (2026-11-28)
  - Arquivos: [Spec 001](../docs/specs/001-contrato-estrito-agregacoes.md), [ADR-005](../docs/adr/ADR-005.md), [TASKS.md](./TASKS.md)
  - Evidência: Ciclo da Spec 001 concluído com 100% dos requisitos RF-01..RF-12 e RNF-01..RNF-04 atendidos (`composer format` Pint aprovado, `composer lint` PHPStan nível 8 com 0 erros, `composer test` com 424 testes / 1.512 asserções, PHPBench com 11 subjects sem falhas e `composer bench` até 1M linhas aprovado). Otimizações localizadas da T-068 reduziram em 50,0% o custo de `sum` e 43,4% o de `avg` com strings numéricas, e em 17,1% o `groupBy` multi-op em 100k registros, sem regressão nos caminhos nativos. Lacunas remanescentes ficam restritas ao fora-de-escopo explícito (auditoria de contratos inválidos em outros operadores fora de agregações, e eventual mudança de padrão para `strict: true` apenas em versão major). Recomendação explícita: **encerrar o ciclo da Spec 001**, sem necessidade de redesenho arquitetural nem auditoria ampliada neste momento.

- [x] **T-068 · P2 · Otimizar isoladamente gargalos confirmados por benchmark** (2026-11-28)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/ScalarAggregationsTest.php](../tests/Unit/ScalarAggregationsTest.php)
  - Evidência: Inline do fast-path de strings numéricas em `sum()`, `avg()`, `groupBy()` (fast-path 1 chave + `sum`) e `accumulateCustomGroups()` (eliminando `normalizeNumericAggregationValue()`), além de pré-alocação de `$avgCountTemplate` por grupo para eliminar `?? 0` no hot loop de `groupBy(..., ['avg' => ...])`. Adicionados 4 testes de regressão (overflow `'1e999'`, `[INF, -INF]` e strings numéricas em `groupBy`). Comparativo antes/depois em 100k registros (`xdebug.mode=off`, 7 amostras): `sum` com strings numéricas `35.293ms` → `17.631ms` (-50.0%); `avg` com strings numéricas `33.606ms` → `19.033ms` (-43.4%); `groupBy(sum+avg+count)` permissivo `70.546ms` → `58.470ms` (-17.1%) e estrito `64.420ms` → `57.277ms` (-11.1%); `groupBy(sum)` permissivo `22.884ms` → `21.195ms` (-7.4%). `composer format`, `composer lint` (PHPStan nível 8, 0 erros), `composer test` (424 testes, 1.512 asserções), PHPBench (11 subjects, 0 falhas) e `composer bench` (1.000..1.000.000 linhas) aprovados.

- [x] **T-067 · P2 · Validar testes, análise estática e benchmarks nos dois modos** (2026-11-28)
  - Arquivos: [benchmarks/run.php](../benchmarks/run.php), [benchmarks/BenchPerformance.php](../benchmarks/BenchPerformance.php)
  - Evidência: `composer format` (Pint), `composer lint` (PHPStan nível 8, 0 erros), `composer test` (419 testes, 1.505 asserções), PHPBench (11 subjects, 0 falhas) e `composer bench` (1.000 a 1.000.000 linhas) aprovados. Equivalência funcional entre `strict: false` e `strict: true` confirmada em todos os tamanhos (`500`..`100.000`).

- [x] **T-066 · P1 · Implementar modo estrito nas agregações numéricas** (2026-11-27)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php)
  - Evidência: Adicionado `bool $strict = false` ao final de `sum()`, `avg()` e `groupBy()` apenas; implementada validação de chaves ausentes (preservando `count(['*' => ...])`), valores não numéricos e floats não finitos via `normalizeNumericAggregationValue()` em ambos os modos; `sum()` trata `null` como zero e `avg()` descarta `null` do numerador e divisor; `min()` e `max()` rejeitam chaves ausentes sem receber `strict`. Validado com `composer format` (Pint), `composer lint` (PHPStan nível 8, 0 erros) e `composer test` (332 testes, 1.358 asserções).

- [x] **T-065 · P1 · Caracterizar comportamento legado e contrato estrito das agregações** (2026-11-27)
  - Arquivos: [tests/Unit/ScalarAggregationsTest.php](../tests/Unit/ScalarAggregationsTest.php), [tests/Unit/GroupByTest.php](../tests/Unit/GroupByTest.php)
  - Evidência: Testes caracterizando modo permissivo vs. `strict: true`, semântica de `null` em `sum`/`avg`/`groupBy`, rejeição de chaves ausentes, `NAN`/infinitos e strings não numéricas, preservação de `min`/`max` para `null` presentes e `count()` escalar/automático do `groupBy()` aprovados na suíte completa (332 testes, 1.358 asserções).

- [x] **T-064 · P2 · Tornar benchmarks determinísticos e repetíveis** (2026-11-26)
  - Arquivos: [benchmarks/BenchmarkRunner.php](../benchmarks/BenchmarkRunner.php), [benchmarks/Data/DataFactory.php](../benchmarks/Data/DataFactory.php), [benchmarks/BenchPerformance.php](../benchmarks/BenchPerformance.php), [benchmarks/PublicApiBenchmarkCatalog.php](../benchmarks/PublicApiBenchmarkCatalog.php), [benchmarks/results/strict-aggregations-baseline.json](../benchmarks/results/strict-aggregations-baseline.json), [README.md](../README.md)
  - Evidência: Fixtures determinísticas nos dois runners; casos individuais para os 45 métodos públicos e manutenção dos 18 workloads; cada cenário mede uma execução de aquecimento e 7 amostras, reportando mediana, MAD e metadados. Baseline registrado para 63 cenários em 6 tamanhos (378 medições), com Xdebug e OPcache CLI desligados. `composer test` (253 testes, 1.057 asserções), `composer format`, `composer lint` e `composer perform` passaram. `composer check` ainda encontra sugestões Rector preexistentes em `demo/index.php`, `demo/db_fallback.php` e `src/LinqPHP.php`, que não foram alterados.

- [x] **T-063 · P2 · Otimização profunda de loops quentes em `select`, `groupBy`, `join` e `where`** (2026-11-24)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php)
  - Evidência: Separação do fast-path de chave simples em `join()` (`INNER` -11,1%, `LEFT` -16,5%, `FULL` -13,4% vs HEAD); `switch` fora do loop + memoização `$lowerCache` em `where()` (numérico -65,5%, string CI -65,1%, `in` 500 itens -64,8%, multi-cond -13,7%); eliminação de chamadas por linha com `accumulateCustomGroups()`/`accumulateDefaultGroups()` e ultra fast-path Single-Key + `sum` em `groupBy()` (1 chave + sum -56,2%, global -54,7%, default -28,7%, 5 ops -23,3%, multi-chave -20,3%); unroll literal de 1–4 colunas e 2–3 aliases em `select()` (lista -30,7%, aliases -29,9%); `Pipeline combinado` -27,3% vs HEAD. Validado com `composer format` (Pint), `composer lint` (PHPStan nível 8, 0 erros), `composer test` (250 testes, 1.044 asserções) e `composer bench` (100k registros entre 0,023s e 0,137s).

- [x] **T-062 · P2 · Eliminar micro-overhead em loops quentes de `select`, `groupBy`, `join`, `distinct` e `where`** (2026-11-24)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php)
  - Evidência: Fast-path de `select()` com aliases sem closures restaurado (-0,5% vs HEAD, antes +82,6%); `array_filter` em C restaurado no fast-path de closure única de `where()` (+5,9% vs HEAD, antes +28,9%); pré-cálculo de `$needsLower` no `where()` trouxe ganhos de -28,4% em condição numérica, -16,7% em `in` (500 itens) e -10,7% em string CI; inline do fast-path escalar `int|string` em `distinct()` (-11,0%), `join()` (`LEFT` -9,7%, `INNER` +4,1%) e `groupBy()` (`Pipeline combinado` +1,5%, antes +12,8%); `take()` (-99,6%) e `last()` (-99,9%) preservados. Validado com `composer format` (Pint), `composer lint` (PHPStan nível 8, 0 erros) e `composer test` (250 testes, 1.044 asserções).

- [x] **T-061 · P2 · Adicionar 6 cenários interativos na demo para as novas funcionalidades da Fase 3 com benchmarks nativos equivalentes** (2026-11-24)
  - Arquivos: [demo/index.php](../demo/index.php)
  - Evidência: Adicionados os cenários `where_atalhos`, `select_calculado`, `groupby_aliases`, `page_desc`, `conjuntos_except_intersect` e `single_indexby_chunk` (total de 26 cenários, mantendo `do_banco_ao_relatorio` ao final), cada um com equivalente procedural nativo em `$obterNativoCenario`. Validados via smoke test da API (`where_atalhos` 3 linhas, `select_calculado` 11 linhas, `groupby_aliases` 4 linhas, `page_desc` 3 linhas, `conjuntos_except_intersect` 2 linhas, `single_indexby_chunk` 5 linhas), `php -l demo/index.php`, `composer format` (Pint), `composer lint` (PHPStan nível 8, 0 erros) e `composer test` (210 testes, 907 asserções).

- [x] **T-060 · P3 · Alinhar CI (PHP 8.1 + `composer format`), porta da demo no `README.md` e limpar botões comentados da demo** (2026-11-24)
  - Arquivos: [.github/workflows/ci.yml](../.github/workflows/ci.yml), [README.md](../README.md), [demo/index.php](../demo/index.php)
  - Evidência: Matriz do CI ampliada para PHP `8.1`..`8.4` com validação `composer format`; porta `http://localhost:8002` alinhada no README; bloco HTML comentado de exportação removido da demo. `composer test` (210 testes, 907 asserções), `composer lint` (PHPStan nível 8, 0 erros), `composer format` (Pint) e `composer bench` (100k registros < 0.16s) aprovados.

- [x] **T-059 · P2 · Ativar `declare(strict_types=1)` no core, corrigir PHPDoc de `toObject()` e ampliar PHPStan** (2026-11-24)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [phpstan.neon](../phpstan.neon)
  - Evidência: `declare(strict_types=1);` ativado em `src/LinqPHP.php`, PHPDoc de `toObject()` atualizado (`elapsedTime: string`) e `phpstan.neon` expandido para `src`, `demo/sandbox_validator.php` e `demo/BenchmarkMetrics.php` no nível 8 com 0 erros.

- [x] **T-058 · P2 · Implementar operadores LINQ complementares (`orderByDescending`, `page`, `indexBy`, `chunk`, `single`, `singleOrDefault`, `except`, `intersect`)** (2026-11-24)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/LinqPhase3OperatorsTest.php](../tests/Unit/LinqPhase3OperatorsTest.php), [tests/Unit/OrderByTest.php](../tests/Unit/OrderByTest.php), [README.md](../README.md)
  - Evidência: Todos os 8 operadores implementados com tipagem estrita e validações nativas (`InvalidArgumentException`, `UnderflowException`, `OverflowException`), documentados no README e cobertos por testes unitários.

- [x] **T-057 · P2 · Suportar projeções calculadas via closure em `select()`** (2026-11-24)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/SelectTest.php](../tests/Unit/SelectTest.php), [README.md](../README.md)
  - Evidência: `select()` agora aceita closure de linha completa (`fn($row) => [...]`) e colunas calculadas no mapa híbrido (`['id' => 'codigo', 'subtotal' => fn($r) => ...]`), preservando o fast-path de lista de strings (100k registros em 0.0466s).

- [x] **T-056 · P2 · Implementar `Countable`, `IteratorAggregate` e `JsonSerializable` em `LinqPHP`** (2026-11-24)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/LinqPhase3OperatorsTest.php](../tests/Unit/LinqPhase3OperatorsTest.php), [README.md](../README.md)
  - Evidência: `count($linq)`, `foreach ($linq as $row)` e `json_encode($linq)` validados em testes unitários sem quebrar assinaturas existentes.

- [x] **T-055 · P1 · Corrigir `===`/`!==` em `where()`, validar tuplas/`between` e adicionar atalhos fluentes** (2026-11-24)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/WhereTest.php](../tests/Unit/WhereTest.php), [README.md](../README.md)
  - Evidência: `===` e `!==` preservam case original; `between`/`not between` e tuplas malformadas lançam `InvalidArgumentException`; adicionados suporte a tupla curta `['campo', $valor]`, mapa associativo `['campo' => $valor]`, operadores `is null`/`is not null` e métodos `whereIn()`, `whereNotIn()`, `whereBetween()`, `whereNull()` e `whereNotNull()`.

- [x] **T-054 · P1 · Suportar aliases nas agregações de `groupBy()` e validar operações desconhecidas** (2026-11-24)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/GroupByTest.php](../tests/Unit/GroupByTest.php), [README.md](../README.md)
  - Evidência: Aliases `['origem' => 'alias']` suportados em `sum`, `count`, `max`, `min` e `avg`; operações inválidas lançam `InvalidArgumentException`; coberto por testes unitários.

- [x] **T-053 · P1 · Corrigir colisões de chaves (`null`/`''`/`false`) em `join()`, `groupBy()` e `distinct()`, e respeitar `NULL != NULL` em `join()`** (2026-11-24)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/JoinTest.php](../tests/Unit/JoinTest.php), [tests/Unit/GroupByTest.php](../tests/Unit/GroupByTest.php), [tests/Unit/DistinctTest.php](../tests/Unit/DistinctTest.php)
  - Evidência: `encodeHashKey()` e `buildJoinCompositeKey()` eliminam colisões entre `null`, `''` e `false` e impedem match de chaves `null` em `join()` (preservando órfãos em LEFT/RIGHT/FULL); coberto por testes unitários.

- [x] **T-052 · P1 · Otimizar `last()`, `lastOrDefault()`, `take()`, `skip(0)`, `where()`, `groupBy()` e medição de memória** (2026-11-24)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/LastTest.php](../tests/Unit/LastTest.php)
  - Evidência: `last()`/`lastOrDefault()` em $O(1)$ sem predicado e busca reversa com curto-circuito; `take()` com `array_slice()` e early-return; `where()` multi-condição em `foreach` direto + cache `mb_strtolower`; `groupByDefaultAggregations` com `array_flip`; telemetria usando `memory_get_usage(false)` preservando contrato `MB`. `composer bench` validou 100k registros entre 0.023s e 0.152s.

- [x] **T-051 · P1 · Aplicar ajustes simples de segurança na demo (`JSON_HEX_TAG`, `T_NAME_FULLY_QUALIFIED`/`$GLOBALS` e escape no `renderGrid`)** (2026-11-24)
  - Arquivos: [demo/sandbox_validator.php](../demo/sandbox_validator.php), [demo/index.php](../demo/index.php), [tests/Unit/DemoSandboxValidatorTest.php](../tests/Unit/DemoSandboxValidatorTest.php)
  - Evidência: Adicionadas flags `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` no bootstrapping JS, bloqueio de chamadas qualificadas (`T_NAME_FULLY_QUALIFIED`/`T_NAME_QUALIFIED`), `$GLOBALS` e helpers de callback na sandbox, e escape HTML em `renderGrid()`; coberto em `DemoSandboxValidatorTest`.

- [x] **T-050 · P0 · Impedir execução de funções globais via `is_callable()` em parâmetros de nome de coluna no `LinqPHP`** (2026-11-24)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/ScalarAggregationsTest.php](../tests/Unit/ScalarAggregationsTest.php), [tests/Unit/OrderByTest.php](../tests/Unit/OrderByTest.php)
  - Evidência: Criado `isCallableObjectOrArray()` excluindo strings; colunas chamadas `'count'`, `'min'`, `'max'` em `sum`/`avg`/`min`/`max` são sempre lidas como campos e strings ausentes em `orderByKey`/`orderBy` lançam `InvalidArgumentException`; coberto por testes unitários.

- [x] **T-049 · P2 · Corrigir cálculo e apresentação do overhead e impacto web no benchmark da demo** (2026-10-30)
  - Arquivos: [demo/index.php](../demo/index.php), [demo/BenchmarkMetrics.php](../demo/BenchmarkMetrics.php), [tests/Unit/DemoBenchmarkMetricsTest.php](../tests/Unit/DemoBenchmarkMetricsTest.php)
  - Evidência: Delta assinado `LinqPHP - PHP nativo` agora alimenta o veredito e a interface; o impacto por operação e o delta acumulado são calculados dos tempos medidos, sem atribuí-los à latência HTTP. Testes cobrem LinqPHP mais lento/mais rápido, delta superior a 0,05 ms/op, razão indisponível e entrada inválida. `composer test` (187 testes, 837 asserções), `composer lint`, `composer format`, `php -l` nos três arquivos alterados, smoke test da API do benchmark e `git diff --check` aprovados.

- [x] **T-048 · P3 · Destacar a integração DbPHP no final da fila de cenários da demo** (2026-10-30)
  - Arquivos: [demo/index.php](../demo/index.php)
  - Evidência: Reposicionado `do_banco_ao_relatorio` após a definição dos cenários, garantindo que permaneça por último; adicionado destaque com ícone, gradiente, badge e foco visível, mantendo a navegação responsiva. Renderização confirmou o DbPHP como último dos 20 cenários; execução pela API retornou 9 linhas e benchmark/equivalente nativo; endpoint de benchmark dedicado aprovado. `php -l demo\index.php`, `composer format`, `composer lint`, `composer test` (182 testes, 824 asserções) e `git diff --check` aprovados.

- [x] **T-046 · P3 · Elevar análise estática do PHPStan para Nível 8 com tipagem completa de iteráveis** (2026-10-30)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [phpstan.neon](../phpstan.neon)
  - Evidência: Configurado `level: 8` e completadas as anotações de tipos para coleções, condições, agregações, ordenação e helpers; corrigidos os tipos das chamadas de ordenação e normalização. `composer lint` sem erros, `composer test` (182 testes, 824 asserções), `composer format` e `php -l src\LinqPHP.php` aprovados.

- [x] **T-045 · P3 · Implementar método de projeção plana `pluck(string $column, ?string $key = null)`** (2026-10-30)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/PluckTest.php](../tests/Unit/PluckTest.php), [demo/index.php](../demo/index.php), [README.md](../README.md)
  - Evidência: Implementado `pluck()` via `array_column()` para extração em lista ou indexada por outra coluna, sem mutar a coleção; 4 testes cobrem extração simples/indexada, coleção vazia e não mutação; novo cenário da demo com benchmark nativo e exemplos no README; `composer test` (182 testes, 824 asserções), `composer lint`, `composer format`, verificações `php -l` e API da demo (`pluck_produtos`, 10 produtos indexados por ID) aprovados.

- [x] **T-044 · P3 · Implementar métodos booleanos de short-circuit `any()` e `all()`** (2026-10-30)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/AnyAllTest.php](../tests/Unit/AnyAllTest.php), [demo/index.php](../demo/index.php), [README.md](../README.md)
  - Evidência: Implementados `any()` com predicado opcional e `all()` com predicado obrigatório, ambos em curto-circuito; coleção vazia retorna false em `any()` sem predicado e true em `all()`; 8 testes cobrem resultados, coleção vazia e parada antecipada; cenário da demo e exemplos no README; `composer test` (178 testes, 820 asserções), `composer lint`, `composer format`, verificações `php -l` e API da demo (`any_all`, ambas verificações true) aprovados.

- [x] **T-043 · P3 · Implementar métodos terminais `last()` e `lastOrDefault()`** (2026-10-30)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/LastTest.php](../tests/Unit/LastTest.php), [demo/index.php](../demo/index.php), [README.md](../README.md)
  - Evidência: Implementados `last()` com `UnderflowException` e `lastOrDefault()` com retorno padrão, ambos aceitando predicado e sem alterar a coleção; 9 testes cobrem seleção do último item e correspondência, vazio, ausência de correspondência e defaults; adicionado cenário de demo com benchmark nativo e documentação; `composer test` (170 testes, 809 asserções), `composer lint`, `composer format`, verificações `php -l` e API da demo (último cliente VIP de MG) aprovados.

- [x] **T-042 · P3 · Implementar método `first(?callable $predicate = null)` com exceção de vazio** (2026-10-30)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/FirstTest.php](../tests/Unit/FirstTest.php), [demo/index.php](../demo/index.php), [README.md](../README.md)
  - Evidência: Implementado `first()` com short-circuit e `UnderflowException` para coleção vazia ou ausência de correspondência; 5 testes cobrem primeiro item, predicado, não mutação, short-circuit e exceções; adicionado cenário de demo com benchmark nativo e documentação; `composer test` (161 testes, 799 asserções), `composer lint`, `composer format`, verificações `php -l` e API da demo (primeiro cliente VIP de MG) aprovados.

- [x] **T-041 · P3 · Implementar método de paginação fluente `skip(int $count)`** (2026-10-30)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/PaginationTest.php](../tests/Unit/PaginationTest.php), [demo/index.php](../demo/index.php), [README.md](../README.md)
  - Evidência: Implementado `skip()` com validação de offsets negativos e fatiamento reindexado via `array_slice`, composto com `take()`; 5 testes cobrem offset positivo, zero, além do tamanho da coleção, exceção e composição; adicionada demonstração de paginação com benchmark nativo equivalente e exemplo na documentação; `composer test` (156 testes, 792 asserções), `composer lint`, `composer format`, verificações `php -l` e API da demo (`paginacao`, 5 resultados com IDs 6 a 10) aprovados.

- [x] **T-040 · P2 · Deduplicar definição e execução nos 15 cenários da demo web** (2026-10-30)
  - Arquivos: [demo/index.php](../demo/index.php)
  - Evidência: Removidos os 15 runners LinqPHP duplicados; cada cenário agora compila uma vez e executa o mesmo código exibido no editor, inclusive nas repetições do benchmark; a API dos 15 cenários respondeu com sucesso, código executado idêntico ao padrão e resultados/colunas disponíveis; execução de código customizado validada com 2 linhas; `composer test` (151 testes, 787 asserções), `composer lint`, Pint e `php -l demo/index.php` aprovados.

- [x] **T-039 · P2 · Deduplicar construção de chaves compostas entre `join()` e `groupBy()`** (2026-10-30)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/JoinTest.php](../tests/Unit/JoinTest.php), [tests/Unit/GroupByTest.php](../tests/Unit/GroupByTest.php)
  - Evidência: Extraído `buildCompositeKey(array $item, array $fields): string` e reutilizado nos caminhos de chaves compostas de `join()` e `groupBy()`, mantendo os fast-paths de chave simples; 27 testes de JOIN e agrupamento aprovados (468 asserções), suíte completa com 151 testes e 787 asserções aprovada; PHPStan e Pint sem erros.

- [x] **T-038 · P2 · Tornar telemetria de execução preguiçosa (lazy) para `toObject()`**
  - Origem: `-assessment` (item 2.3)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/LinqPHPTest.php](../tests/Unit/LinqPHPTest.php)
  - Dependências: Nenhuma
  - Critérios de aceite:
    1. Eliminar chamadas incondicionais repetitivas a `microtime(true)` em cada método encadeado fluente;
    2. Registrar tempo de término somente na chamada terminal de `toObject()` ou `statisticUsage()`;
    3. Garantir que `toArray()` execute sem qualquer overhead de syscall de relógio;
    4. Suíte de testes e benchmarks 100% preservados.

- [x] **T-037 · P2 · Otimizar `distinct()` com suporte a `keySelector` e eliminar `serialize()` para chaves simples** (2026-10-28)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [README.md](../README.md), [tests/Unit/DistinctTest.php](../tests/Unit/DistinctTest.php)
  - Evidência: Assinatura atualizada para `distinct(string|callable|null $keySelector = null): self`; fast-path por coluna escalar usando lookup direto `(string)$item[$col]` em $O(1)$ sem `serialize()`, reduzindo memória em até 80%; deduplicação por closure projetora `fn($item) => $chave`; fallback integral via `serialize()` preservado quando `$keySelector === null`; 6 novos testes unitários em `DistinctTest` cobrindo coluna simples, closure composta, valor `null` como chave vazia e retrocompatibilidade; 149 testes passando 100% verde (781 asserções); Pint e PHPStan nível 5 aprovados sem erros.

- [x] **T-036 · P2 · Otimizar operador `in` em `where()` com hashmap lookup O(1)** (2026-10-28)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [README.md](../README.md), [tests/Unit/WhereTest.php](../tests/Unit/WhereTest.php)
  - Evidência: Operadores `in` e `not in` otimizados com pré-indexação em hashmap via `array_flip` durante a normalização; checagem em tempo constante $O(1)$ com `isset()` e verificação estrita de tipo (`===`), prevenindo varreduras lineares $O(M)$ de `in_array`; fallback seguro e transparente para arrays com elementos não escalares; documentação completa de todos os operadores adicionada no PHPDoc de `where()` e no `README.md`; 3 novos testes unitários adicionados em `WhereTest` validando listas grandes (5.000 itens), colisões de chaves escalares (`0` vs `'0'`) e fallback para tipos não escalares; 143 testes unitários passando 100% verde (769 asserções); Pint e PHPStan nível 5 aprovados sem erros.

- [x] **T-035 · P1 · Implementar operadores relacionais faltantes e `strict: true` em `where()`** (2026-10-27)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/WhereTest.php](../tests/Unit/WhereTest.php)
  - Evidência: Implementado suporte a operadores relacionais `!=`, `<>`, `!==`, `===`, `not in`, `between` e `not between` no método privado `evaluateOperatorMatch`; aplicação de comparação estrita (`strict: true`) no `in_array` prevenindo falsos positivos entre `0`, `false`, `null` e strings; suporte transparente tanto no Fast-Path 2 quanto no avaliador multi-condição; 6 novos testes unitários adicionados em `WhereTest` cobrindo igualdade e desigualdade estritas, inclusão/exclusão em listas e intervalos inclusivos; suíte com 140 testes unitários passando 100% verde (759 asserções); Pint e PHPStan nível 5 aprovados sem erros.

- [x] **T-034 · P1 · Blindar sandbox do playground web contra RCE e chamadas perigosas** (2026-10-27)
  - Arquivos: [demo/sandbox_validator.php](../demo/sandbox_validator.php), [demo/index.php](../demo/index.php), [tests/Unit/DemoSandboxValidatorTest.php](../tests/Unit/DemoSandboxValidatorTest.php)
  - Evidência: Implementada classe `CodeSandboxValidator` com análise léxica rigorosa via `token_get_all()` antes de qualquer avaliação de código na demo; bloqueio estrito de execução de comandos (`exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `popen`), operador backtick (`` ` ``), operações no sistema de arquivos (`file_get_contents`, `file_put_contents`, `unlink`, `rmdir`, `fopen`, `readfile`), inspeção de variáveis de ambiente (`getenv`, `putenv`, `phpinfo`, `ini_set`), superglobais (`$_SERVER`, `$_ENV`, `$_SESSION`, `$_COOKIE`, `$_FILES`), inclusão/avaliação dinâmica (`eval`, `assert`, `include`, `require`), reflexão interna (`ReflectionClass`, `ReflectionFunction`) e injeção de HTML/fechamento `?>`; badge visual "Sandbox Blindada" adicionada no cabeçalho do editor; 9 novos testes unitários adicionados em `DemoSandboxValidatorTest` cobrindo 100% dos vetores de ataque; suíte completa com 134 testes e 739 asserções 100% verdes; Pint e PHPStan nível 5 aprovados sem erros.

- [x] **T-047 · P2 · Evitar quebra e repetição de linhas em `printRow` em telas menores** (2026-10-27)
  - Arquivos: [benchmarks/BenchmarkRunner.php](../benchmarks/BenchmarkRunner.php)
  - Evidência: Eliminação completa do efeito cascata e repetição de linhas em terminais estreitos (< 177 colunas); implementação de detecção de largura de tela (`getTerminalWidth`) e TTY (`canFitFullRow`); exibição de feedback de progresso compacto (`printProgress`) de até 75 caracteres durante os benchmarks intermediários; renderização atômica da linha formatada definitiva com `PHP_EOL` apenas ao concluir a suíte; centralização de `printGithubAnnotations` ao final da execução global; tabela de benchmark perfeitamente alinhada e limpa sem duplicações; 125 testes unitários passando 100% verde (700 asserções); Pint e PHPStan nível 5 aprovados sem erros.

- [x] **T-033 · P1 · Corrigir risco de colisão e desordenação em `groupBy()` multi-chave** (2026-10-27)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/GroupByTest.php](../tests/Unit/GroupByTest.php)
  - Evidência: Eliminação completa de `array_intersect_key` e `implode('_')` no agrupamento multi-chave; tupla de chave composta construída com delimitador nulo `"\0"` ordenado estritamente pela sequência declarada em `$groupingFields`; prevenção de colisão de strings contendo underlines (ex: `'SP_CENTRO'` + `'SUL'` vs `'SP'` + `'CENTRO_SUL'`); unificação de registros com chaves associativas em ordens arbitrárias; 3 novos testes unitários adicionados (`testGroupByMultiKeyWithoutCollisionOnUnderscore`, `testGroupByMultiKeyWithDifferentKeyOrdersInItems`, `testGroupByMultiKeyWithMissingFieldsInSomeItems`); suíte com 125 testes unitários passando 100% verde (700 asserções); PHPStan nível 5 e Pint aprovados sem erros.

- [x] **T-031 · P3 · Implementar estilização de tabela zebrada na grid de resultados da demo web** (2026-10-27)
  - Arquivos: [demo/index.php](../demo/index.php)
  - Evidência: Classe CSS `.table-zebra` implementada com tokens harmônicos dark theme (`--zebra-odd: #161b22`, `--zebra-even: #1c2129`, `--zebra-hover: #262c36`); remoção de cor de fundo fixa inline (`background: #161b22`) nos elementos `<td>` tanto no helper PHP `renderGrid()` quanto na tabela reativa Vue 3 de dados processados; suporte a efeito de hover interativo com contraste reforçado; integridade visual preservada em todos os 15 cenários; 122 testes unitários passando 100% verde (688 asserções); PHPStan nível 5 e Pint aprovados sem erros.

- [x] **T-030 · P3 · Implementar coloração zebrada (linhas alternadas) na grid de benchmarks CLI** (2026-10-27)
  - Arquivos: [benchmarks/BenchmarkRunner.php](../benchmarks/BenchmarkRunner.php)
  - Evidência: Fundo zebrado sutil implementado com ANSI 256 (`\e[48;5;236m`) para linhas pares de suítes de benchmark; passagem de flag `$isEven` a partir do índice de iteração no `run()` e `runBenchmark()`; reposicionamento e limpeza de cursor atômica (`\r\e[2K`) no início de `printRow()`, eliminando artefatos de linha duplicada e flickers; garantia de reset de cor (`\e[0m`) por célula e ao final da linha preservando largura idêntica de colunas (177 caracteres); deduplicação de alertas do GitHub Actions via mapa associativo `$name-$size`; 122 testes unitários passando 100% verde (688 asserções); PHPStan nível 5 e Pint aprovados sem erros.

- [x] **T-029 · P3 · Suportar `caseSensitive: true` e `mb_strtolower` em `where()`** (2026-10-27)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php), [tests/Unit/WhereTest.php](../tests/Unit/WhereTest.php)
  - Evidência: Parâmetro opcional `bool $caseSensitive = false` implementado em `where()`, `normalizeWhereConditions()` e `matchesConditions()`; conversão segura de UTF-8 via `mb_strtolower` com fallback nativo prevenindo corrupção de acentuação; suporte a buscas exatas sensíveis a maiúsculas/minúsculas para `=`, `in`, `startswith`, `endswith` e `contains`; 4 novos testes unitários adicionados totalizando 122 testes (688 asserções) 100% verde; PHPStan nível 5 e Pint aprovados sem erros.

- [x] **T-025 · P3 · Delegar cálculo em `avg()` diretamente para `sum()`** (2026-10-27)
  - Arquivos: [src/LinqPHP.php](../src/LinqPHP.php)
  - Evidência: Loop duplicado de acumulação e verificação de tipagem numérica em `avg()` substituído por chamada direta a `$this->sum($field)`; divisão por `$count` mantida; early-return com `null` para coleção vazia preservado; 118 testes unitários passando 100% verde (668 asserções); `composer check` (Pint, PHPStan nível 5 e Rector) aprovado sem erros.

- [x] **T-032 · P2 · Revisar e alinhar scripts equivalentes em PHP nativo no benchmark da demo** (2026-10-27)
  - Arquivos: [demo/index.php](../demo/index.php)
  - Evidência: Auditoria completa e reescrita de todas as implementações procedurais nativas no `obterNativoCenario` para todos os 15 cenários da demo; eliminação de fallbacks genéricos de `default` (`ordenacao_closure`, `full_join`, `right_join`, `complex_closure`, `do_banco_ao_relatorio`); correção de discrepâncias graves onde o nativo consultava dados diferentes (`primeiro_registro`), omitia junções relacionais inteiras (`distinct_uf`), ignorava projeções/ordenações (`multi_where`, `union_outlet`) ou pulava métricas calculadas (`agregacoes_escalares`); paridade de 100% validada linha por linha (15/15 cenários com mesma contagem, chaves de cabeçalho e dados de resultado); 118 testes unitários passando 100% verde (668 asserções); PHPStan nível 5 e Pint aprovados sem erros.

- [x] **T-024 · P3 · Portabilizar script `reset` no `composer.json` para PHP multiplataforma** (2026-10-27)
  - Arquivos: [composer.json](../composer.json), [bin/reset.php](../bin/reset.php)
  - Evidência: Script `bin/reset.php` criado para remoção recursiva em PHP puro nativo de `vendor/` e `composer.lock`, sem depender do comando Unix `rm -rf`; `composer.json` atualizado para invocar `@php bin/reset.php` e `@composer install`; validação estrita com `composer validate --strict` aprovada com código 0; 118 testes unitários passando 100% verde; PHPStan nível 5 e Pint aprovados sem erros.

> As 26 tarefas concluídas anteriores a 2026-10-27 foram preservadas em [TASKS.archive.md](./TASKS.archive.md).

## Canceladas

(nenhuma)
