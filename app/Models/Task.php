<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $ticket_number
 * @property int $project_id
 * @property int $created_by
 * @property int|null $assignee_id
 * @property string $title
 * @property string|null $subtitle
 * @property string|null $description
 * @property TaskStatus $status
 * @property TaskPriority $priority
 * @property string|null $estimated_hours
 * @property array<int, string>|null $labels
 * @property Carbon|null $due_date
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    protected $fillable = [
        'project_id',
        'created_by',
        'assignee_id',
        'title',
        'subtitle',
        'description',
        'status',
        'priority',
        'estimated_hours',
        'labels',
        'due_date',
    ];

    protected $attributes = [
        'status' => 'todo',
        'priority' => 'medium',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ticket_number' => 'integer',
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'estimated_hours' => 'decimal:2',
            'labels' => 'array',
            'due_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        // Auto-assign the next per-project ticket number (1, 2, 3...).
        static::creating(function (Task $task): void {
            if ($task->ticket_number === null) {
                $max = static::where('project_id', $task->project_id)->max('ticket_number');
                $task->ticket_number = ($max ?? 0) + 1;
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * Trigram-friendly title search. Uses pg_trgm GIN index on PostgreSQL.
     */
    #[Scope]
    protected function titledLike(Builder $query, string $term): Builder
    {
        $driver = $query->getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            return $query->whereRaw('title % ?', [$term]);
        }

        return $query->where('title', 'like', '%'.$term.'%');
    }
}
