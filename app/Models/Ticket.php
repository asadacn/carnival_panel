<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    use HasFactory;

    /**
     * Status groups shown in the ticket screen. The `tickets.status` enum has
     * open / pending / in_progress / resolved / closed; staff think in three buckets.
     */
    public const STATUS_GROUPS = [
        'pending'  => ['pending'],
        'progress' => ['open', 'assigned', 'in_progress'],
        'closed'   => ['closed', 'resolved'],
    ];

    public const PRIORITIES = ['low', 'medium', 'high'];

    /** How long a technician is promised to need, by priority (minutes). Also drives "overdue". */
    public const ETA_MINUTES = ['high' => 60, 'medium' => 90, 'low' => 120];

    protected $fillable = [
        'client_id',
        'technician_id',
        'complain_type_id',
        'kind',
        'description',
        'priority',
        'status',
        'opened_at',
        'assigned_at',
        'closed_at',
    ];

    protected $casts = [
        'opened_at'   => 'datetime',
        'assigned_at' => 'datetime',
        'closed_at'   => 'datetime',
    ];

    // ── Relationships ─────────────────────────────────────────────────────────

    /**
     * Includes soft-deleted clients: their old tickets must still load.
     * (Without this, one ticket of a deleted client breaks the whole list.)
     */
    public function client()
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function technician()
    {
        return $this->belongsTo(Technician::class);
    }

    public function complainType()
    {
        return $this->belongsTo(ComplainType::class);
    }

    public function timeline()
    {
        return $this->hasMany(TicketTimeline::class);
    }

    /** Supplies taken out of stock for this ticket (see App\Services\InventoryService). */
    public function supplyMovements()
    {
        return $this->hasMany(InventoryMovement::class);
    }

    // ── Kind ──────────────────────────────────────────────────────────────────

    public const KIND_SUPPORT = 'support';
    public const KIND_NEW_CONNECTION = 'new_connection';

    public function isNewConnection(): bool
    {
        return $this->kind === self::KIND_NEW_CONNECTION;
    }

    /** "New connection" or the complaint type. */
    public function typeName(): string
    {
        if ($this->isNewConnection()) {
            return 'New connection';
        }

        return $this->complainType ? $this->complainType->name : 'N/A';
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    /** Not closed / resolved yet. */
    public function scopeActive($query)
    {
        return $query->whereNotIn('status', self::STATUS_GROUPS['closed']);
    }

    /** Pending, in progress or closed (see STATUS_GROUPS). */
    public function scopeInGroup($query, string $group)
    {
        return $query->whereIn('status', self::STATUS_GROUPS[$group] ?? []);
    }

    /** Assigned, still open, and past the promised time for its priority. */
    public function scopeOverdue($query)
    {
        return $query->whereIn('status', self::STATUS_GROUPS['progress'])
            ->whereNotNull('assigned_at')
            ->where(function ($q) {
                foreach (self::ETA_MINUTES as $priority => $minutes) {
                    $q->orWhere(function ($w) use ($priority, $minutes) {
                        $w->where('priority', $priority)
                            ->where('assigned_at', '<', now()->subMinutes($minutes));
                    });
                }
            });
    }

    // ── Accessors ─────────────────────────────────────────────────────────────

    public function getIsClosedAttribute(): bool
    {
        return in_array($this->status, self::STATUS_GROUPS['closed'], true);
    }

    public function getEtaMinutesAttribute(): int
    {
        return self::ETA_MINUTES[$this->priority] ?? self::ETA_MINUTES['low'];
    }

    /** "1 hour", "1.5 hours", "2 hours" */
    public function getEtaLabelAttribute(): string
    {
        $hours = $this->eta_minutes / 60;

        return ($hours == 1 ? '1 hour' : rtrim(rtrim(number_format($hours, 1), '0'), '.') . ' hours');
    }

    /** Bengali phrase used in the SMS to the client. */
    public function getEtaBanglaAttribute(): string
    {
        return [
            'high'   => '১ ঘন্টার মধ্যে',
            'medium' => '১.৫ ঘন্টার মধ্যে',
        ][$this->priority] ?? '২ ঘন্টার মধ্যে';
    }

    /** When the assigned technician is expected to be done. */
    public function getDueAtAttribute(): ?Carbon
    {
        return $this->assigned_at ? $this->assigned_at->copy()->addMinutes($this->eta_minutes) : null;
    }

    /** Minutes past the promised time (0 when on time, closed or not assigned). */
    public function getOverdueMinutesAttribute(): int
    {
        if ($this->is_closed || !$this->due_at) {
            return 0;
        }

        return max(0, (int) $this->due_at->diffInMinutes(now(), false));
    }

    /** Minutes left before the promised time (null when not applicable). */
    public function getMinutesLeftAttribute(): ?int
    {
        if ($this->is_closed || !$this->due_at) {
            return null;
        }

        return max(0, (int) now()->diffInMinutes($this->due_at, false));
    }

    /** How long the ticket took, in minutes (closed tickets only). */
    public function getResolutionMinutesAttribute(): ?int
    {
        if (!$this->is_closed) {
            return null;
        }

        $start = $this->opened_at ?? $this->created_at;
        $end = $this->closed_at ?? $this->updated_at;

        return $start && $end ? max(0, (int) $start->diffInMinutes($end)) : null;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /** Write a line in the ticket's history, signed with the logged-in user. */
    public function log(string $action, ?string $note = null): TicketTimeline
    {
        return $this->timeline()->create([
            'action'       => $action,
            'performed_by' => auth()->check() ? auth()->user()->name : 'Manager',
            'note'         => $note,
        ]);
    }

    /** 75 → "1h 15m", 45 → "45m", 120 → "2h" */
    public static function humanMinutes(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes . 'm';
        }

        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        if ($h >= 48) {
            return intdiv($h, 24) . 'd';
        }

        return $m ? "{$h}h {$m}m" : "{$h}h";
    }
}
