<?php

namespace App\Support;

use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountPrivacy
{
    public static function export(User $user): StreamedResponse
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $user->id, 'event' => 'account.export_requested', 'target_type' => 'user',
            'target_id' => $user->id, 'created_at' => now(),
        ]);

        return response()->streamDownload(function () use ($user): void {
            $header = [
                'format_version' => 1,
                'exported_at' => now()->toISOString(),
                'account' => $user->only(['id', 'name', 'email', 'role', 'created_at', 'updated_at', 'email_verified_at']),
                'membership' => DB::table('user_memberships')->where('user_id', $user->id)
                    ->first(['plan', 'assigned_at', 'expires_at']),
                'professional_profile' => ProfessionalProfile::forOwner($user->id),
                'policy_acceptances' => DB::table('policy_acceptances')
                    ->join('legal_versions', 'legal_versions.id', '=', 'policy_acceptances.legal_version_id')
                    ->where('policy_acceptances.user_id', $user->id)
                    ->orderBy('policy_acceptances.id')
                    ->get(['document_slug', 'version', 'body_hash', 'type', 'channel', 'recorded_at']),
            ];

            echo substr(self::json($header), 0, -1), ',"documents":[';
            $separator = '';
            foreach (Document::withTrashed()->where('user_id', $user->id)->lazyById(100) as $document) {
                if (AccountDeletionLedger::documentDeleted($document->id)) {
                    continue;
                }
                echo $separator;
                self::streamDocument($document);
                $separator = ',';
            }
            echo ']}';
        }, 'resume-studio-account.json', [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private static function streamDocument(Document $document): void
    {
        $details = $document->only([
            'id', 'title', 'type', 'cv_variant', 'revision', 'schema_version',
            'created_at', 'updated_at', 'archived_at', 'deleted_at', 'content',
        ]);
        $share = DB::table('document_shares')->where('document_id', $document->id)
            ->first(['token_hash', 'snapshot', 'revision', 'allow_pdf', 'contact_fields', 'published_at']);
        if ($share !== null && AccountDeletionLedger::shareRevoked($share->token_hash)) {
            $share = null;
        }
        if ($share !== null) {
            unset($share->token_hash);
            $share->snapshot = Document::decryptRevision($share->snapshot);
            $share->contact_fields = json_decode($share->contact_fields, true, flags: JSON_THROW_ON_ERROR);
            $share->allow_pdf = (bool) $share->allow_pdf;
        }
        $details['published_snapshot'] = $share;

        echo substr(self::json($details), 0, -1), ',"versions":[';
        $separator = '';
        foreach (DB::table('document_versions')->where('document_id', $document->id)
            ->select(['id', 'revision', 'schema_version', 'content', 'saved_at'])->lazyById(100) as $version) {
            unset($version->id);
            $version->content = Document::decryptRevision($version->content);
            echo $separator, self::json($version);
            $separator = ',';
        }
        echo ']}';
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
    }

    public static function delete(User $user, #[SensitiveParameter] string $password): void
    {
        DB::transaction(function () use ($user, $password): void {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($account->role === 'member' && $account->hasVerifiedEmail() && $account->suspended_at === null, 403);
            if (! Hash::check($password, $account->password)) {
                throw ValidationException::withMessages(['password' => 'The password is incorrect.']);
            }

            AccountDeletionLedger::record($account->id);
            self::purge($account);
        }, attempts: 3);
    }

    public static function reconcile(string $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $user = User::query()->lockForUpdate()->find($id);
            if ($user === null) {
                return false;
            }

            abort_unless($user->role === 'member', 409, 'An owner record requires manual reconciliation.');
            self::purge($user);

            return true;
        }, attempts: 3);
    }

    private static function purge(User $user): void
    {
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        DB::table('audit_logs')
            ->where('actor_id', $user->id)
            ->orWhere(fn ($query) => $query->where('target_type', 'user')->where('target_id', $user->id))
            ->orWhere(fn ($query) => $query->where('target_type', 'document')->whereIn(
                'target_id', Document::withTrashed()->where('user_id', $user->id)->select('id'),
            ))
            ->delete();

        // Foreign keys remove membership, sessions, passkeys, verification, policy records, profile, and all document children.
        $user->delete();
        DB::table('audit_logs')->insert([
            'actor_id' => null, 'event' => 'account.deleted', 'target_type' => 'user',
            'target_id' => $user->id, 'created_at' => now(),
        ]);
    }
}
