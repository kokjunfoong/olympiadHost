<?php

namespace App\Models;

use App\Models\Section;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Submission extends Model
{
    use HasFactory;

    protected $fillable = ['student_id', 'section_id', 'file', 'disk', 'pages', 'uploaded_by'];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function section()
    {
        return $this->belongsTo(Section::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Every upload is kept; the newest one for a student and section is the sheet that is graded. */
    public function isCurrent(): bool
    {
        return ! static::where('student_id', $this->student_id)->where('section_id', $this->section_id)->where('id', '>', $this->id)->exists();
    }
}
