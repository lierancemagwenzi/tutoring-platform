<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One full page load of the app, recorded for the admin Analytics page.
 */
class SiteVisit extends Model
{
    public const TIMEZONE = 'Africa/Johannesburg';

    public const UPDATED_AT = null;

    // visited_on is deliberately left uncast: it's stored and compared as a
    // plain 'Y-m-d' string, which a date cast would turn into a datetime.
    protected $fillable = ['visitor_id', 'user_id', 'ref', 'path', 'visited_on'];

    public static function today(): string
    {
        return now(self::TIMEZONE)->toDateString();
    }
}
