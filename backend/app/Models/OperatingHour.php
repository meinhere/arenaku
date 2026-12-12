<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class OperatingHour extends Model { protected $fillable = ['field_id','day_of_week','open_hour','close_hour']; }
