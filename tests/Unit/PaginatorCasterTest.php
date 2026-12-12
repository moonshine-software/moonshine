<?php

declare(strict_types=1);

use Illuminate\Contracts\Pagination\CursorPaginator as CursorPaginatorContract;
use Illuminate\Contracts\Pagination\Paginator as PaginatorContract;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\LazyCollection;
use MoonShine\Crud\TypeCasts\PaginatorCaster;

uses()->group('pagination');

it('preserves iterable resource results and their pagination metadata', function (): void {
    $items = ['one', 'two'];

    foreach ([
        $items,
        new LazyCollection($items),
        new Paginator($items, 2),
        new LengthAwarePaginator($items, 10, 2),
        new CursorPaginator($items, 2),
    ] as $result) {
        expect(PaginatorCaster::toIterable($result))->toBe($result);
    }
});

it('extracts keyed items when a paginator only implements the contract', function (string $contract): void {
    $items = [5 => 'one', 8 => 'two'];
    $paginator = $this->createStub($contract);
    $paginator->method('items')->willReturn($items);

    expect(PaginatorCaster::toIterable($paginator))->toBe($items);
})->with([PaginatorContract::class, CursorPaginatorContract::class]);
