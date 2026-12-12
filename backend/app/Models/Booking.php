<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Booking extends Model
{
    protected $fillable = ['venue_id','field_id','customer_id','code','date','start_hour','end_hour','total_amount','dp_amount','status','hold_expires_at','source','created_by','note'];
    protected $casts = ['date' => 'date:Y-m-d', 'hold_expires_at' => 'datetime'];
    public function field(): BelongsTo { return $this->belongsTo(Field::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function venue(): BelongsTo { return $this->belongsTo(Venue::class); }
    public function slots(): HasMany { return $this->hasMany(BookingSlot::class); }
    public function payments(): HasMany { return $this->hasMany(Payment::class); }
    /** Total yang sudah dibayar (dp+settlement dikurangi refund). */
    public function paidAmount(): int
    {
        $paid = (int) $this->payments()->whereIn('kind', ['dp','settlement'])->sum('amount');
        $refunded = (int) $this->payments()->where('kind', 'refund')->sum('amount');
        return $paid - $refunded;
    }
    public function outstandingAmount(): int { return max(0, $this->total_amount - $this->paidAmount()); }
    public function isHoldExpired(): bool
    {
        return $this->status === 'hold' && $this->hold_expires_at !== null && $this->hold_expires_at->isPast();
    }
}
