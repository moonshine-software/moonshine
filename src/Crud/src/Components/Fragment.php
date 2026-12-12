<?php

declare(strict_types=1);

namespace MoonShine\Crud\Components;

use Closure;
use InvalidArgumentException;
use JsonException;
use MoonShine\Contracts\Core\CrudResourceContract;
use MoonShine\Contracts\Core\PageContract;
use MoonShine\Contracts\UI\ComponentContract;
use MoonShine\Contracts\UI\HasAsyncContract;
use MoonShine\Core\Traits\NowOn;
use MoonShine\Crud\Resources\CrudResource;
use MoonShine\Support\AlpineJs;
use MoonShine\Support\DTOs\AsyncCallback;
use MoonShine\Support\Enums\JsEvent;
use MoonShine\UI\Components\AbstractWithComponents;
use MoonShine\UI\Traits\HasAsync;
use Throwable;

class Fragment extends AbstractWithComponents implements HasAsyncContract
{
    use HasAsync;
    use NowOn;

    protected string $view = 'moonshine::components.fragment';

    protected ?int $interval = null;

    protected Closure|bool $updateOnLoad = false;

    protected bool $withLoader = false;

    /**
     * @param  iterable<array-key, ComponentContract>  $components
     *
     * @throws Throwable
     */
    public function __construct(iterable $components = [])
    {
        parent::__construct($components);

        $this->async(function (Fragment $fragment): string {
            $page = $fragment->getNowOnPage() ?? $this->getCore()->getCrudRequest()->findPage();
            $resource = $fragment->getNowOnResource() ?? $this->getCore()->getCrudRequest()->getResource();

            if (\is_null($page) && \is_null($resource)) {
                return $this->getCore()->getRequest()->getUrlWithQuery([
                    '_fragment-load' => $fragment->getName(),
                ]);
            }

            $params = $fragment->getNowOnQueryParams();
            $itemID = $params['resourceItem'] ?? $this->getCore()->getCrudRequest()->getItemID();

            /** @var string */
            return $this->getCore()->getRouter()->getEndpoints()->toPage(
                page: $fragment->getNowOnPage() ?? $this->getCore()->getCrudRequest()->getPage(),
                resource: $fragment->getNowOnResource() ?? $this->getCore()->getCrudRequest()->getResource(),
                params: array_filter([
                    ...$fragment->getNowOnQueryParams(),
                    'resourceItem' => $itemID,
                ]),
                extra: [
                    'fragment' => $fragment->getName(),
                ]
            );
        });
    }

    /**
     * @param array<string, mixed> $params
     * @param CrudResourceContract|null $resource
     * @param PageContract|null $page
     * @param string|string[]|null $events
     * @throws Throwable
     */
    public function updateWith(
        array $params = [],
        CrudResourceContract|null $resource = null,
        PageContract|null $page = null,
        string|array|null $events = null,
        ?AsyncCallback $callback = null,
    ): static {
        /** @var ?CrudResource $resource */
        $resource ??= $this->getCore()->getCrudRequest()->getResource();
        $page ??= $this->getCore()->getCrudRequest()->getPage();

        $this->asyncEvents = $events;
        $this->asyncCallback = $callback;

        return $this->nowOn(
            $page,
            $resource,
            $params
        );
    }

    public function withQueryParams(): static
    {
        return $this->customAttributes(
            AlpineJs::asyncWithQueryParamsAttributes()
        );
    }

    /**
     * @param  array<string, string> $selectors
     */
    public function withSelectorsParams(array $selectors): static
    {
        return $this->customAttributes(
            AlpineJs::asyncSelectorsParamsAttributes($selectors)
        );
    }

    /**
     * @param  (Closure(static): bool)|bool  $condition
     */
    public function updateOnLoad(Closure|bool $condition = true): static
    {
        $this->updateOnLoad = $condition;

        return $this;
    }

    public function autoUpdate(int $ms): static
    {
        if ($ms <= 0) {
            throw new InvalidArgumentException('Must be greater than 0');
        }

        $this->interval = $ms;

        return $this;
    }

    public function withLoader(): static
    {
        $this->withLoader = true;

        return $this;
    }

    /**
     * @throws JsonException
     */
    protected function prepareBeforeRender(): void
    {
        parent::prepareBeforeRender();

        $this->xDataMethod('fragment', $this->getAsyncUrl());
        $this->customAttributes([
            AlpineJs::eventBlade(JsEvent::FRAGMENT_UPDATED, $this->getName())
            => 'fragmentUpdate(`' . $this->getAsyncEvents() . '`,' . json_encode(
                $this->getAsyncCallback(),
                JSON_THROW_ON_ERROR
            ) . ')',
        ]);

        if ($this->withLoader) {
            $this->class('relative isolate')->customAttributes([
                'x-bind:aria-busy' => 'String(busy)',
                'data-fragment-loading-event' => AlpineJs::event(JsEvent::FRAGMENT_LOADING, $this->getName()),
                AlpineJs::eventBlade(JsEvent::FRAGMENT_LOADING, $this->getName()) => 'fragmentLoading($event.detail?.until)',
            ]);
        }
    }

    protected function viewData(): array
    {
        return [
            'interval' => $this->interval,
            'updateOnLoad' => value($this->updateOnLoad, $this),
            'withLoader' => $this->withLoader,
        ];
    }
}
