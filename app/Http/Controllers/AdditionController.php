<?php

namespace App\Http\Controllers;

use App\Models\Addition;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class AdditionController extends Controller
{
    public function editHeader()
    {
        $header = Addition::where('type', 'header')->first();

        return view('additions.Header_editor', compact('header'));
    }

    public function saveHeader(Request $request)
    {
        $request->validate([
            'header' => 'required|string',
        ]);

        // Update or create the header row
        Addition::updateOrCreate(
            ['type' => 'header'],          // condition
            ['content' => $request->header]// updated values
        );

        return redirect()->back()->with('success', __('common.header_saved_successfully'));
    }

    public function uploadHeaderImage(Request $request)
    {
        $request->validate([
            'image' => 'required|image|max:2048', // max 2MB
        ]);

        $path = $request->file('image')->store('headers', 'public');

        // Update the header image_path only
        Addition::updateOrCreate(
            ['type' => 'header'],
            ['image_path' => $path]
        );

        return redirect()->back()->with('success', __('common.header_image_uploaded_successfully'));
    }

    public function generateHeaderPDF()
    {
        // Fetch the header from the database
        $header = Addition::where('type', 'header')->first();

        // Check if the header exists
        if (! $header) {
            return redirect()->back()->with('error', __('common.header_content_not_found'));
        }

        // Prepare the data for the PDF
        $data = ['header' => $header, 'title' => __('pdf.header_preview')];

        // Generate the PDF
        $pdf = Pdf::loadView('pdf_layouts.pdf_header_preview', $data);

        // Define the file path in the public directory
        $pdfPath = 'pdfs/additions/header.pdf';

        // Create the directory if it doesn't exist
        $pdfDirectory = public_path('pdfs/additions');
        if (! is_dir($pdfDirectory)) {
            mkdir($pdfDirectory, 0777, true); // Create the directory if it doesn't exist
        }

        // Save the PDF to the public directory
        $pdf->save(public_path($pdfPath));

        // Store the PDF path in the database
        $header->pdf_path = $pdfPath;
        $header->save();

        // Redirect back with a success message
        return redirect()->back()->with('success', __('common.pdf_generated_and_saved_successfully'));
    }

    public function editfooter()
    {
        $footer = Addition::where('type', 'footer')->first();

        return view('additions.Footer_editor', compact('footer'));
    }

    public function savefooter(Request $request)
    {
        $request->validate([
            'footer' => 'required|string',
        ]);

        // Update or create the footer row
        Addition::updateOrCreate(
            ['type' => 'footer'],          // condition
            ['content' => $request->footer]// updated values
        );

        return redirect()->back()->with('success', __('common.footer_saved_successfully'));
    }

    public function uploadfooterImage(Request $request)
    {
        $request->validate([
            'image' => 'required|image|max:2048', // max 2MB
        ]);

        $path = $request->file('image')->store('footers', 'public');

        // Update the footer image_path only
        Addition::updateOrCreate(
            ['type' => 'footer'],
            ['image_path' => $path]
        );

        return redirect()->back()->with('success', __('common.footer_image_uploaded_successfully'));
    }

    public function generatefooterPDF()
    {
        // Fetch the footer from the database
        $footer = Addition::where('type', 'footer')->first();

        // Check if the footer exists
        if (! $footer) {
            return redirect()->back()->with('error', __('common.footer_content_not_found'));
        }

        // Prepare the data for the PDF
        $data = ['footer' => $footer, 'title' => __('pdf.footer_preview')];

        // Generate the PDF
        $pdf = Pdf::loadView('pdf_layouts.pdf_footer_preview', $data);

        // Define the file path in the public directory
        $pdfPath = 'pdfs/additions/footer.pdf';

        // Create the directory if it doesn't exist
        $pdfDirectory = public_path('pdfs/additions');
        if (! is_dir($pdfDirectory)) {
            mkdir($pdfDirectory, 0777, true); // Create the directory if it doesn't exist
        }

        // Save the PDF to the public directory
        $pdf->save(public_path($pdfPath));

        // Store the PDF path in the database
        $footer->pdf_path = $pdfPath;
        $footer->save();

        // Redirect back with a success message
        return redirect()->back()->with('success', __('common.pdf_generated_and_saved_successfully'));
    }
}
