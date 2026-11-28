<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('common.submissions') }}
        </h2>
    </x-slot>

    <!-- Table -->
    <div class="overflow-x-auto px-4 py-4 sm:px-6 lg:px-8"><table class="table" style="background-color: white; color: black; width: 100%; border-collapse: collapse;">
        <thead>
            <tr>
                <th style="background-color: #f8f9fa; color: black; padding: 8px; border: 1px solid #dee2e6;">{{ __('common.exam') }}</th>
                <th style="background-color: #f8f9fa; color: black; padding: 8px; border: 1px solid #dee2e6;">{{ __('common.delegation') }}</th>
                <th style="background-color: #f8f9fa; color: black; padding: 8px; border: 1px solid #dee2e6;">{{ __('common.serial_number') }}</th>
                <th style="background-color: #f8f9fa; color: black; padding: 8px; border: 1px solid #dee2e6;">{{ __('common.uploaded') }}</th>
                <th style="background-color: #f8f9fa; color: black; padding: 8px; border: 1px solid #dee2e6;">{{ __('common.by') }}</th>
                <th style="background-color: #f8f9fa; color: black; padding: 8px; border: 1px solid #dee2e6;">{{ __('common.actions') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($submissions as $submission)
                <tr style="background-color: white; color: black; border: 1px solid #dee2e6;">
                    <td style="padding: 8px;">{{ $submission->section->title }}</td>
                    <td style="padding: 8px;">{{ $submission->student->delegation->name }}</td>
                    <td style="padding: 8px;">{{ $submission->student->serialNo }}</td>
                    <td style="padding: 8px;">{{ $submission->created_at->format('Y-m-d H:i') }}@unless ($submission->isCurrent()) <span class="text-xs text-gray-500">{{ __('common.replaced') }}</span>@endunless</td>
                    <td style="padding: 8px;">{{ $submission->uploader?->name ?? '-' }}</td>
                    <td style="padding: 8px;">
                        <a href="{{ route('submissions.download', $submission->id) }}" class="btn btn-primary">{{ __('common.download_pdf') }}</a> <x-help key="submissions.download" />
                        @can('manage-exam')
                        <form action="{{ route('submissions.destroy', $submission->id) }}" method="POST" style="display:inline;">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger">{{ __('common.delete') }}</button> <x-help key="submissions.delete" />
                        </form>
                        @endcan
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table></div>


    <!-- Upload PDF button -->
    <div class="mt-4 text-gray-800 dark:text-gray-200">
        <a href="{{ route('submissions.upload') }}" class="btn btn-success">{{ __('common.upload_exam_paper') }}</a> <x-help key="submissions.upload" />
    </div>
</x-app-layout>
