<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $document_slug
 * @property string $version
 * @property string $body
 */
class LegalVersion extends Model
{
    public $timestamps = false;
}
