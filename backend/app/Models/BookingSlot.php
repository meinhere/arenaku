<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class BookingSlot extends Model
{
    protected $fillable = ['booking_id','field_id','date','hour_start','active','slot_key'];
    protected $casts = ['date' => 'date:Y-m-d', 'active' => 'boolean'];
    public function booking(): BelongsTo { return $this->belongsTo(Booking::class); }
    public static function keyFor(int $fieldId, string $date, int $hour): string
    {
        return $fieldId.'|'.$date.'|'.$hour;
    }
    /** Lepas slot: matikan flag dan kosongkan slot_key agar jam bisa dipesan lagi. */
    public function release(): void { $this->update(['active' => false, 'slot_key' => null]); }
}
