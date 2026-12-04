<?php

namespace App\Http\Controllers;

use App\Models\Delegation;
use App\Models\Student;
use App\Support\Students\StudentAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    public function index(Request $request)
    {
        $scope = StudentAccess::listDelegationIds($request->user());
        $filter = $request->integer('delegation') ?: null;
        $delegations = $scope === null ? Delegation::orderBy('name')->get(['id', 'name']) : collect();
        $students = Student::with('delegation')
            ->when($scope !== null, fn ($q) => $q->whereIn('delegation_id', $scope))
            ->when($scope === null && $filter, fn ($q) => $q->where('delegation_id', $filter))
            ->orderBy('delegation_id')
            ->orderBy('serialNo')
            ->get();
        $visible = StudentAccess::visibleDelegationIds($request->user());
        $manageable = StudentAccess::manageableDelegationIds($request->user());

        return view('students.index', compact('students', 'visible', 'manageable', 'delegations', 'filter'));
    }

    public function create(Request $request)
    {
        $delegations = StudentAccess::delegationsFor($request->user());
        abort_if($delegations->isEmpty() && StudentAccess::manageableDelegationIds($request->user()) !== null, 403);

        return view('students.create', compact('delegations'));
    }

    public function show(Request $request, Student $student)
    {
        abort_unless(StudentAccess::canSee($request->user(), $student), 404);
        $student->load('delegation');
        $canEdit = StudentAccess::canManage($request->user(), (int) $student->delegation_id);

        return view('students.show', compact('student', 'canEdit'));
    }

    public function edit(Request $request, Student $student)
    {
        abort_unless(StudentAccess::canManage($request->user(), (int) $student->delegation_id), 403);

        return view('students.edit', ['student' => $student, 'delegations' => collect([$student->delegation])]);
    }

    public function update(Request $request, Student $student)
    {
        abort_unless(StudentAccess::canManage($request->user(), (int) $student->delegation_id), 403);
        $student->update($this->profile($request));

        return redirect()->route('students.show', $student)->with('success', __('students.student_updated_successfully'));
    }

    private function profile(Request $request, ?Delegation $delegation = null): array
    {
        $request->merge(['country' => strtoupper(trim((string) $request->input('country')))]);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'age' => 'nullable|integer|min:10|max:25',
            'school' => 'nullable|string|max:120',
            'country' => ['nullable', 'string', 'size:3', Rule::in((array) config('olym.provision.iso_countries'))],
        ]);
        $delegation ??= Delegation::find($request->route('student')?->delegation_id);
        $data['country'] = $data['country'] ?: $delegation?->country_code;
        $data['school'] = $data['school'] ?? null;

        return $data;
    }

    public function store(Request $request)
    {
        // Validate the request data
        $validatedData = $request->validate([
            'delegation_id' => 'required|integer|exists:delegations,id', // Ensure delegation_id exists in the delegations table
        ]);

        // Fetch the delegation
        $delegation = Delegation::findOrFail($validatedData['delegation_id']);
        abort_unless(StudentAccess::canManage($request->user(), (int) $delegation->id), 403);
        $profile = $this->profile($request, $delegation);

        // Generate the serial number prefix from the delegation tag
        // A numbered delegation (USA-10, USA-11) shares its tag with the others, so its code keeps serials unique.
        $serialNoPrefix = $delegation->number ? $delegation->code.'-' : $delegation->tag;

        // Find the highest existing serial number for this delegation
        $lastSerialNo = Student::where('delegation_id', $delegation->id)
            ->orderBy('serialNo', 'desc')
            ->value('serialNo');

        if ($lastSerialNo) {
            // Extract the numeric part from the last serial number
            $lastNumber = intval(substr($lastSerialNo, strlen($serialNoPrefix)));
            $nextNumber = $lastNumber + 1;
        } else {
            // Start from 1 if no existing serial numbers
            $nextNumber = 1;
        }

        // Format the next serial number with leading zeros
        $serialNo = sprintf('%s%03d', $serialNoPrefix, $nextNumber);

        // Create the new student
        Student::create($profile + [
            'serialNo' => $serialNo,
            'delegation_id' => $validatedData['delegation_id'],
        ]);

        // Redirect with success message
        return redirect()->route('students.index')
            ->with('success', __('students.student_created_successfully'));
    }

    public function destroy(Student $student)
    {
        // Delete the student
        $student->delete();

        // Redirect with success message
        return redirect()->route('students.index')->with('success', __('students.student_deleted_successfully'));
    }
}
