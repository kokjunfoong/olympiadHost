<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Submissions
        </h2>
    </x-slot>

    <!-- Table -->
    <div class="overflow-x-auto px-4 py-4 sm:px-6 lg:px-8"><table class="table" style="background-color: white; color: black; width: 100%; border-collapse: collapse;">
        <thead>
            <tr>
                <th style="background-color: #f8f9fa; color: black; padding: 8px; border: 1px solid #dee2e6;">Exam</th>
                <th style="background-color: #f8f9fa; color: black; padding: 8px; border: 1px solid #dee2e6;">Delegation</th>
                <th style="background-color: #f8f9fa; color: black; padding: 8px; border: 1px solid #dee2e6;">Serial Number</th>
                <th style="background-color: #f8f9fa; color: black; padding: 8px; border: 1px solid #dee2e6;">Uploaded</th>
                <th style="background-color: #f8f9fa; color: black; padding: 8px; border: 1px solid #dee2e6;">By</th>
                <th style="background-color: #f8f9fa; color: black; padding: 8px; border: 1px solid #dee2e6;">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($submissions as $submission)
                <tr style="background-color: white; color: black; border: 1px solid #dee2e6;">
                    <td style="padding: 8px;">{{ $submission->section->title }}</td>
                    <td style="padding: 8px;">{{ $submission->student->delegation->name }}</td>
                    <td style="padding: 8px;">{{ $submission->student->serialNo }}</td>
                    <td style="padding: 8px;">{{ $submission->created_at->format('Y-m-d H:i') }}@unless ($submission->isCurrent()) <span class="text-xs text-gray-500">(replaced)</span>@endunless</td>
                    <td style="padding: 8px;">{{ $submission->uploader?->name ?? '-' }}</td>
                    <td style="padding: 8px;">
                        <a href="{{ route('submissions.download', $submission->id) }}" class="btn btn-primary">Download PDF</a> <x-help key="submissions.download" />
                        @can('manage-exam')
                        <form action="{{ route('submissions.destroy', $submission->id) }}" method="POST" style="display:inline;">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger">Delete</button> <x-help key="submissions.delete" />
                        </form>
                        @endcan
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table></div>


    <!-- Upload PDF button -->
    <div class="mt-4 text-gray-800 dark:text-gray-200">
        <a href="{{ route('submissions.upload') }}" class="btn btn-success">Upload Exam Paper</a> <x-help key="submissions.upload" />
    </div>
</x-app-layout>
