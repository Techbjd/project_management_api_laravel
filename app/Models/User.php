<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $invite_code
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected static function booted(): void
    {
        // Every user gets a unique shareable invite code at creation.
        static::creating(function (User $user): void {
            if (empty($user->invite_code)) {
                do {
                    $code = strtoupper(Str::random(8));
                } while (static::where('invite_code', $code)->exists());

                $user->invite_code = $code;
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (string $value) => strtolower($value),
        );
    }

    /**
     * @return MorphMany<PersonalAccessToken, $this>
     */
    public function tokens(): MorphMany
    {
        return $this->morphMany(PersonalAccessToken::class, 'tokenable');
    }

    /**
     * Projects created by this user.
     *
     * @return HasMany<Project, $this>
     */
    public function ownedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'created_by');
    }

    /**
     * @return HasMany<ProjectMember, $this>
     */
    public function projectMemberships(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    /**
     * Projects this user participates in.
     *
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_members')
            ->withPivot('role_id')
            ->withTimestamps();
    }

    /**
     * The user's profile, if set up.
     *
     * @return HasOne<Profile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function createdTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'created_by');
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function assignedTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assignee_id');
    }

    /**
     * The user's membership in the given project, if any.
     */
    public function projectMembership(Project|int $project): ?ProjectMember
    {
        $projectId = $project instanceof Project ? $project->getKey() : $project;

        return $this->projectMemberships()
            ->with('role')
            ->where('project_id', $projectId)
            ->first();
    }

    /**
     * The user's role in the given project, if any.
     */
    public function projectRole(Project|int $project): ?Role
    {
        return $this->projectMembership($project)?->role;
    }

    /**
     * Check a project-scoped permission through the user's role.
     */
    public function hasProjectPermission(Project|int $project, string $permission): bool
    {
        $role = $this->projectRole($project);

        if ($role === null) {
            return false;
        }

        return $role->permissions()->where('name', $permission)->exists();
    }

    /**
     * Issue a new API token. Stores a SHA-256 hash, returns the
     * plain-text value once in Sanctum's "{id}|{plain}" format.
     *
     * @param  array<int, string>  $abilities
     */
    public function createToken(string $name = 'api', array $abilities = ['*'], ?Carbon $expiresAt = null): string
    {
        $plain = Str::random(40);

        /** @var PersonalAccessToken $token */
        $token = $this->tokens()->create([
            'name' => $name,
            'token' => hash('sha256', $plain),
            'abilities' => $abilities,
            'expires_at' => $expiresAt,
        ]);

        return $token->getKey().'|'.$plain;
    }
}
