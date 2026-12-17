<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use SoftDeletes;

    public const TYPES = ['individual' => 'Particulier', 'company' => 'Entreprise / institution'];

    public const STATUSES = ['prospect' => 'Prospect', 'client' => 'Client', 'inactive' => 'Inactif'];

    public const SOURCES = ['web' => 'Site web', 'simulator' => 'Simulateur solaire', 'whatsapp' => 'WhatsApp', 'phone' => 'Téléphone', 'fair' => 'Salon / événement', 'referral' => 'Recommandation', 'walk_in' => 'Visite au bureau', 'other' => 'Autre'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['domains' => 'array', 'marketing_consent' => 'boolean', 'marketing_consent_at' => 'datetime', 'requires_order_approval' => 'boolean', 'whatsapp_opt_in_at' => 'datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class);
    }

    public function sites(): HasMany
    {
        return $this->hasMany(ClientSite::class);
    }

    public function interactions(): HasMany
    {
        return $this->hasMany(Interaction::class)->latest('occurred_at');
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    public function quoteRequests(): HasMany
    {
        return $this->hasMany(QuoteRequest::class);
    }

    public function equipment(): HasMany
    {
        return $this->hasMany(Equipment::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Recherche par nom, téléphone ou e-mail (critère M02). */
    public function scopeSearch(Builder $q, string $term): Builder
    {
        $digits = preg_replace('/\D+/', '', $term);

        return $q->where(function ($w) use ($term, $digits) {
            $w->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%");
            if (strlen($digits) >= 6) {
                $w->orWhere('phone', 'like', '%'.substr($digits, -9).'%');
            }
        });
    }

    /** Commercial : ne voit que ses dossiers ; les responsables voient tout (M02). */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        if ($user->can('crm.view_all')) {
            return $q;
        }

        return $q->where('owner_id', $user->id);
    }
}
