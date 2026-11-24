<?php

declare(strict_types=1);

use HeliomarPM\LinqPHP\LinqPHP;
use PHPUnit\Framework\TestCase;

final class LinqPhase3OperatorsTest extends TestCase
{
    public function testImplementsCountableIteratorAggregateAndJsonSerializable(): void
    {
        $data = [
            ['id' => 1, 'name' => 'Ana'],
            ['id' => 2, 'name' => 'Bruno'],
        ];

        $linq = LinqPHP::from($data);

        $this->assertCount(2, $linq);
        $this->assertSame($data, iterator_to_array($linq));
        $this->assertSame(json_encode($data), json_encode($linq));
    }

    public function testPageSlicesCollectionWithOneBasedPagination(): void
    {
        $data = array_map(static fn(int $id): array => ['id' => $id], range(1, 10));

        $page2 = LinqPHP::from($data)->page(2, 3)->toArray();
        $this->assertSame([['id' => 4], ['id' => 5], ['id' => 6]], $page2);

        $page4 = LinqPHP::from($data)->page(4, 3)->toArray();
        $this->assertSame([['id' => 10]], $page4);
    }

    public function testPageRejectsInvalidArguments(): void
    {
        $this->expectException(InvalidArgumentException::class);

        LinqPHP::from([['id' => 1]])->page(0, 5);
    }

    public function testIndexByIndexesRowsByColumnOrClosure(): void
    {
        $data = [
            ['id' => 10, 'sku' => 'A1'],
            ['id' => 20, 'sku' => 'B2'],
        ];

        $byId = LinqPHP::from($data)->indexBy('id');
        $this->assertSame(['id' => 20, 'sku' => 'B2'], $byId[20]);

        $bySku = LinqPHP::from($data)->indexBy(static fn(array $r): string => 'key_' . $r['sku']);
        $this->assertSame(['id' => 10, 'sku' => 'A1'], $bySku['key_A1']);
    }

    public function testChunkSplitsCollectionIntoFixedBatches(): void
    {
        $data = array_map(static fn(int $id): array => ['id' => $id], range(1, 5));

        $chunks = LinqPHP::from($data)->chunk(2);

        $this->assertCount(3, $chunks);
        $this->assertSame([['id' => 1], ['id' => 2]], $chunks[0]);
        $this->assertSame([['id' => 3], ['id' => 4]], $chunks[1]);
        $this->assertSame([['id' => 5]], $chunks[2]);
    }

    public function testSingleAndSingleOrDefault(): void
    {
        $users = [
            ['id' => 1, 'role' => 'admin'],
            ['id' => 2, 'role' => 'editor'],
            ['id' => 3, 'role' => 'editor'],
        ];

        $this->assertSame($users[0], LinqPHP::from($users)->single(static fn(array $u): bool => $u['role'] === 'admin'));
        $this->assertNull(LinqPHP::from($users)->singleOrDefault(static fn(array $u): bool => $u['role'] === 'owner'));
        $this->assertSame(
            ['id' => 0],
            LinqPHP::from($users)->singleOrDefault(static fn(array $u): bool => $u['role'] === 'owner', default: ['id' => 0])
        );

        $this->expectException(OverflowException::class);
        LinqPHP::from($users)->single(static fn(array $u): bool => $u['role'] === 'editor');
    }

    public function testSingleThrowsUnderflowWhenEmpty(): void
    {
        $this->expectException(UnderflowException::class);

        LinqPHP::from([])->single();
    }

    public function testExceptAndIntersectSetOperations(): void
    {
        $a = [
            ['id' => 1, 'name' => 'A'],
            ['id' => 2, 'name' => 'B'],
            ['id' => 3, 'name' => 'C'],
            ['id' => 2, 'name' => 'B-dup'],
        ];
        $b = [
            ['id' => 2, 'name' => 'B'],
            ['id' => 4, 'name' => 'D'],
        ];

        $except = LinqPHP::from($a)->except($b, 'id')->toArray();
        $this->assertSame([1, 3], array_column($except, 'id'));

        $intersect = LinqPHP::from($a)->intersect($b, 'id')->toArray();
        $this->assertSame([2], array_column($intersect, 'id'));
    }
}
