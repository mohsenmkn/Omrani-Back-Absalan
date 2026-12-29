<?php

namespace Modules\WBS\App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Auth\App\Models\User;
use Modules\Document\App\Models\Document;

class TaskProgressEntry extends Model
{
    protected $fillable = [
        'task_id',
        'created_by',
        'quantity',
        'cumulative_quantity',
        'progress_percent',
        'notes',
        'reported_at',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'cumulative_quantity' => 'decimal:3',
        'progress_percent' => 'decimal:2',
        'reported_at' => 'datetime',
    ];

    public function task()
    {
        return $this->belongsTo(Task::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function documents()
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
