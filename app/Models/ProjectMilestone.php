<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOpenProject;
use App\Services\CommunicationService;
use Illuminate\Database\Eloquent\Model;

class ProjectMilestone extends Model
{
    use BelongsToOpenProject;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'reached_at' => 'datetime', 'late_alerted_on' => 'date', 'visible_to_client' => 'boolean', 'client_notified_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // M17 : le client est prévenu quand un jalon qui lui est visible est atteint.
        static::saved(function (ProjectMilestone $m) {
            if ($m->reached_at && $m->visible_to_client && ! $m->client_notified_at && ($m->wasChanged('reached_at') || $m->wasChanged('visible_to_client') || $m->wasRecentlyCreated)) {
                app(CommunicationService::class)->milestoneReached($m);
            }
        });
    }

    /** Jalon dépassé et non atteint : en alerte. */
    public function isOverdue(): bool
    {
        return $this->reached_at === null && $this->due_date->lt(today(config('elecinfo.timezone')));
    }
}
