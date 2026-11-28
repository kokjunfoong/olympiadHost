<?php

namespace App\Http\Controllers;

use App\Ai\AnswerReading\SheetRejected;
use App\Models\MarkModeration;
use App\Models\Section;
use App\Models\Student;
use App\Models\Submission;
use App\Support\DownloadName;
use App\Support\SheetBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SubmissionsController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $submissions = Submission::with('student.delegation', 'section', 'uploader')
            ->whereHas('student', fn ($q) => $user->isGloballyGranted('view') ? $q : $q->whereIn('delegation_id', $this->viewableDelegationIds($user)))
            ->latest('id')->get();

        return view('submissions.index', compact('submissions'));
    }

    public function upload()
    {
        $user = auth()->user();
        $sections = Section::visibleTo(auth()->user())->get();
        $students = Student::with('delegation')->get()->filter(fn (Student $s) => $this->mayUploadFor($user, $s))->values();

        return view('submissions.upload', compact('sections', 'students'));
    }

    /**
     * One PDF, or photos of the pages in the order given, become a new version of the
     * student's sheet for the section; earlier versions stay. Photos are rebuilt as one
     * metadata-free PDF (see SheetBuilder), so downloads and answer reading handle one format.
     */
    public function store(Request $request, SheetBuilder $builder)
    {
        $maxKb = (int) config('submissions.max_file_kb');
        $maxPages = (int) config('submissions.max_pages');
        $data = $request->validate([
            'student_id' => 'required|exists:students,id',
            'section_id' => 'required|exists:sections,id',
            'file' => "required_without:files|file|max:$maxKb",
            'files' => "required_without:file|array|min:1|max:$maxPages",
            'files.*' => "file|max:$maxKb",
        ]);

        $student = Student::findOrFail($data['student_id']);
        $user = $request->user();
        abort_unless($this->mayUploadFor($user, $student), 403);

        $uploads = $request->file('files') ?: [$request->file('file')];
        $total = array_sum(array_map(fn ($f) => $f->getSize(), $uploads));
        if ($total > (int) config('submissions.max_total_kb') * 1024) {
            return back()->withErrors(['files' => 'The files together are larger than '.round(config('submissions.max_total_kb') / 1024).' MB.'])->withInput();
        }

        try {
            $sheet = $builder->build(array_map(fn ($f) => file_get_contents($f->getRealPath()), $uploads));
        } catch (SheetRejected $e) {
            return back()->withErrors(['file' => $e->getMessage()])->withInput();
        }

        $diskName = config('submissions.disk');
        $path = Str::random(40).'.pdf';

        $locked = DB::transaction(function () use ($student, $data, $user, $sheet, $diskName, $path) {
            $row = MarkModeration::lock($student->delegation_id, $data['section_id']);
            if (! MarkModeration::allowsEdit($row->state, $user, $student->delegation_id)) {
                return true;
            }
            Storage::disk($diskName)->put($path, $sheet['bytes']);
            Submission::create([
                'file' => $path, 'disk' => $diskName, 'pages' => $sheet['pages'],
                'section_id' => $data['section_id'], 'student_id' => $student->id, 'uploaded_by' => $user->id,
            ]);

            return false;
        });
        abort_if($locked, 403, 'The marks for this delegation and section are locked, so no sheet can be uploaded.');

        return redirect()->route('submissions.index')->with('success', __('common.answer_sheet_uploaded'));
    }

    public function download($id)
    {
        $submission = Submission::findOrFail($id);
        $disk = Storage::disk($submission->disk);

        $student = Student::findOrFail($submission->student_id);
        abort_unless(auth()->user()->can('view', $student->delegation_id), 403);
        if (! $disk->exists($submission->file)) {
            return abort(404, 'File not found.');
        }
        $section = Section::findOrFail($submission->section_id);

        $filename = DownloadName::make([$student->serialNo, $section->title], 'pdf', 'submission-'.$submission->id);

        return response()->download($disk->path($submission->file), $filename, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy($id)
    {
        // Find the submission by ID
        $submission = Submission::findOrFail($id);

        // Delete the file from storage
        if (Storage::disk($submission->disk)->exists($submission->file)) {
            Storage::disk($submission->disk)->delete($submission->file);
        }

        // Delete the submission record from the database
        $submission->delete();

        // Redirect back with a success message
        return redirect()->route('submissions.index')->with('success', __('common.submission_deleted_successfully'));
    }

    /** Grade (examiners, leaders) or manage-exam (host, admin) on the student's own delegation. */
    private function mayUploadFor($user, Student $student): bool
    {
        return $student->delegation_id !== null
            && ($user->hasPermissionIn('grade', $student->delegation_id) || $user->hasPermissionIn('manage-exam', $student->delegation_id));
    }

    /** @return int[] delegations the user holds `view` on (a global grant is handled by the caller) */
    private function viewableDelegationIds($user): array
    {
        return collect($user->permissionMap())
            ->filter(fn ($perms, $id) => $id !== 0 && isset($perms['view']))
            ->keys()->map(fn ($id) => (int) $id)->all();
    }
}
