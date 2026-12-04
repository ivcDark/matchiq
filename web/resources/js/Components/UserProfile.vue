<script setup>
import PlayerAvatar from '@/Components/PlayerAvatar.vue';
import SeasonNote from '@/Components/SeasonNote.vue';
import { formatPoints, pickStatusText } from '@/lib/rating';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

/**
 * Общий шаблон профиля игрока: /users/{id}.
 * Данные: сводка рейтинга + история picks (без приватных полей и настроек).
 */
const props = defineProps({
    profile: { type: Object, required: true },
    season: { type: Object, default: null },
    ratings: { type: Array, default: () => [] },
    championships: { type: Array, default: () => [] },
    bestPick: { type: Object, default: null },
    frequentEvents: { type: Array, default: () => [] },
    picks: { type: Array, default: () => [] },
});

const page = usePage();
const activeCategory = ref(props.frequentEvents[0]?.id ?? null);

const currentCategory = computed(
    () => props.frequentEvents.find((c) => c.id === activeCategory.value) ?? null,
);

const maxEventCount = computed(() =>
    Math.max(1, ...(currentCategory.value?.items ?? []).map((i) => i.count)),
);

const maxChampionshipPicks = computed(() =>
    Math.max(1, ...props.championships.map((c) => c.picks)),
);

function formatNumber(n) {
    if (n === null || n === undefined) return '—';
    return new Intl.NumberFormat('ru-RU').format(n);
}

function hitTone(accuracy) {
    if (accuracy >= 55) return 'is-good';
    if (accuracy < 45) return 'is-bad';
    return 'is-mid';
}

function statusClass(status) {
    return {
        'is-won': status === 'won',
        'is-lost': status === 'lost',
        'is-pending': status === 'pending',
    };
}

function formatKickoff(iso) {
    if (!iso) return '';
    return new Intl.DateTimeFormat('ru-RU', {
        timeZone: page.props.appTimezone || 'Europe/Moscow',
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(iso));
}

function pointsLabel(pick) {
    if (pick.status === 'won') return formatPoints(pick.points);
    if (pick.status === 'lost') return '0';
    return '—';
}

function tileMeta(r) {
    if (!r.picks) return 'нет прогнозов';
    if (r.accuracy === null || r.accuracy === undefined) {
        return `${r.correct} из ${r.picks}`;
    }
    return `${r.correct} из ${r.picks} · ${r.accuracy}%`;
}
</script>

<template>
    <div class="miq-up">
        <Link :href="route('leaderboard')" class="miq-up-back">
            ← К рейтингу
        </Link>

        <section class="miq-panel miq-up-hero">
            <PlayerAvatar :name="profile.nick" size="lg" />
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="miq-display truncate text-2xl font-bold text-miq-ink sm:text-3xl">
                        {{ profile.nick }}
                    </h1>
                    <span v-if="profile.is_me" class="miq-lb-me-tag">Это вы</span>
                </div>
                <p class="mt-1 text-sm text-miq-muted">
                    На PickStat с {{ profile.registered_label }}
                </p>
            </div>
            <dl class="miq-up-hero-stats">
                <div>
                    <dt>Место</dt>
                    <dd class="num-display">
                        <template v-if="profile.rank">
                            {{ profile.rank }}
                            <span class="miq-up-of">из {{ formatNumber(profile.total_players) }}</span>
                        </template>
                        <template v-else>—</template>
                    </dd>
                </div>
                <div>
                    <dt>Очки</dt>
                    <dd class="num-display is-points">{{ formatNumber(profile.points) }}</dd>
                </div>
            </dl>
        </section>

        <section class="miq-panel" aria-labelledby="up-picks">
            <div class="miq-panel-head">
                <h2 id="up-picks" class="miq-panel-title">Ставки</h2>
            </div>

            <p v-if="picks.length === 0" class="p-6 text-center text-sm text-miq-muted">
                Пока нет выбранных событий.
            </p>

            <ul v-else class="divide-y divide-miq-line/50">
                <li
                    v-for="pick in picks"
                    :key="pick.id"
                    class="flex items-start justify-between gap-3 px-3.5 py-3"
                >
                    <div class="min-w-0">
                        <Link
                            :href="route('matches.show', pick.match_id)"
                            class="block truncate text-sm font-semibold text-miq-ink hover:underline"
                        >
                            {{ pick.match }}
                        </Link>
                        <p class="mt-0.5 truncate text-xs text-miq-muted">
                            <span v-if="pick.league">{{ pick.league }} · </span>
                            {{ pick.market }} · {{ pick.event }}
                        </p>
                        <p class="mt-0.5 text-xs text-miq-muted">
                            Вероятность на момент выбора:
                            <span class="font-semibold text-miq-ink-soft">{{ pick.probability }}%</span>
                            <span v-if="pick.kickoff_at"> · {{ formatKickoff(pick.kickoff_at) }}</span>
                        </p>
                    </div>
                    <div class="shrink-0 text-right">
                        <p
                            class="num-display text-lg"
                            :class="pick.status === 'won' ? 'text-miq-pitch-deep' : 'text-miq-muted'"
                        >
                            {{ pointsLabel(pick) }}
                        </p>
                        <p class="miq-pick-status" :class="statusClass(pick.status)">
                            {{ pickStatusText({ status: pick.status, points: pick.points }) }}
                        </p>
                    </div>
                </li>
            </ul>
        </section>

        <section class="miq-panel" aria-labelledby="up-rating">
            <div class="miq-panel-head">
                <h2 id="up-rating" class="miq-panel-title">Рейтинг</h2>
                <Link
                    :href="`${route('leaderboard')}#how-it-works`"
                    class="miq-up-rules-link"
                >
                    Как считаются очки
                </Link>
            </div>
            <div class="miq-up-tiles">
                <div
                    v-for="r in ratings"
                    :key="r.id"
                    class="miq-up-tile"
                    :title="r.id === 'season' ? season?.hint : undefined"
                >
                    <div class="miq-up-tile-label">
                        {{ r.label }}
                        <span v-if="r.caption" class="miq-up-tile-caption">{{ r.caption }}</span>
                    </div>
                    <div class="num-display miq-up-tile-rank">
                        <template v-if="r.rank">
                            <span class="miq-up-hash">№</span>{{ r.rank }}
                        </template>
                        <template v-else>—</template>
                    </div>
                    <div class="num-display miq-up-tile-points">
                        {{ formatNumber(r.points) }} <span>очков</span>
                    </div>
                    <div class="miq-up-tile-meta">
                        {{ tileMeta(r) }}
                    </div>
                </div>
            </div>
            <SeasonNote v-if="season" :season="season" class="miq-up-season" />
        </section>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="miq-panel" aria-labelledby="up-leagues">
                <div class="miq-panel-head">
                    <h2 id="up-leagues" class="miq-panel-title">Любимые чемпионаты</h2>
                </div>
                <ul v-if="championships.length" class="miq-up-bars">
                    <li v-for="(c, index) in championships" :key="c.id">
                        <div class="miq-up-bar-row">
                            <span class="truncate font-semibold text-miq-ink">{{ c.name }}</span>
                            <span class="num-display miq-up-bar-value">
                                {{ c.share }}% <span>· {{ c.picks }}</span>
                            </span>
                        </div>
                        <div class="miq-up-bar-track">
                            <div
                                class="miq-up-bar-fill"
                                :class="{ 'is-lead': index === 0 }"
                                :style="{ width: `${Math.max(3, (c.picks / maxChampionshipPicks) * 100)}%` }"
                            />
                        </div>
                    </li>
                </ul>
                <p v-else class="miq-scorers-empty">Пока нет прогнозов</p>
            </section>

            <section class="miq-panel" aria-labelledby="up-best">
                <div class="miq-panel-head">
                    <h2 id="up-best" class="miq-panel-title">Самый удачный исход</h2>
                </div>
                <div v-if="bestPick" class="miq-up-best">
                    <div class="flex flex-wrap items-center gap-2">
                        <span v-if="bestPick.league" class="miq-league-badge">{{ bestPick.league }}</span>
                        <span class="text-xs text-miq-muted">{{ bestPick.date_label }}</span>
                    </div>
                    <Link
                        v-if="bestPick.match_id"
                        :href="route('matches.show', bestPick.match_id)"
                        class="mt-2 block text-base font-semibold text-miq-ink hover:underline"
                    >
                        {{ bestPick.match }}
                    </Link>
                    <div v-else class="mt-2 text-base font-semibold text-miq-ink">{{ bestPick.match }}</div>
                    <div class="mt-0.5 text-sm text-miq-ink-soft">
                        {{ bestPick.market }}: <strong>{{ bestPick.event }}</strong>
                    </div>
                    <dl class="miq-up-best-stats">
                        <div>
                            <dt>Вероятность</dt>
                            <dd class="num-display">{{ bestPick.probability }}%</dd>
                        </div>
                        <div>
                            <dt>Коэффициент</dt>
                            <dd class="num-display">{{ Number(bestPick.odds).toFixed(2) }}</dd>
                        </div>
                        <div>
                            <dt>Очки</dt>
                            <dd class="num-display is-points">+{{ bestPick.points }}</dd>
                        </div>
                    </dl>
                </div>
                <p v-else class="miq-scorers-empty">Пока нет угаданных прогнозов</p>
            </section>
        </div>

        <section class="miq-panel" aria-labelledby="up-events">
            <div class="miq-panel-head">
                <h2 id="up-events" class="miq-panel-title">Самые частые события</h2>
            </div>
            <div class="px-3.5 pb-3.5 pt-3">
                <div
                    v-if="frequentEvents.length"
                    class="miq-up-cat-tabs"
                    role="tablist"
                    aria-label="Категория событий"
                >
                    <button
                        v-for="c in frequentEvents"
                        :key="c.id"
                        type="button"
                        role="tab"
                        class="miq-widget-tab"
                        :class="{ 'is-active': activeCategory === c.id }"
                        :aria-selected="activeCategory === c.id"
                        @click="activeCategory = c.id"
                    >
                        {{ c.label }}
                    </button>
                </div>

                <template v-if="currentCategory && currentCategory.items.length">
                    <div class="miq-up-events-head">
                        <span>Событие</span>
                        <span>Прогнозов</span>
                        <span>Угадано</span>
                    </div>
                    <ul class="miq-up-events">
                        <li v-for="item in currentCategory.items" :key="item.name">
                            <div class="miq-up-event-name">
                                <span class="truncate font-medium text-miq-ink">{{ item.name }}</span>
                                <div class="miq-up-bar-track is-thin">
                                    <div
                                        class="miq-up-bar-fill"
                                        :style="{ width: `${Math.max(4, (item.count / maxEventCount) * 100)}%` }"
                                    />
                                </div>
                            </div>
                            <span class="num-display miq-up-event-count">{{ item.count }}</span>
                            <span class="num-display miq-up-event-hit" :class="hitTone(item.accuracy)">
                                {{ item.accuracy }}%
                            </span>
                        </li>
                    </ul>
                </template>
                <p v-else class="miq-scorers-empty">Пока нет прогнозов в этой категории</p>
            </div>
        </section>
    </div>
</template>
