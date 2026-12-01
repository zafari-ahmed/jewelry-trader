<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * A metals feed, as a data row.
 *
 * Adding one is a record and a form, never a deploy. What differs between
 * feeds in practice: where to call, how the key is presented, where the
 * rates sit in the reply, what the keys are called, and the unit and
 * direction they are quoted in.
 */
class MetalRateProvider extends Model
{
    use Auditable;

    protected $fillable = [
        'name', 'slug', 'endpoint', 'auth_style', 'auth_parameter',
        'rates_path', 'symbol_aliases', 'quoted_per_ounce', 'rates_are_inverted', 'is_active',
    ];

    protected $casts = [
        'symbol_aliases' => 'array',
        'quoted_per_ounce' => 'boolean',
        'rates_are_inverted' => 'boolean',
        'is_active' => 'boolean',
    ];

    /**
     * Feed key → the word a jeweller would write in an item record.
     *
     * Lowercased on both sides: a feed may shout its symbols, and nobody
     * types "XAU" into a condition note.
     *
     * @return array<string, string>
     */
    public function aliases(): array
    {
        $aliases = $this->symbol_aliases;

        if (! is_array($aliases)) {
            return [];
        }

        $out = [];

        foreach ($aliases as $symbol => $metal) {
            $out[strtolower(trim((string) $symbol))] = strtolower(trim((string) $metal));
        }

        return $out;
    }
}
