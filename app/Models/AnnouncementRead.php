<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Read (bell) or dismissed (banner) per user; stays in the app, the AccountManager never learns it.
 *
 * @property int $announcement_id
 * @property int $user_id
 * @property CarbonInterface|null $read_at
 * @property CarbonInterface|null $dismissed_at
 */
class AnnouncementRead extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'dismissed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Announcement, $this>
     */
    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }
}
