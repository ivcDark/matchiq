<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import CountryFlag from '@/Components/CountryFlag.vue';
import MatchProbTiles from '@/Components/MatchProbTiles.vue';
import TeamLogo from '@/Components/TeamLogo.vue';

const props = defineProps({
    match: { type: Object, required: true },
    href: { type: String, required: true },
    leagueLabel: { type: String, default: '' },
    leagueId: { type: String, default: '' },
    leagueCountry: { type: String, default: '' },
    leagueCountryCode: { type: String, default: null },
    /** Ссылка на страницу турнира; клик не открывает матч */
    tournamentHref: { type: String, default: '' },
    time: { type: String, default: '' },
    selectable: { type: Boolean, default: false },
    cartOutcomeId: { type: Number, default: null },
});

defineEmits(['select-outcome']);

const preview = computed(() => (typeof props.match.preview === 'string' ? props.match.preview.trim() : ''));
const footVisible = computed(() => !!preview.value || !!props.match.user_pick);

function openTournament(event) {
    event.preventDefault();
    event.stopPropagation();
    if (!props.tournamentHref) return;
    router.visit(props.tournamentHref);
}
</script>

<template>
    <Link :href="href" class="miq-motd" aria-label="Матч дня">
        <div class="miq-motd-head">
            <span class="miq-motd-badge">Матч дня</span>
            <p class="miq-motd-meta truncate text-xs font-medium text-miq-ink-soft">
                <button
                    v-if="leagueLabel && tournamentHref"
                    type="button"
                    class="miq-motd-league"
                    :title="`${leagueLabel} — страница турнира`"
                    @click="openTournament"
                >
                    <CountryFlag :league="leagueId" :country="leagueCountry" :code="leagueCountryCode" />
                    <span class="truncate">{{ leagueLabel }}</span>
                </button>
                <span v-else-if="leagueLabel" class="miq-motd-league is-static">
                    <CountryFlag :league="leagueId" :country="leagueCountry" :code="leagueCountryCode" />
                    <span class="truncate">{{ leagueLabel }}</span>
                </span>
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

            <div v-if="footVisible" class="miq-motd-foot">
                <p v-if="preview" class="miq-motd-preview">
                    <span class="miq-motd-ai">AI</span>
                    {{ preview }}
                </p>
                <p v-else-if="match.user_pick" class="miq-motd-user-pick">
                    Ваш прогноз: <b>{{ match.user_pick.label }}</b>
                    <span>· +{{ match.user_pick.potential_points }} при успехе</span>
                </p>
            </div>
        </div>
    </Link>
</template>
