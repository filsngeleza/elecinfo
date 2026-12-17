<?php

namespace App\Filament\Concerns;

use App\Services\Audit;
use App\Support\Xlsx;
use Filament\Actions\Action;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Ajoute « Exporter (Excel) » à une liste du back-office : exporte les lignes filtrées et triées,
 * avec les colonnes visibles, telles qu'elles s'affichent. Chaque export est journalisé.
 */
trait ExportsExcel
{
    public const EXPORT_LIMIT = 10000;

    public function table(Table $table): Table
    {
        return parent::table($table)->pushHeaderActions([
            Action::make('exportExcel')->label('Exporter (Excel)')->icon('heroicon-o-table-cells')->color('gray')
                ->action(fn () => $this->exportExcel()),
        ]);
    }

    public function exportExcel()
    {
        $table = $this->getTable();
        $columns = collect($table->getVisibleColumns())
            ->filter(fn ($c) => $c instanceof TextColumn || $c instanceof IconColumn)
            ->values();
        $query = $this->getFilteredSortedTableQuery();
        $count = (clone $query)->count();
        $title = (string) $this->getTitle();
        Audit::log('export.excel', null, ['list' => $title, 'rows' => min($count, self::EXPORT_LIMIT)]);

        $rows = (function () use ($query, $columns) {
            foreach ($query->limit(self::EXPORT_LIMIT)->get() as $record) {
                yield $columns->map(function ($column) use ($record) {
                    $c = (clone $column)->record($record);
                    $state = $c->getState();
                    if ($c instanceof IconColumn) {
                        return is_bool($state) ? $state : (filled($state) ? 'Oui' : 'Non');
                    }
                    if (is_iterable($state) && ! is_string($state)) {
                        return collect($state)->map(fn ($s) => $c->formatState($s))->implode(', ');
                    }

                    return $state === null ? '' : $c->formatState($state);
                })->all();
            }
        })();

        return Xlsx::download(Str::slug($title).'_'.now(config('elecinfo.timezone'))->format('Y-m-d').'.xlsx', $columns->map(fn ($c) => (string) $c->getLabel())->all(), $rows);
    }
}
