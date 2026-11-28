<?php

namespace App\Models;

use Database\Factories\GameOfficialFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameOfficial extends Model
{
    /** @use HasFactory<GameOfficialFactory> */
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'game_officials';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'game_id',
        'official_id',
        'name_snapshot',
        'country_snapshot',
        'role',
        'shirt_number',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'game_id' => 'integer',
            'official_id' => 'integer',
        ];
    }

    /**
     * Get the game this official was assigned to.
     *
     * @return BelongsTo<Game, $this>
     */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class, 'game_id');
    }

    /**
     * Get the source official model, if linked.
     *
     * @return BelongsTo<Official, $this>
     */
    public function official(): BelongsTo
    {
        return $this->belongsTo(Official::class, 'official_id');
    }

    /**
     * Determine if this is a temporary / ad-hoc official.
     */
    public function isTemporary(): bool
    {
        return $this->official_id === null;
    }
}
