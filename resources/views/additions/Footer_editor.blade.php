<x-app-layout>
    <x-slot name="footer">
        <h2 class="text-gray-800 dark:text-gray-200 font-semibold text-xl text-gray-800 leading-tight">
            {{ __('common.editor') }}
        </h2>
    </x-slot>

    <script src="https://cdn.ckeditor.com/ckeditor5/41.2.0/classic/ckeditor.js"></script>



    <div class="flex flex-wrap">
        <!-- Split layout -->
        <div class="w-full md:w-3/4 p-4">

            <h3 class="text-lg font-semibold mb-4 text-gray-800 dark:text-gray-200">{{ __('common.footer') }}</h3>
            <!-- Text editor -->
            <form action="{{ route('footer.save-footer') }}" method="POST">
                @csrf
                <textarea name="footer" id="editor">{{ \App\Support\RichText::clean($footer->content ?? '') }}</textarea>
                @error('footer')<p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                <button type="submit"
                    class= "btn btn-primary font-bold py-2 px-4 rounded-full focus:outline-none focus:shadow-outline">{{ __('common.save_footer') }}</button>
            </form><br>

            <form action="{{ route('footer.upload-image') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <label class="block mb-2 font-semibold text-gray-800 dark:text-gray-200">{{ __('common.upload_footer_image_logo') }}</label>
                <input type="file" name="image" accept="image/*"
                    class="border rounded p-2 @error('image') border-red-500 @enderror @if(! $errors->has('image')) mb-4 @endif">
                @error('image')<p class="mb-4 mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror

                <x-button variant="primary" type="submit">
                    {{ __('common.upload_image') }}
                </x-button>
            </form>

            @if ($footer && $footer->image_path)
                <div class="mt-4">
                    <label class="font-semibold text-gray-800 dark:text-gray-200">{{ __('common.current_image') }}</label><br>
                    <img src="{{ asset('storage/' . $footer->image_path) }}" alt="{{ __('pdf.footer_image_alt') }}" class="mt-2 w-32 h-auto rounded border">
                </div>
            @endif


            <form method="POST" action="{{ route('footer.generate-pdf') }}" class="inline"
                data-confirm="{{ __('common.confirm_footer_preview') }}">
                @csrf
                <button type="submit" class="btn btn-secondary text-white">{{ __('common.generate_pdf') }}</button>
            </form>


            <script nonce="{{ Vite::cspNonce() }}">
                ClassicEditor
                    .create(document.querySelector('#editor'), {
                        toolbar: ['bold', 'italic', 'link', 'bulletedList', 'numberedList', 'imageUpload'],
                        ckfinder: {
                            uploadUrl: '{{ route('ckeditor.upload') }}?_token={{ csrf_token() }}', // Laravel route to handle uploads
                        }
                    })
                    .catch(error => {
                        console.error(error);
                    });
            </script>
        </div>

        <div class="w-full md:w-3/4 p-4">
            @if (!empty($footer->pdf_path))
                <h3 class="text-lg font-semibold mb-4 text-gray-800 dark:text-gray-200">{{ __('common.footer_preview') }}</h3>

                <!-- PDF Preview -->
                <iframe src="{{ asset($footer->pdf_path) }}" width="100%" height="600px" frameborder="0"></iframe>
            @else
                <p class="text-gray-800 dark:text-gray-200">{{ __('common.no_footer_pdf_available_yet') }}</p>
            @endif
        </div>

</x-app-layout>
