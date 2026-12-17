<?php

namespace App\Filament\Pages;

use App\Models\WorkLog;
use App\Services\Audit;
use App\Services\HrService;
use App\Support\Xlsx;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

/** Relevé des heures par période (M14) : pointages d'intervention et heures déclarées, exportable en Excel. */
class WorkHours extends Page
{
    protected string $view = 'filament.pages.work-hours';

    protected static string|\UnitEnum|null $navigationGroup = 'Ressources humaines';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationLabel = 'Relevé des heures';

    protected static ?string $title = 'Relevé des heures';

    protected static ?string $slug = 'rh/heures';

    protected static ?int $navigationSort = 6;

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('hr.view') ?? false;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public function period(): array
    {
        $tz = config('elecinfo.timezone');
        $parse = fn (?string $d, Carbon $default) => rescue(fn () => $d ? Carbon::createFromFormat('Y-m-d', $d, $tz) : $default, $default, false);

        return [$parse($this->from, now($tz)->startOfMonth())->startOfDay(), $parse($this->to, now($tz))->endOfDay()];
    }

    public function rows(): array
    {
        [$from, $to] = $this->period();

        return app(HrService::class)->hours($from, $to);
    }

    public function export()
    {
        [$from, $to] = $this->period();
        Audit::log('export.excel', null, ['list' => 'Relevé des heures', 'from' => $from->toDateString(), 'to' => $to->toDateString()]);

        return Xlsx::download('heures_'.$from->format('Y-m-d').'_'.$to->format('Y-m-d').'.xlsx',
            ['Matricule', 'Employé', 'Service', 'Heures d\'intervention', 'Heures déclarées', ...array_values(WorkLog::ACTIVITIES), 'Total'],
            collect($this->rows())->map(fn ($r) => [$r['employee']->number, $r['employee']->name, $r['employee']->department, $r['tickets'], $r['logs'],
                ...array_map(fn ($k) => $r['by_activity'][$k] ?? 0, array_keys(WorkLog::ACTIVITIES)), $r['total']]));
    }
}
