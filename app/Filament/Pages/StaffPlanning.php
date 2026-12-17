<?php

namespace App\Filament\Pages;

use App\Models\Team;
use App\Services\HrService;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

/** Planning consolidé du personnel (M14) : absences, interventions, formations et projets, sur deux semaines. */
class StaffPlanning extends Page
{
    protected string $view = 'filament.pages.staff-planning';

    protected static string|\UnitEnum|null $navigationGroup = 'Ressources humaines';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar';

    protected static ?string $navigationLabel = 'Planning du personnel';

    protected static ?string $title = 'Planning du personnel';

    protected static ?string $slug = 'rh/planning';

    protected static ?int $navigationSort = 4;

    #[Url]
    public ?string $start = null;

    #[Url]
    public ?int $team = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('hr.planning') ?? false;
    }

    public function from(): Carbon
    {
        $tz = config('elecinfo.timezone');
        $d = rescue(fn () => $this->start ? Carbon::createFromFormat('Y-m-d', $this->start, $tz) : null, null, false) ?? now($tz);

        return $d->startOfWeek()->startOfDay();
    }

    public function shift(int $weeks): void
    {
        $this->start = $this->from()->addWeeks($weeks)->toDateString();
    }

    public function teams(): array
    {
        return Team::query()->where('active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    public function rows(): array
    {
        $from = $this->from();

        return app(HrService::class)->planning($from, $from->copy()->addDays(13), $this->team ?: null);
    }
}
