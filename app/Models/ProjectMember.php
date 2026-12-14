<?php

namespace App\Models;

use App\Enums\ProjectMemberRole;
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
 * @property ProjectMemberRole $role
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
        'role',
    ];

    protected $attributes = [
        'role' => 'member',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => ProjectMemberRole::class,
        ];
    }

    protected static function booted(): void
    {
        // Application-level guard for "one owner per project" on drivers
        // without a partial unique index (e.g. MySQL). PostgreSQL/SQLite
        // also enforce this via project_members_single_owner.
        static::saving(function (ProjectMember $member): void {
            $role = $member->role instanceof ProjectMemberRole
                ? $member->role->value
                : $member->role;

            if ($role === ProjectMemberRole::Owner->value) {
                $exists = static::where('project_id', $member->project_id)
                    ->where('role', ProjectMemberRole::Owner)
                    ->when($member->exists, fn ($query) => $query->where('id', '!=', $member->id))
                    ->exists();

                if ($exists) {
                    throw new InvalidArgumentException('Project already has an owner.');
                }
            }
        });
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
