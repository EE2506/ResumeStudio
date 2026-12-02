<?php

namespace App\Support;

use App\Models\Document;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DocumentPrivacy
{
    public static function revokeShare(string $documentId): bool
    {
        $share = DB::table('document_shares')->where('document_id', $documentId);
        $hash = $share->value('token_hash');
        if (! is_string($hash)) {
            return false;
        }

        if (AccountDeletionLedger::enabled()) {
            AccountDeletionLedger::recordShare($hash);
        }

        return $share->delete() > 0;
    }

    public static function purge(string $id): void
    {
        DB::transaction(function () use ($id): void {
            $document = Document::withTrashed()->lockForUpdate()->find($id);
            if ($document === null || $document->deleted_at === null
                || $document->deleted_at->addDays(Document::RECOVERY_DAYS)->isFuture()) {
                throw new RuntimeException('Only expired drafts in Trash can be permanently removed.');
            }

            AccountDeletionLedger::recordDocument($document->id);
            self::remove($document);
        }, attempts: 3);
    }

    public static function reconcile(string $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $document = Document::withTrashed()->lockForUpdate()->find($id);
            if ($document === null) {
                return false;
            }

            self::remove($document);

            return true;
        }, attempts: 3);
    }

    private static function remove(Document $document): void
    {
        DB::table('audit_logs')->where('target_type', 'document')->where('target_id', $document->id)->delete();
        $document->forceDelete();
        DB::table('audit_logs')->insert([
            'actor_id' => null, 'event' => 'document.permanently_deleted', 'target_type' => 'document',
            'target_id' => $document->id, 'created_at' => now(),
        ]);
    }
}
