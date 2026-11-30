<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;

/**
 * @property string $id
 * @property string $user_id
 * @property string $title
 * @property array<string, mixed>|null $content
 * @property int $revision
 * @property int $schema_version
 */
#[Fillable(['title'])]
class Document extends Model
{
    use HasUuids;

    public const int NORMAL_LIMIT = 5;

    public const int EXPERIENCE_LIMIT = 20;

    public const int SKILL_LIMIT = 40;

    public const int SKILL_LENGTH = 80;

    public const int SKILL_TEXT_LIMIT = self::SKILL_LIMIT * (self::SKILL_LENGTH + 2);

    public const int CUSTOM_SECTION_LIMIT = 10;

    public const string DEFAULT_TEMPLATE = 'ats-section-lines';

    public const array TEMPLATES = [
        self::DEFAULT_TEMPLATE => 'ATS Section Lines',
        'modern-two-column' => 'Modern Two-Column',
        'editorial-serif' => 'Editorial Serif',
        'portfolio-grid' => 'Portfolio Grid',
    ];

    public const array EMPTY_BASICS = ['name' => '', 'email' => '', 'phone' => '', 'location' => '', 'website' => ''];

    public const array SHARE_CONTACT_FIELDS = ['email', 'phone', 'location', 'website'];

    /** @return list<string> */
    public static function skillLines(?string $text): array
    {
        $lines = preg_split('/\R/u', $text ?? '') ?: [];

        return array_values(array_filter(array_map('trim', $lines), static fn (string $line): bool => $line !== ''));
    }

    /** @return Attribute<string, string> */
    protected function title(): Attribute
    {
        $encrypter = self::fieldEncrypter();

        return Attribute::make(
            get: fn (string $title): string => $encrypter->decryptString($title),
            set: fn (string $title): string => $encrypter->encryptString($title),
        );
    }

    /** @return Attribute<array<string, mixed>|null, array<string, mixed>> */
    protected function content(): Attribute
    {
        return Attribute::make(
            get: fn (?string $content): ?array => $content === null
                ? null
                : self::decryptRevision($content),
            set: fn (array $content): string => self::encryptRevision($content),
        );
    }

    /** @param array<string, mixed> $content */
    public static function encryptRevision(array $content): string
    {
        return self::fieldEncrypter()->encryptString(json_encode($content, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    public static function decryptRevision(string $content): array
    {
        return json_decode(self::fieldEncrypter()->decryptString($content), true, flags: JSON_THROW_ON_ERROR);
    }

    private static function fieldEncrypter(): Encrypter
    {
        $appEncrypter = app(Encrypter::class);

        return (new Encrypter($appEncrypter->getKey(), 'aes-256-gcm'))
            ->previousKeys($appEncrypter->getPreviousKeys());
    }
}
