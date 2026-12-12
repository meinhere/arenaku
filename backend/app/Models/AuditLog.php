<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AuditLog extends Model
{
    public $timestamps = false;
    protected $fillable = ['venue_id','actor','action','entity','entity_id','before','after','created_at'];
    protected $casts = ['before' => 'array', 'after' => 'array', 'created_at' => 'datetime'];
    public static function record(?int $venueId, ?string $actor, string $action, string $entity, ?int $entityId, ?array $before = null, ?array $after = null): void
    {
        static::create([
            'venue_id' => $venueId, 'actor' => $actor, 'action' => $action,
            'entity' => $entity, 'entity_id' => $entityId,
            'before' => $before, 'after' => $after, 'created_at' => now(),
        ]);
    }
}
