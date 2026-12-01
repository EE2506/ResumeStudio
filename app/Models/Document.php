<?php

namespace App\Models;

use App\Support\CvSections;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Encryption\Encrypter;

/**
 * @property string $id
 * @property string $user_id
 * @property string $title
 * @property string $type
 * @property string|null $cv_variant
 * @property array<string, mixed>|null $content
 * @property int $revision
 * @property int $schema_version
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $deleted_at
 */
#[Fillable(['title', 'type', 'cv_variant'])]
class Document extends Model
{
    use HasUuids, SoftDeletes;

    public const int NORMAL_LIMIT = 5;

    public const int RECOVERY_DAYS = 30;

    public const array TYPES = ['resume', 'cv'];

    public const string DEFAULT_CV_VARIANT = 'professional';

    public const array CV_VARIANTS = [self::DEFAULT_CV_VARIANT, 'academic'];

    protected function casts(): array
    {
        return ['archived_at' => 'immutable_datetime', 'deleted_at' => 'immutable_datetime'];
    }

    public const int EXPERIENCE_LIMIT = 20;

    public const int COMPANY_ADDRESS_LENGTH = 255;

    public const int SKILL_LIMIT = 40;

    public const int SKILL_LENGTH = 80;

    public const int SKILL_TEXT_LIMIT = self::SKILL_LIMIT * (self::SKILL_LENGTH + 2);

    public const int WEBSITE_LIMIT = 10;

    public const int WEBSITE_LENGTH = 255;

    public const int WEBSITE_LABEL_LENGTH = 80;

    public const int CUSTOM_SECTION_LIMIT = 10;

    public const string DEFAULT_TEMPLATE = 'ats-section-lines';

    public const array TEMPLATES = [
        self::DEFAULT_TEMPLATE => 'ATS Section Lines',
        'modern-two-column' => 'Modern Two-Column',
        'editorial-serif' => 'Editorial Serif',
        'portfolio-grid' => 'Portfolio Grid',
    ];

    public const array CV_TEMPLATES = [
        'professional-cv' => 'Professional CV',
        'academic-cv' => 'Academic CV',
    ];

    /** @return array<string, string> */
    public static function templatesFor(string $type): array
    {
        return $type === 'cv' ? self::CV_TEMPLATES + self::TEMPLATES : self::TEMPLATES;
    }

    public static function resolveTemplate(string $type, ?string $variant, ?string $template): string
    {
        if ($template !== null && isset(self::templatesFor($type)[$template])) {
            return $template;
        }

        return $type === 'cv' ? ($variant === 'academic' ? 'academic-cv' : 'professional-cv') : self::DEFAULT_TEMPLATE;
    }

    public const array EMPTY_BASICS = ['name' => '', 'email' => '', 'phone' => '', 'location' => '', 'websites' => [], 'website_labels' => []];

    public const array SHARE_CONTACT_FIELDS = ['email', 'phone', 'location', 'website'];

    /**
     * @param  array<string, mixed>  $basics
     * @return array{name: string, email: string, phone: string, location: string, websites: list<string>, website_labels: list<string>}
     */
    public static function contactDetails(array $basics): array
    {
        // Old drafts, snapshots, and profiles have one scalar link.
        $websites = $basics['websites'] ?? [$basics['website'] ?? ''];
        $labels = is_array($basics['website_labels'] ?? null) ? $basics['website_labels'] : [];
        $links = [];
        $names = [];
        foreach (is_array($websites) ? $websites : [] as $index => $website) {
            if (is_string($website) && trim($website) !== '' && ! in_array(trim($website), $links, true)) {
                $links[] = trim($website);
                $names[] = is_string($labels[$index] ?? null) ? trim($labels[$index]) : '';
            }
        }

        return [
            'name' => (string) ($basics['name'] ?? ''),
            'email' => (string) ($basics['email'] ?? ''),
            'phone' => (string) ($basics['phone'] ?? ''),
            'location' => (string) ($basics['location'] ?? ''),
            'websites' => $links,
            'website_labels' => $names,
        ];
    }

    public function resolvedCvVariant(): ?string
    {
        return $this->type === 'cv' ? ($this->cv_variant ?? self::DEFAULT_CV_VARIANT) : null;
    }

    /** @param array<string, mixed> $content */
    public static function summaryIsHidden(string $type, array $content): bool
    {
        $profileHidden = ($content['cv']['profile']['hidden'] ?? false) || CvSections::isHidden($content['cv'] ?? [], 'profile');

        return $type === 'cv' ? $profileHidden : (bool) ($content['summary_hidden'] ?? $profileHidden);
    }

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
