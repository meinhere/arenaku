<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Venue extends Model
{
    protected $fillable = ['name','slug','address','whatsapp_admin','dp_percent','hold_minutes','timezone'];
    public function fields(): HasMany { return $this->hasMany(Field::class); }
    public function settings(): HasMany { return $this->hasMany(Setting::class); }
    public function setting(string $key, ?string $default = null): ?string
    {
        return $this->settings()->where('key', $key)->value('value') ?? $default;
    }
}
