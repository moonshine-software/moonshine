<?php

declare(strict_types=1);

namespace MoonShine\UI\Traits\Fields;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use MoonShine\Contracts\Core\DependencyInjection\FileExtensionsConfiguratorContract;
use MoonShine\Contracts\UI\ComponentAttributesBagContract;
use MoonShine\Contracts\UI\RelationFieldContract;
use MoonShine\Support\Components\MoonShineComponentAttributeBag;
use MoonShine\Support\DTOs\FileItemExtra;
use MoonShine\Support\Stringify;
use MoonShine\UI\Contracts\FileableContract;
use MoonShine\UI\Fields\Json;
use MoonShine\UI\Fields\Template;
use MoonShine\UI\Traits\WithStorage;

trait FileTrait
{
    use WithStorage;

    /**
     * @var string[]|null
     */
    protected ?array $allowedExtensions = null;

    protected bool $disableDownload = false;

    protected bool $keepOriginalFileName = false;

    /** @var null|Closure(mixed, static): string */
    protected ?Closure $customName = null;

    /** @var null|Closure(string, int): string */
    protected ?Closure $names = null;

    /** @var null|Closure(string, int): array<string, mixed> */
    protected ?Closure $itemAttributes = null;

    /** @var null|Closure(string, int): ?FileItemExtra */
    protected ?Closure $extraAttributes = null;

    /** @var null|Closure(static): array<string, mixed> */
    protected ?Closure $dropzoneAttributes = null;

    /** @var null|Closure(static): Collection<array-key, string|null> */
    protected ?Closure $remainingValuesResolver = null;

    /** @var Collection<array-key, string|null>|null */
    protected ?Collection $remainingValues = null;

    public function dropzoneAttributes(Closure $attributes): static
    {
        $this->dropzoneAttributes = $attributes;

        return $this;
    }

    public function getDropzoneAttributes(): ComponentAttributesBagContract
    {
        $attributes = new MoonShineComponentAttributeBag(
            $this->dropzoneAttributes === null ? [] : \call_user_func($this->dropzoneAttributes, $this),
        );

        if (! $attributes->has('x-data')) {
            return $attributes->merge([
                'x-data' => 'sortable',
                'data-handle' => '.dropzone-item',
            ]);
        }

        return $attributes;
    }

    /**
     * @param  string|Closure(static): string  $url
     */
    public function reorderable(string|Closure $url, ?string $group = null): static
    {
        return $this->dropzoneAttributes(static function (FileableContract $ctx) use ($url, $group): array {
            $url = value($url, $ctx);

            return [
                'x-data' => "sortable(`$url`, `$group`)",
                'data-handle' => '.dropzone-item',
            ];
        });
    }

    /**
     * @param  Closure(string $filename, int $index): string  $callback
     */
    public function names(Closure $callback): static
    {
        $this->names = $callback;

        return $this;
    }

    /** @return Closure(string, int, static): string */
    public function resolveNames(): Closure
    {
        return function (string $filename, int $index = 0): string {
            if (\is_null($this->names)) {
                return $filename;
            }

            return \call_user_func($this->names, $filename, $index);
        };
    }

    /**
     * @param  Closure(string $filename, int $index): array<string, mixed>  $callback
     */
    public function itemAttributes(Closure $callback): static
    {
        $this->itemAttributes = $callback;

        return $this;
    }

    /**
     * @return Closure(string $filename, int $index, static): ComponentAttributesBagContract
     */
    public function resolveItemAttributes(): Closure
    {
        return function (string $filename, int $index = 0): ComponentAttributesBagContract {
            if (\is_null($this->itemAttributes)) {
                return new MoonShineComponentAttributeBag();
            }

            return new MoonShineComponentAttributeBag(
                (array)\call_user_func($this->itemAttributes, $filename, $index),
            );
        };
    }

    /**
     * @param  Closure(string $filename, int $index): ?FileItemExtra  $callback
     */
    public function extraAttributes(Closure $callback): static
    {
        $this->extraAttributes = $callback;

        return $this;
    }

    /**
     * @return Closure(string $filename, int $index, static): ?FileItemExtra
     */
    public function resolveExtraAttributes(): Closure
    {
        return function (string $filename, int $index = 0): ?FileItemExtra {
            if (\is_null($this->extraAttributes)) {
                return null;
            }

            return \call_user_func($this->extraAttributes, $filename, $index);
        };
    }

    public function keepOriginalFileName(): static
    {
        $this->keepOriginalFileName = true;

        return $this;
    }

    public function isKeepOriginalFileName(): bool
    {
        return $this->keepOriginalFileName;
    }

    /**
     * @param  Closure(mixed $file, static $ctx): string  $name
     */
    public function customName(Closure $name): static
    {
        $this->customName = $name;

        return $this;
    }

    /**
     * @return null|Closure(mixed $file, static $ctx): string
     */
    public function getCustomName(): ?Closure
    {
        return $this->customName;
    }

    /**
     * @param  string[]|'*'  $allowedExtensions
     */
    public function allowedExtensions(array|string $allowedExtensions): static
    {
        $this->allowedExtensions = \is_string($allowedExtensions) ? [$allowedExtensions] : $allowedExtensions;

        $this->setAttribute('accept', $this->getAcceptExtension() ?: '*/*');

        return $this;
    }

    public function getAcceptExtension(): string
    {
        $allowedExtensions = $this->getAllowedExtensions();

        if (\in_array('*', $allowedExtensions, true)) {
            return '*/*';
        }

        $extensions = array_map(
            static fn ($val): string => '.' . $val,
            $allowedExtensions,
        );

        return implode(',', $extensions);
    }

    /** @param (Closure(static): (bool|null))|bool|null $condition */
    public function disableDownload(Closure|bool|null $condition = null): static
    {
        $this->disableDownload = value($condition, $this) ?? true;

        return $this;
    }

    public function canDownload(): bool
    {
        return ! $this->disableDownload;
    }

    public function getPathWithDir(string $value): string
    {
        return $this->getPath($this->getPrependedDir($value));
    }

    public function getPath(string $value): string
    {
        return $this->getStorageUrl($value);
    }

    public function getPrependedDir(string $value): string
    {
        $dir = empty($this->getDir()) ? '' : $this->getDir() . '/';

        return Str::of($value)
            ->remove($dir)
            ->prepend($dir)
            ->value();
    }

    public function getHiddenRemainingValuesKey(): string
    {
        $column = (string) Str::of($this->getColumn())->explode('.')->last();

        return Str::of($this->getRequestNameDot())
            ->replaceLast($column, $this->getHiddenColumn())
            ->value();
    }

    public function getHiddenColumn(): string
    {
        $column = (string)Str::of($this->getVirtualColumn())->explode('.')->last();

        return "hidden_$column";
    }

    public function getHiddenRemainingValuesName(): string
    {
        $column = (string) Str::of($this->getColumn())->explode('.')->last();

        return Str::of($this->getNameAttribute())
            ->replaceLast($column, $this->getHiddenColumn())
            ->value();
    }

    public function getHiddenAttributes(): ComponentAttributesBagContract
    {
        return $this->getAttributes()->only(['data-level'])->merge([
            'name' => $this->getHiddenRemainingValuesName(),
            'data-name' => $this->getHiddenRemainingValuesName(),
        ]);
    }

    /**
     * @param  Closure(static $ctx): Collection<array-key, null|string>  $callback
     */
    public function remainingValuesResolver(Closure $callback): static
    {
        $this->remainingValuesResolver = $callback;

        return $this;
    }

    /**
     * @param  iterable<array-key, string|null>  $values
     */
    public function setRemainingValues(iterable $values): void
    {
        $this->remainingValues = new Collection($values);
    }

    /** @return Collection<array-key, covariant string|null> */
    public function getRemainingValues(): Collection
    {
        if (! \is_null($this->remainingValues)) {
            $values = $this->remainingValues;

            $this->remainingValues = null;

            return $values;
        }

        if (! \is_null($this->remainingValuesResolver)) {
            return \call_user_func($this->remainingValuesResolver, $this);
        }

        $requested = Collection::wrap(
            $this->getCore()->getRequest()->get($this->getHiddenRemainingValuesKey()),
        );

        if ($requested->isEmpty()) {
            return new Collection();
        }

        $stored = $this->getStoredFilePaths();

        return $requested
            ->filter(static fn (mixed $path): bool => \is_string($path) && $stored->containsStrict($path))
            ->values();
    }

    /** @return Collection<array-key, mixed> */
    private function getStoredFilePaths(): Collection
    {
        $field = $this;
        $path = '';

        // Rows can be reordered, so match the same column across the stored rows.
        while (($parent = $field->getParent()) instanceof Json
            || $parent instanceof Template
            || $parent instanceof RelationFieldContract
        ) {
            $multiple = match (true) {
                $parent instanceof Json => ! $parent->isObjectMode(),
                $parent instanceof RelationFieldContract => ! $parent->isToOne(),
                default => \array_is_list(Collection::wrap($parent->toValue(withDefault: false))->all()),
            };

            $path = $field->getColumn() . ($path === '' ? '' : ".$path");
            if ($multiple) {
                $path = "*.$path";
            }

            $field = $parent;
        }

        $values = $field->toValue(withDefault: false);

        return $path === ''
            ? Collection::wrap($values)
            : Collection::wrap(data_get($values, $path))->flatten(1);
    }

    public function isAllowedExtension(string $extension): bool
    {
        $allowedExtensions = $this->getAllowedExtensions();

        return empty($allowedExtensions)
               || \in_array('*', $allowedExtensions, true)
               || \in_array($extension, $allowedExtensions, true);
    }

    /**
     * @return string[]
     */
    public function getAllowedExtensions(): array
    {
        if ($this->allowedExtensions !== null) {
            return $this->allowedExtensions;
        }

        // Without Core, for example in console mode, and with configurators lacking file extension settings,
        // uploads stay unrestricted as before.
        if (! $this->hasCore()) {
            return [];
        }

        $config = $this->getCore()->getConfig();

        return $config instanceof FileExtensionsConfiguratorContract ? $config->getAllowedExtensions() : [];
    }

    protected function resolveValue(): mixed
    {
        if ($this->isMultiple() && ! $this->toValue(false) instanceof Collection) {
            return Collection::wrap($this->toValue(false));
        }

        return parent::resolveValue();
    }

    /**
     * @return string[]
     */
    public function getFullPathValues(): array
    {
        $values = $this->toFormattedValue();

        if (! $values) {
            return [];
        }

        if ($this->isMultiple()) {
            /** @var Collection<array-key, string> $collection */
            $collection = Collection::wrap($values);

            return $collection
                ->map(fn (string $value): string => $this->getPathWithDir($value))
                ->all();
        }

        return [$this->getPathWithDir(Stringify::value($values))];
    }

    /**
     * @param  array<string|null>|string|null  $newValue
     *
     * @return void
     */
    public function removeExcludedFiles(null|array|string $newValue = null): void
    {
        /** @var Collection<array-key, string|null> $values */
        $values = Collection::wrap(
            $this->toValue(withDefault: false),
        );

        if ($values->isNotEmpty() && $this->hasParent()) {
            $stored = $this->getStoredFilePaths();
            $values = $values->filter(static fn (?string $path): bool => $stored->containsStrict($path));
        }

        $values->diff($this->getRemainingValues())->each(
            function (?string $file) use ($newValue): void {
                $old = array_filter(\is_array($newValue) ? $newValue : [$newValue]);

                if ($file !== null && ! \in_array($file, $old, true)) {
                    $this->deleteFile($file);
                }
            },
        );
    }
}
