<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Member extends Model
{
    protected $fillable = ['venue_id','customer_id','team_name','tier','active_from','active_until'];
    protected $casts = ['active_from' => 'date:Y-m-d', 'active_until' => 'date:Y-m-d'];
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function schedules(): HasMany { return $this->hasMany(MemberSchedule::class); }
}
