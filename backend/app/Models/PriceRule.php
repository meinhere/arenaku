<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class PriceRule extends Model
{
    protected $fillable = ['field_id','day_type','start_hour','end_hour','price_per_hour'];
    public function field(): BelongsTo { return $this->belongsTo(Field::class); }
}
