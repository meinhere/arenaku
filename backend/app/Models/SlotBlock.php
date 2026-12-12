<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SlotBlock extends Model
{
    protected $fillable = ['field_id','date','start_hour','end_hour','reason','note','created_by'];
    protected $casts = ['date' => 'date:Y-m-d'];
    public function field(): BelongsTo { return $this->belongsTo(Field::class); }
}
