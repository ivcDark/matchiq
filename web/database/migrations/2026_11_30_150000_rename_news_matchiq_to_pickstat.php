<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ребрендинг MatchIQ → PickStat: slug/картинки/рубрика демо-новостей, уже лежащих в БД.
 */
return new class extends Migration
{
    private const SLUGS = [
        'matchiq-how-to-read-probabilities' => 'pickstat-how-to-read-probabilities',
        'matchiq-model-trust-hit-rate' => 'pickstat-model-trust-hit-rate',
        'matchiq-rating-season-start' => 'pickstat-rating-season-start',
    ];

    public function up(): void
    {
        foreach (self::SLUGS as $old => $new) {
            DB::table('news_items')->where('slug', $old)->update([
                'slug' => $new,
                'image_url' => "/images/news/{$new}.svg",
            ]);
        }

        DB::table('news_items')->where('tag', 'MatchIQ')->update(['tag' => 'PickStat']);
    }

    public function down(): void
    {
        foreach (self::SLUGS as $old => $new) {
            DB::table('news_items')->where('slug', $new)->update([
                'slug' => $old,
                'image_url' => "/images/news/{$old}.svg",
            ]);
        }

        DB::table('news_items')->where('tag', 'PickStat')->update(['tag' => 'MatchIQ']);
    }
};
