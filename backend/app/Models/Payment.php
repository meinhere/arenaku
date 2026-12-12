<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Payment extends Model
{
    protected $fillable = ['booking_id','kind','amount','method','paid_at','recorded_by'];
    protected $casts = ['paid_at' => 'datetime'];
}
