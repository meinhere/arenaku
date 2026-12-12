<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class MemberSchedule extends Model
{
    protected $fillable = ['member_id','field_id','day_of_week','start_hour','end_hour','valid_from','valid_until'];
    protected $casts = ['valid_from' => 'date:Y-m-d', 'valid_until' => 'date:Y-m-d'];
    public function member(): BelongsTo { return $this->belongsTo(Member::class); }
}
