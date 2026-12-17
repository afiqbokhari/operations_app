<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Courier extends Model
{
    use LogsActivity, SoftDeletes;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSED = 'processed';
    public const STATUS_DISPATCHED = 'dispatched';
    public const STATUS_DELIVERED = 'delivered';

    public const STATUSES = [
        self::STATUS_PENDING => 'Pending',
        self::STATUS_PROCESSED => 'Processed',
        self::STATUS_DISPATCHED => 'Dispatched',
        self::STATUS_DELIVERED => 'Delivered',
    ];

    protected $fillable = [
        'reference_number',
        'date_handed',
        'matter_id',
        'case_reference',
        'contact_id',
        'address_to',
        'doc_type',
        'details',
        'courier_company',
        'tracking_number',
        'status',
        'handed_by',
        'processed_by',
        'dispatched_at',
        'delivered_at',
        'remarks',
        'logged_by',
    ];

    protected $casts = [
        'date_handed' => 'date',
        'doc_type' => 'array',
        'dispatched_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    protected $appends = ['status_label'];

    public function matter(): BelongsTo
    {
        return $this->belongsTo(FrontDeskMatter::class, 'matter_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(FrontDeskContact::class, 'contact_id');
    }

    public function handedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_by');
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function loggedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function scopeToday($query)
    {
        return $query->whereDate('date_handed', today());
    }
}
