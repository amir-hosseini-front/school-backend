<?php

namespace App\Modules\Content\Models;

use App\Modules\Students\Models\Student;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LibraryLoan extends Model
{
    use BelongsToSchool;

    protected $table = 'library_loans';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'borrowed_at' => 'date:Y-m-d',
            'due_at' => 'date:Y-m-d',
            'returned_at' => 'date:Y-m-d',
            'fine_amount' => 'float',
            'fine_paid' => 'boolean',
            'renewals' => 'integer',
        ];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(LibraryBook::class, 'book_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
