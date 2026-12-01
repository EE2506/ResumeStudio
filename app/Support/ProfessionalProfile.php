<?php

namespace App\Support;

use App\Models\Document;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProfessionalProfile
{
    /** @return array{revision: int, sections: array<string, mixed>} */
    public static function forOwner(string $owner): array
    {
        $profile = DB::table('professional_profiles')->where('user_id', $owner)->first();
        $sections = $profile === null ? [] : array_intersect_key(Document::decryptRevision($profile->content), CvSections::groups());
        if (is_array($sections['basics']['data'] ?? null)) {
            $sections['basics']['data'] = Document::contactDetails($sections['basics']['data']);
        }

        return [
            'revision' => (int) ($profile->revision ?? 0),
            'sections' => $sections,
        ];
    }

    /** @param list<string> $keys */
    public static function fromDocument(Document $document, array $keys, int $revision): void
    {
        $profile = self::forOwner($document->user_id);
        if ($profile['revision'] !== $revision) {
            throw ValidationException::withMessages(['profile_revision' => 'The master profile changed. Reload before replacing profile sections.']);
        }

        $content = $document->content ?? [];
        $cv = $content['cv'] ?? [];
        $sections = $profile['sections'];
        foreach ($keys as $key) {
            $data = $content[$key] ?? $cv[$key] ?? [];
            $hidden = CvSections::isHidden($cv, $key);
            if ($key === 'profile') {
                $data = ['summary' => $content['summary'] ?? ''] + ($cv['profile'] ?? []);
                $hidden = Document::summaryIsHidden($document->type, $content);
            }
            $sections[$key] = ['data' => $data, 'hidden' => $hidden];
        }

        DB::table('professional_profiles')->updateOrInsert(['user_id' => $document->user_id], [
            'revision' => $revision + 1,
            'content' => Document::encryptRevision($sections),
            'updated_at' => now(),
        ]);
    }
}
