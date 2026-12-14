<?php

namespace App\Models;

use Database\Factories\ProjectMemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $project_id
 * @property int $user_id
 * @property int $role_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ProjectMember extends Model
{
    /** @use HasFactory<ProjectMemberFactory> */
    use HasFactory;

    protected $fillable = [
        'project_id',
        'user_id',
        'role_id',
    ];

    protected static function booted(): void
    {
        // Application-level guard for "one owner per project".
        static::saving(function (ProjectMember $member): void {
            if (! $member->isOwnerRole()) {
                return;
            }

            $exists = static::where('project_id', $member->project_id)
                ->where('role_id', $member->role_id)
                ->when($member->exists, fn ($query) => $query->where('id', '!=', $member->id))
                ->exists();

            if ($exists) {
                throw new InvalidArgumentException('Project already has an owner.');
            }
        });
    }

    /**
     * Whether this membership carries the owner role.
     */
    public function isOwnerRole(): bool
    {
        $role = $this->relationLoaded('role') ? $this->role : $this->role()->first();

        return $role?->name === 'owner';
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
