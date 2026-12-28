<?php

declare(strict_types=1);

namespace MoonShine\Support;

use Illuminate\Support\Collection;

/**
 * @template T of object
 */
final class ListOf
{
    /**
     * @param  class-string<T>  $type
     * @param array<T> $items
     */
    public function __construct(private readonly string $type, private array $items)
    {
    }

    /**
     * @return class-string<T>
     */
    private function getType(): string
    {
        return $this->type;
    }

    /**
     * @return array<T>
     */
    private function getItems(): array
    {
        return new Collection($this->items)
            ->ensure($this->getType())
            ->all();
    }

    /**
     * @return self<T>
     */
    public function empty(): self
    {
        return new self($this->getType(), []);
    }

    /**
     * @param  object|class-string<T>  ...$data
     *
     * @return ListOf<T>
     */
    public function except(object|string ...$data): self
    {
        $condition = static fn (object $item): bool => new Collection($data)->every(
            fn (object|string $i): bool => match (true) {
                \is_string($i) => $item::class !== $i,
                \is_callable($i) => ! $i($item),
                default => $i !== $item,
            }
        );

        $this->items = array_filter($this->items, $condition);

        return $this;
    }

    /**
     * @param  object|class-string<T>  ...$data
     *
     * @return ListOf<T>
     */
    public function only(object|string ...$data): self
    {
        $condition = static fn (object $item): bool => new Collection($data)->contains(
            fn (object|string|callable $i): bool => match (true) {
                \is_string($i) => $item::class === $i,
                \is_callable($i) => (bool) $i($item),
                default => $i === $item,
            }
        );

        $this->items = array_filter($this->items, $condition);

        return $this;
    }

    /**
     * @param  T  ...$data
     *
     * @return ListOf<T>
     */
    public function add(object ...$data): self
    {
        foreach ($data as $item) {
            $this->items[] = $item;
        }

        return $this;
    }

    /**
     * @param  T  ...$data
     *
     * @return ListOf<T>
     */
    public function prepend(object ...$data): self
    {
        foreach ($data as $item) {
            array_unshift($this->items, $item);
        }

        return $this;
    }

    /**
     * @return array<T>
     */
    public function toArray(): array
    {
        return $this->getItems();
    }
}
