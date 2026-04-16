<?php

declare(strict_types=1);

namespace Zyd\Lookup\Builders;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Zyd\Lookup\DTOs\LookupOptionData;
use Zyd\Lookup\DTOs\LookupPaginationData;
use Zyd\Lookup\DTOs\LookupRequestData;
use Zyd\Lookup\Support\LookupRequestParser;
use Zyd\Lookup\Support\LookupResponseFactory;

class LookupBuilder
{
    /** @var array<int, string> */
    private array $searchable = [];

    private string|Closure $value = 'id';

    /** @var string|Closure(object): mixed */
    private string|Closure $label = 'name';

    /** @var null|Closure(object): array<string, mixed> */
    private ?Closure $meta = null;

    /** @var array<string, Closure(Builder, mixed): void> */
    private array $filters = [];

    private int $defaultPerPage = 20;

    private int $maxPerPage = 100;

    private string $selectedColumn = 'id';

    private string $excludeColumn = 'id';

    private ?LookupRequestData $requestData = null;

    public function __construct(
        private readonly Builder $query,
        private readonly LookupResponseFactory $responseFactory,
        private readonly bool $ignoreUnknownFilters = true,
    ) {}

    /**
     * @param  array<int, string>  $columns
     */
    public function searchable(array $columns): self
    {
        $this->searchable = $columns;

        return $this;
    }

    public function value(string|Closure $resolver): self
    {
        $this->value = $resolver;

        return $this;
    }

    public function label(string|Closure $resolver): self
    {
        $this->label = $resolver;

        return $this;
    }

    public function meta(?Closure $resolver): self
    {
        $this->meta = $resolver;

        return $this;
    }

    /**
     * @param  Closure(Builder, mixed): void  $callback
     */
    public function filter(string $key, Closure $callback): self
    {
        $this->filters[$key] = $callback;

        return $this;
    }

    public function defaultPerPage(int $value): self
    {
        $this->defaultPerPage = max(1, $value);

        return $this;
    }

    public function maxPerPage(int $value): self
    {
        $this->maxPerPage = max(1, $value);

        return $this;
    }

    public function selectedUsing(string $column = 'id'): self
    {
        $this->selectedColumn = $column;

        return $this;
    }

    public function excludeUsing(string $column = 'id'): self
    {
        $this->excludeColumn = $column;

        return $this;
    }

    public function applyRequest(Request $request): self
    {
        $this->requestData = (new LookupRequestParser($this->defaultPerPage, $this->maxPerPage))
            ->parse($request);

        return $this;
    }

    public function response(): JsonResponse
    {
        if ($this->requestData === null) {
            throw new \LogicException('Call applyRequest() before response().');
        }

        $q = trim($this->requestData->query);
        $selected = $this->requestData->selected;

        if ($q === '' && $selected !== []) {
            return $this->resolveSelectedResponse();
        }

        if ($q !== '' && $this->searchable === []) {
            return $this->emptySearchResponse();
        }

        if ($q !== '' && $selected !== [] && $this->requestData->page === 1) {
            return $this->searchWithPrependedSelected();
        }

        return $this->searchOrBrowseResponse();
    }

    private function emptySearchResponse(): JsonResponse
    {
        $pagination = new LookupPaginationData(
            page: $this->requestData->page,
            perPage: $this->requestData->perPage,
            hasMore: false,
            total: 0,
        );

        return $this->responseFactory->json([], $pagination);
    }

    private function resolveSelectedResponse(): JsonResponse
    {
        $allSelected = $this->requestData->selected;
        $total = count($allSelected);
        $page = $this->requestData->page;
        $perPage = $this->requestData->perPage;

        /** @var array<int, string|int> $pageIds */
        $pageIds = Collection::make($allSelected)
            ->forPage($page, $perPage)
            ->values()
            ->all();

        if ($pageIds === []) {
            $pagination = new LookupPaginationData(
                page: $page,
                perPage: $perPage,
                hasMore: false,
                total: $total,
            );

            return $this->responseFactory->json([], $pagination);
        }

        $base = $this->cloneBaseQuery();
        $this->applyRegisteredFilters($base);

        $models = $base
            ->whereIn($base->qualifyColumn($this->selectedColumn), $pageIds)
            ->get();

        $ordered = $this->orderModelsBySelected($models, $pageIds);
        $options = array_map(fn (Model $model): LookupOptionData => $this->mapModel($model), $ordered);

        $hasMore = ($page * $perPage) < $total;

        $pagination = new LookupPaginationData(
            page: $page,
            perPage: $perPage,
            hasMore: $hasMore,
            total: $total,
        );

        return $this->responseFactory->json($options, $pagination);
    }

    private function searchOrBrowseResponse(): JsonResponse
    {
        $base = $this->cloneBaseQuery();
        $this->applyRegisteredFilters($base);
        $this->applyExclude($base);
        $this->applyHideSelectedWhenSearching($base);
        $this->applySearchConstraint($base);
        $this->applyDefaultOrdering($base);

        $paginator = $base->paginate(
            $this->requestData->perPage,
            ['*'],
            'page',
            $this->requestData->page,
        );

        /** @var array<int, LookupOptionData> $options */
        $options = $paginator->getCollection()
            ->map(fn (Model $model): LookupOptionData => $this->mapModel($model))
            ->all();

        $pagination = new LookupPaginationData(
            page: $paginator->currentPage(),
            perPage: $paginator->perPage(),
            hasMore: $paginator->hasMorePages(),
            total: (int) $paginator->total(),
        );

        return $this->responseFactory->json($options, $pagination);
    }

    /**
     * İlk sayfada: seçili ID’lere karşılık gelen satırlar öne alınır, kalan slotlar arama sonucuyla doldurulur.
     * Sayfalama toplamı, seçililer hariç arama evreninin adedidir.
     */
    private function searchWithPrependedSelected(): JsonResponse
    {
        $selectedIds = $this->uniqueSelectedIdsCapped();
        $perPage = $this->requestData->perPage;

        $prependedOptions = [];

        if ($selectedIds !== []) {
            $prependedBase = $this->cloneBaseQuery();
            $this->applyRegisteredFilters($prependedBase);
            $prependedModels = $prependedBase
                ->whereIn($prependedBase->qualifyColumn($this->selectedColumn), $selectedIds)
                ->get();
            $prependedOrdered = $this->orderModelsBySelected($prependedModels, $selectedIds);
            $prependedOptions = array_map(fn (Model $model): LookupOptionData => $this->mapModel($model), $prependedOrdered);
        }

        $remaining = max(0, $perPage - count($prependedOptions));

        $searchBase = $this->cloneBaseQuery();
        $this->applyRegisteredFilters($searchBase);
        $this->applyExclude($searchBase);

        if ($selectedIds !== []) {
            $searchBase->whereNotIn($searchBase->qualifyColumn($this->selectedColumn), $selectedIds);
        }

        $this->applySearchConstraint($searchBase);
        $this->applyDefaultOrdering($searchBase);

        $searchTotal = (clone $searchBase)->count();

        $searchOptions = [];

        if ($remaining > 0) {
            $searchRows = (clone $searchBase)
                ->skip(0)
                ->take($remaining)
                ->get();

            $searchOptions = $searchRows
                ->map(fn (Model $model): LookupOptionData => $this->mapModel($model))
                ->all();
        }

        $options = array_merge($prependedOptions, $searchOptions);

        $hasMore = $searchTotal > $remaining;

        $pagination = new LookupPaginationData(
            page: 1,
            perPage: $perPage,
            hasMore: $hasMore,
            total: $searchTotal,
        );

        return $this->responseFactory->json($options, $pagination);
    }

    private function applyDefaultOrdering(Builder $query): void
    {
        $query->orderBy($query->getModel()->getQualifiedKeyName());
    }

    private function applyHideSelectedWhenSearching(Builder $query): void
    {
        $q = trim($this->requestData->query);

        if ($q === '' || $this->requestData->selected === []) {
            return;
        }

        $ids = $this->uniqueSelectedIdsCapped();

        if ($ids !== []) {
            $query->whereNotIn($query->qualifyColumn($this->selectedColumn), $ids);
        }
    }

    /**
     * @return list<string|int>
     */
    private function uniqueSelectedIdsCapped(): array
    {
        $out = [];

        foreach ($this->requestData->selected as $id) {
            if (! in_array($id, $out, true)) {
                $out[] = $id;
            }

            if (count($out) >= 50) {
                break;
            }
        }

        return $out;
    }

    private function cloneBaseQuery(): Builder
    {
        return clone $this->query;
    }

    private function applyRegisteredFilters(Builder $query): void
    {
        foreach ($this->requestData->filters as $key => $value) {
            if (isset($this->filters[$key])) {
                ($this->filters[$key])($query, $value);

                continue;
            }

            if (! $this->ignoreUnknownFilters) {
                throw new \InvalidArgumentException(sprintf('Unknown lookup filter [%s].', $key));
            }
        }
    }

    private function applyExclude(Builder $query): void
    {
        if ($this->requestData->exclude === []) {
            return;
        }

        $query->whereNotIn($query->qualifyColumn($this->excludeColumn), $this->requestData->exclude);
    }

    private function applySearchConstraint(Builder $query): void
    {
        $term = trim($this->requestData->query);

        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $inner) use ($like): void {
            foreach ($this->searchable as $index => $column) {
                if ($index === 0) {
                    $inner->where($column, 'LIKE', $like);
                } else {
                    $inner->orWhere($column, 'LIKE', $like);
                }
            }
        });
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, Model>  $models
     * @param  array<int, string|int>  $orderedIds
     * @return list<Model>
     */
    private function orderModelsBySelected($models, array $orderedIds): array
    {
        /** @var array<string, Model> $keyed */
        $keyed = [];

        foreach ($models as $model) {
            $key = $this->stringifyKey($model->getAttribute($this->selectedColumn));
            $keyed[$key] = $model;
        }

        $ordered = [];

        foreach ($orderedIds as $id) {
            $key = $this->stringifyKey($id);

            if (isset($keyed[$key])) {
                $ordered[] = $keyed[$key];
            }
        }

        return $ordered;
    }

    private function stringifyKey(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return (string) $value;
    }

    private function mapModel(Model $model): LookupOptionData
    {
        $value = $this->resolveValue($model);
        $label = (string) $this->resolveLabel($model);

        $meta = null;

        if ($this->meta !== null) {
            /** @var array<string, mixed> $resolved */
            $resolved = ($this->meta)($model);

            if ($resolved !== []) {
                $meta = $resolved;
            }
        }

        return new LookupOptionData($value, $label, $meta);
    }

    private function resolveValue(Model $model): string|int
    {
        $raw = $this->value instanceof Closure
            ? ($this->value)($model)
            : $model->getAttribute($this->value);

        return $this->normalizeLookupPrimitive($raw);
    }

    private function resolveLabel(Model $model): string
    {
        $raw = $this->label instanceof Closure
            ? ($this->label)($model)
            : $model->getAttribute($this->label);

        return $raw === null ? '' : (string) $raw;
    }

    private function normalizeLookupPrimitive(mixed $raw): string|int
    {
        if (is_int($raw)) {
            return $raw;
        }

        if (is_string($raw) && preg_match('/^-?\d+$/', $raw) === 1) {
            return (int) $raw;
        }

        if ($raw === null) {
            return '';
        }

        if (is_float($raw)) {
            return (int) $raw;
        }

        return (string) $raw;
    }
}
