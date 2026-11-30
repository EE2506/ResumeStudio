<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Support\ResumePdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class DocumentShareController extends Controller
{
    private const array HEADERS = [
        'Cache-Control' => 'private, no-store',
        'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        'Referrer-Policy' => 'no-referrer',
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
    ];

    public function show(string $token, ResumePdf $renderer): Response
    {
        $share = $this->findShare($token);

        return response($renderer->view(Document::decryptRevision($share['snapshot']))->with([
            'publicView' => true,
            'downloadUrl' => $share['allow_pdf'] ? route('shares.pdf', ['token' => $token, 'paper' => 'a4'], absolute: false) : null,
        ])->render(), 200, self::HEADERS);
    }

    public function pdf(string $token, string $paper, ResumePdf $renderer): Response
    {
        $share = $this->findShare($token);
        abort_unless($share['allow_pdf'], 404);
        $view = $renderer->view(Document::decryptRevision($share['snapshot']));

        return response($renderer->renderView($view, $paper), 200, self::HEADERS + [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="resume.pdf"',
        ]);
    }

    /** @return array{snapshot: string, allow_pdf: bool} */
    private function findShare(string $token): array
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        $share = DB::table('document_shares')->where('token_hash', hash('sha256', $token))->first(['snapshot', 'allow_pdf']);
        abort_if($share === null, 404);

        return ['snapshot' => $share->snapshot, 'allow_pdf' => (bool) $share->allow_pdf];
    }
}
