<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Support\AccountDeletionLedger;
use App\Support\ResumePdf;
use App\Support\WorkspaceAvailability;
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
        $content = Document::decryptRevision($share['snapshot']);
        $view = $renderer->view($content);
        $name = ($content['type'] ?? null) === 'cv' ? 'cv' : 'resume';

        return response($renderer->renderView($view, $paper), 200, self::HEADERS + [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'.pdf"',
        ]);
    }

    /** @return array{snapshot: string, allow_pdf: bool} */
    private function findShare(string $token): array
    {
        abort_unless(WorkspaceAvailability::enabled(), 404);
        $hash = hash('sha256', $token);
        abort_if(AccountDeletionLedger::shareRevoked($hash), 404);
        $share = DB::table('document_shares')
            ->join('documents', 'documents.id', '=', 'document_shares.document_id')
            ->join('users', 'users.id', '=', 'documents.user_id')
            ->whereNull('users.suspended_at')
            ->whereNull('documents.deleted_at')
            ->where('token_hash', $hash)->first(['snapshot', 'allow_pdf', 'document_id', 'documents.user_id']);
        abort_if($share === null || AccountDeletionLedger::contains($share->user_id)
            || AccountDeletionLedger::documentDeleted($share->document_id), 404);

        return ['snapshot' => $share->snapshot, 'allow_pdf' => (bool) $share->allow_pdf];
    }
}
