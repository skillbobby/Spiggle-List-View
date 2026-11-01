<?php

namespace Spiggle\ListView\Support;

use Filament\Support\Components\ComponentManager;
use Filament\Support\Components\Contracts\ScopedComponentManager;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Model;

class ListViewChrome
{
    /**
     * @var array<int, true>
     */
    protected static array $appliedTo = [];

    public static function apply(): void
    {
        $managers = [app(ComponentManager::class)];

        if (app()->bound(ScopedComponentManager::class)) {
            $managers[] = app(ScopedComponentManager::class);
        }

        foreach ($managers as $manager) {
            $id = spl_object_id($manager);

            if (isset(self::$appliedTo[$id])) {
                continue;
            }

            self::$appliedTo[$id] = true;
            $manager->configureUsing(Table::class, function (Table $table): void {
                self::decorate($table);
            }, isImportant: true);
        }
    }

    public static function sync(HasTable $livewire): void
    {
        if (! ListView::isList($livewire)) {
            return;
        }

        $table = $livewire->getTable();
        self::applyListLayout($table);

        if (property_exists($livewire, 'tableGrouping')) {
            $livewire->tableGrouping = 'slv_letter:asc';
        }
    }

    public static function showsToggle(mixed $livewire): bool
    {
        return $livewire instanceof HasTable && ! $livewire instanceof TableWidget;
    }

    protected static function decorate(Table $table): void
    {
        $livewire = $table->getLivewire();

        $table->extraAttributes(function () use ($livewire): array {
            return [
                'class' => ListView::isList($livewire) ? 'slv-is-list' : 'slv-is-table',
            ];
        }, merge: true);
    }

    public static function applyListLayout(Table $table): void
    {
        if (array_key_exists('slv_avatar', $table->getColumns())) {
            return;
        }

        $title = ListView::titleAttribute($table);
        $subtitle = ListView::subtitleAttribute($table);
        $sortColumns = self::databaseColumns($table, $title, 'sort');
        $searchColumns = self::databaseColumns($table, $title, 'search');

        $titleColumn = TextColumn::make($title)
            ->weight(FontWeight::Medium);

        if ($searchColumns !== []) {
            $titleColumn->searchable($searchColumns);
        }

        if ($sortColumns !== []) {
            $titleColumn->sortable($sortColumns);
        }

        $stack = [
            $titleColumn,
        ];

        if (is_string($subtitle) && $subtitle !== '') {
            $stack[] = TextColumn::make($subtitle)
                ->color('gray')
                ->size(TextSize::ExtraSmall)
                ->searchable();
        }

        $table->columns([
            Split::make([
                ViewColumn::make('slv_avatar')
                    ->label('')
                    ->view('list-view::avatar')
                    ->getStateUsing(fn (mixed $record): string => ListView::avatar($table, $record))
                    ->grow(false),
                Stack::make($stack)->space(1),
            ]),
        ]);

        $group = Group::make('slv_letter')
            ->label('')
            ->titlePrefixedWithLabel(false)
            ->getKeyFromRecordUsing(function (Model $record) use ($table): string {
                return ListView::letter(ListView::title($table, $record));
            })
            ->getTitleFromRecordUsing(function (Model $record) use ($table): string {
                return ListView::letter(ListView::title($table, $record));
            })
            ->groupQueryUsing(fn ($query) => $query)
            ->orderQueryUsing(function ($query, string $direction) use ($sortColumns) {
                foreach ($sortColumns as $column) {
                    $query->orderBy($query->getModel()->qualifyColumn($column), $direction);
                }

                return $query;
            })
            ->scopeQueryByKeyUsing(fn ($query) => $query);

        $table
            ->groups([$group])
            ->defaultGroup($group)
            ->groupingSettingsHidden();

        if ($sortColumns !== []) {
            $table->defaultSort($sortColumns[0], 'asc');
        }
    }

    /**
     * Columns an accessor title can safely use in SQL.
     *
     * @return array<int, string>
     */
    protected static function databaseColumns(Table $table, string $attribute, string $kind): array
    {
        $modelClass = $table->getModel();

        if (! is_string($modelClass) || ! is_subclass_of($modelClass, Model::class)) {
            return [];
        }

        $model = new $modelClass;
        $column = $table->getColumn($attribute);

        if ($column === null) {
            return [];
        }

        $names = match ($kind) {
            'sort' => method_exists($column, 'getSortColumns') ? $column->getSortColumns($model) : [],
            'search' => method_exists($column, 'getSearchColumns') ? $column->getSearchColumns($model) : [],
            default => [],
        };

        $appends = $model->getAppends();

        return array_values(array_filter(
            $names,
            fn (string $name): bool => $name !== '' && ! str_contains($name, '.') && ! in_array($name, $appends, true),
        ));
    }
}
