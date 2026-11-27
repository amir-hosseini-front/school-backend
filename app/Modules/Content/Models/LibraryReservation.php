<?php

namespace App\Modules\Content\Models;

use App\Modules\Students\Models\Student;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LibraryReservation extends Model
{
    use BelongsToSchool;

    protected $table = 'library_reservations';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['notified_at' => 'datetime'];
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
