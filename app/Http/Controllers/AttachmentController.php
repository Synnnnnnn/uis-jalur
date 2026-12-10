<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Evidence files live on the private disk; they are only served through here, to people who
 * may open the evaluation they belong to (the PYD, its PP1/PP2 once submitted, admins).
 */
class AttachmentController extends Controller
{
    public function __invoke(Attachment $attachment): StreamedResponse
    {
        Gate::authorize('view-evaluation', $attachment->record->evaluation);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name);
    }
}
