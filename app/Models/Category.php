<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $id
 * @property string $topic_id
 * @property string $title
 * @property string|null $source
 * @property string|null $as_of
 * @property string|null $description
 * @property-read \App\Models\Topic $topic
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Answer> $answers
 */
class Category extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $fillable = [
        'user_id',
        'topic_id',
        'title',
        'source',
        'as_of',
        'description',
        'played_at',
        'is_starter',
        'pack_key',
    ];

    protected $casts = [
        'played_at' => 'datetime',
        'is_starter' => 'boolean',
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\Topic, $this>
     */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Answer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class)->orderBy('position');
    }

    /**
     * Formatted attribution line combining source and as-of date (e.g. "Netflix · As of Dec 2024").
     */
    public function getAttributionAttribute(): ?string
    {
        $source = trim((string) ($this->source ?? ''));
        $asOf = trim((string) ($this->as_of ?? ''));

        if ($source !== '' && $asOf !== '') {
            $asOfLabel = stripos($asOf, 'as of') === 0 ? $asOf : 'As of ' . $asOf;
            return $source . ' · ' . $asOfLabel;
        }

        if ($source !== '') {
            return $source;
        }

        if ($asOf !== '') {
            return stripos($asOf, 'as of') === 0 ? $asOf : 'As of ' . $asOf;
        }

        return null;
    }
}
