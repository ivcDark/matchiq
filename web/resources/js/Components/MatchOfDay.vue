<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import MatchProbTiles from '@/Components/MatchProbTiles.vue';
import TeamLogo from '@/Components/TeamLogo.vue';

const props = defineProps({
    match: { type: Object, required: true },
    href: { type: String, required: true },
    leagueLabel: { type: String, default: '' },
    time: { type: String, default: '' },
    selectable: { type: Boolean, default: false },
    cartOutcomeId: { type: Number, default: null },
});

defineEmits(['select-outcome']);

const preview = computed(() => (typeof props.match.preview === 'string' ? props.match.preview.trim() : ''));
</script>

<template>
    <article class="miq-motd" aria-label="Матч дня">
        <div class="miq-motd-head">
            <span class="miq-motd-badge">Матч дня</span>
            <p class="truncate text-xs font-medium text-miq-ink-soft">
                <span v-if="leagueLabel">{{ leagueLabel }}</span>
                <span v-if="leagueLabel && time" class="mx-1 text-miq-muted" aria-hidden="true">·</span>
                <span v-if="time" class="tabular-nums">{{ time }}</span>
            </p>
        </div>

        <div class="miq-motd-body">
            <div class="miq-motd-teams miq-display">
                <span class="miq-motd-team">
                    <TeamLogo :src="match.home_logo" :name="match.home" :size="28" />
                    <span class="miq-motd-name">{{ match.home }}</span>
                </span>
                <span class="miq-motd-vs" aria-hidden="true">—</span>
                <span class="miq-motd-team miq-motd-team--away">
                    <span class="miq-motd-name">{{ match.away }}</span>
                    <TeamLogo :src="match.away_logo" :name="match.away" :size="28" />
                </span>
            </div>

            <MatchProbTiles
                :match="match"
                size="lg"
                :selectable="selectable"
                :cart-outcome-id="cartOutcomeId"
                :picked-outcome-id="match.user_pick?.outcome_id ?? null"
                @select="$emit('select-outcome', $event)"
            />

            <div class="miq-motd-foot">
                <p v-if="preview" class="miq-motd-preview">
                    <span class="miq-motd-ai">AI</span>
                    {{ preview }}
                </p>
                <p v-else-if="match.user_pick" class="miq-motd-user-pick">
                    Ваш прогноз: <b>{{ match.user_pick.label }}</b>
                    <span>· +{{ match.user_pick.potential_points }} при успехе</span>
                </p>
                <Link :href="href" class="miq-motd-cta">
                    {{ match.user_pick ? 'Открыть прогноз' : 'Сделать прогноз' }}
                </Link>
            </div>
        </div>
    </article>
</template>
