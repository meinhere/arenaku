<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
class Field extends Model
{
    use SoftDeletes;
    protected $fillable = ['venue_id','name','surface','is_active'];
    protected $casts = ['is_active' => 'boolean'];
    public function venue(): BelongsTo { return $this->belongsTo(Venue::class); }
    public function operatingHours(): HasMany { return $this->hasMany(OperatingHour::class); }
    public function priceRules(): HasMany { return $this->hasMany(PriceRule::class); }
    public function bookings(): HasMany { return $this->hasMany(Booking::class); }
    public function slotBlocks(): HasMany { return $this->hasMany(SlotBlock::class); }
    public function memberSchedules(): HasMany { return $this->hasMany(MemberSchedule::class); }
}
