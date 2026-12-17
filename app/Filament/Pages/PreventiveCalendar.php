<?php

namespace App\Filament\Pages;

use App\Models\Client;
use App\Models\EquipmentPlanState;
use App\Models\Ticket;
use App\Models\User;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/** Calendrier des visites préventives : ordres de travail planifiés et échéances à venir, par client et technicien. */
class PreventiveCalendar extends Page
{
    protected string $view = 'filament.pages.preventive-calendar';

    protected static string|\UnitEnum|null $navigationGroup = 'Maintenance';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationLabel = 'Calendrier préventif';

    protected static ?string $title = 'Calendrier préventif';

    protected static ?string $slug = 'maintenance/calendrier';

    protected static ?int $navigationSort = 4;

    #[Url]
    public int $days = 90;

    #[Url]
    public ?int $client = null;

    #[Url]
    public ?int $technician = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('gmao.view') ?? false;
    }

    public function clients(): Collection
    {
        return Client::query()->whereHas('equipment')->orderBy('name')->pluck('name', 'id');
    }

    public function technicians(): Collection
    {
        return User::role('technicien')->orderBy('name')->pluck('name', 'id');
    }

    /** Visites des $days prochains jours, regroupées par semaine : ordres de travail existants et échéances prévues. */
    public function visits(): Collection
    {
        $tz = config('elecinfo.timezone');
        $today = today($tz);
        $until = $today->copy()->addDays(in_array($this->days, [30, 90, 180, 365], true) ? $this->days : 90);

        $tickets = Ticket::query()->where('type', 'preventive')->whereNotIn('status', ['resolved', 'closed', 'cancelled'])
            ->where(fn ($q) => $q->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', $until->copy()->endOfDay()->utc()))
            ->when($this->client, fn ($q) => $q->where('client_id', $this->client))
            ->when($this->technician, fn ($q) => $q->whereHas('technicians', fn ($t) => $t->whereKey($this->technician)))
            ->with(['client', 'equipmentItem.site', 'technicians'])->get()
            ->map(fn (Ticket $t) => [
                'date' => ($t->scheduled_at?->timezone($tz) ?? $today)->copy()->startOfDay(),
                'client' => $t->client->name,
                'equipment' => $t->equipmentItem ? $t->equipmentItem->code.' · '.$t->equipmentItem->name : $t->equipment,
                'site' => $t->equipmentItem?->site?->name,
                'what' => $t->title,
                'technicians' => $t->technicians->pluck('name')->implode(', '),
                'ticket' => $t,
                'late' => $t->scheduled_at && $t->scheduled_at->lt(now()),
            ]);

        $covered = $tickets->map(fn ($v) => $v['ticket']->equipment_id.'-'.$v['ticket']->maintenance_plan_id)->all();
        $forecast = $this->technician ? collect() : EquipmentPlanState::query()->whereDate('next_due_on', '<=', $until)
            ->whereHas('plan', fn ($q) => $q->where('active', true))
            ->whereHas('equipment', fn ($q) => $q->where('status', '!=', 'decommissioned')->when($this->client, fn ($w) => $w->where('client_id', $this->client)))
            ->with(['plan', 'equipment.client', 'equipment.site'])->get()
            ->reject(fn ($s) => in_array($s->equipment_id.'-'.$s->maintenance_plan_id, $covered, true))
            ->map(fn (EquipmentPlanState $s) => [
                'date' => Carbon::parse($s->next_due_on->toDateString(), $tz),
                'client' => $s->equipment->client->name,
                'equipment' => $s->equipment->code.' · '.$s->equipment->name,
                'site' => $s->equipment->site?->name,
                'what' => $s->plan->name.' (ordre de travail créé '.$s->plan->lead_days.' j avant)',
                'technicians' => '',
                'ticket' => null,
                'late' => $s->next_due_on->lt($today),
            ]);

        return $tickets->concat($forecast)->sortBy(fn ($v) => $v['date']->timestamp)
            ->groupBy(fn ($v) => $v['date']->copy()->startOfWeek()->format('Y-m-d'));
    }
}
