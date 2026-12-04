<?php

namespace App\Http\Controllers;

use App\Ai\AnswerReading\SheetRejected;
use App\Models\MarkModeration;
use App\Models\Section;
use App\Models\Student;
use App\Models\Submission;
use App\Support\DownloadName;
use App\Support\SheetBuilder;
use App\Support\Uploads\MalwareScanner;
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
            ->whereHas('student', fn ($q) => $user->can('view-sheets') ? $q : $q->whereIn('delegation_id', $this->viewableDelegationIds($user)))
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
    public function store(Request $request, SheetBuilder $builder, MalwareScanner $scanner)
    {
        $maxKb = (int) config('submissions.max_file_kb');
        $maxPages = (int) config('submissions.max_pages');
        $data = $request->validate([
            'student_id' => 'required|integer|exists:students,id',
            'section_id' => 'required|integer|exists:sections,id',
            'file' => "required_without:files|file|max:$maxKb",
            'files' => "required_without:file|array|min:1|max:$maxPages",
            'files.*' => "file|max:$maxKb",
        ]);

        $student = Student::findOrFail($data['student_id']);
        $user = $request->user();
        abort_unless($this->mayUploadFor($user, $student), 403);
        // The sheet goes into a section of the student's own delegation: an official one or its own private one.
        abort_unless(Section::whereKey($data['section_id'])->forDelegation($student->delegation_id)->exists(), 403);

        $uploads = $request->file('files') ?: [$request->file('file')];
        $total = array_sum(array_map(fn ($f) => $f->getSize(), $uploads));
        if ($total > (int) config('submissions.max_total_kb') * 1024) {
            return back()->withErrors(['files' => __('submissions.files_too_large', ['mb' => round(config('submissions.max_total_kb') / 1024)])])->withInput();
        }

        try {
            $sheet = $builder->build(array_map(fn ($f) => file_get_contents($f->getRealPath()), $uploads));
            $scanner->check($sheet['bytes'], $student->delegation_id, ['student_id' => $student->id, 'section_id' => (int) $data['section_id']]);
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
        abort_if($locked, 403, __('submissions.marks_locked_no_upload'));

        return redirect()->route('submissions.index')->with('success', __('common.answer_sheet_uploaded'));
    }

    public function download($id)
    {
        $submission = Submission::findOrFail($id);
        $disk = Storage::disk($submission->disk);

        $student = Student::findOrFail($submission->student_id);
        abort_unless(auth()->user()->can('view-sheets', $student->delegation_id), 403);
        if (! $disk->exists($submission->file) || ! is_file($disk->path($submission->file))) {
            abort(404, __('common.file_not_found'));
        }
        $section = Section::findOrFail($submission->section_id);

        $parts = [$student->serialNo, $section->title];
        if (! $submission->isCurrent()) {
            $parts[] = 'v'.$this->versionNumber($submission);
        }
        $filename = DownloadName::make($parts, 'pdf', 'submission-'.$submission->id);

        return response()->download($disk->path($submission->file), $filename, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Every upload of one student's sheet for one section, newest first; same view permission as the download. */
    public function versions($id)
    {
        $anchor = Submission::findOrFail($id);
        $student = Student::findOrFail($anchor->student_id);
        abort_unless(auth()->user()->can('view-sheets', $student->delegation_id), 403);

        $versions = Submission::with('uploader')
            ->where('student_id', $anchor->student_id)->where('section_id', $anchor->section_id)
            ->orderBy('id')->get()
            ->each(function (Submission $v, int $i) {
                $disk = Storage::disk($v->disk);
                $v->setAttribute('version', $i + 1);
                $v->setAttribute('size', $disk->exists($v->file) ? $disk->size($v->file) : null);
            })
            ->reverse()->values();

        return view('submissions.versions', ['student' => $student, 'section' => Section::findOrFail($anchor->section_id), 'versions' => $versions, 'newestId' => $versions->first()->id]);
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

    private function versionNumber(Submission $submission): int
    {
        return Submission::where('student_id', $submission->student_id)->where('section_id', $submission->section_id)->where('id', '<=', $submission->id)->count();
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
            ->filter(fn ($perms, $id) => $id !== 0 && $user->can('view-sheets', (int) $id))
            ->keys()->map(fn ($id) => (int) $id)->all();
    }
}
