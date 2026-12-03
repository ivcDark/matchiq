<script setup>
import { computed } from 'vue';
import { hasResultProbs, resultProbMaxKey } from '@/lib/matchProbs';

const props = defineProps({
    match: { type: Object, required: true },
    size: { type: String, default: 'md' },
    /** Можно выбрать исход (окно открыто и нет сохранённого pick). */
    selectable: { type: Boolean, default: false },
    /** outcome_id в корзине для этого матча */
    cartOutcomeId: { type: Number, default: null },
    /** outcome_id сохранённого прогноза */
    pickedOutcomeId: { type: Number, default: null },
});

const emit = defineEmits(['select']);

const known = computed(() => hasResultProbs(props.match));
const topKey = computed(() => resultProbMaxKey(props.match));

/** Очки рейтинга: с бэка (result_outcomes) или 100 − %. */
function tilePoints(prob, outcome) {
    if (typeof outcome?.points === 'number') return outcome.points;
    if (typeof prob !== 'number') return null;
    return Math.round(100 * (1 - Math.min(100, Math.max(0, prob)) / 100));
}

const tiles = computed(() => {
    const outcomes = props.match?.result_outcomes || {};
    return [
        { key: 'home', label: 'П1', value: props.match.prob_home, outcome: outcomes.home || null },
        { key: 'draw', label: 'Х', value: props.match.prob_draw, outcome: outcomes.draw || null },
        { key: 'away', label: 'П2', value: props.match.prob_away, outcome: outcomes.away || null },
    ].map((t) => ({ ...t, points: tilePoints(t.value, t.outcome) }));
});

const ariaLabel = computed(() => (known.value
    ? tiles.value.map((t) => `${t.label} ${t.value}% +${t.points}`).join(' · ')
    : 'Прогноз появится позже'));

function tileCanSelect(tile) {
    return props.selectable && known.value && !!tile.outcome?.id;
}

function onSelect(tile, event) {
    event?.preventDefault?.();
    event?.stopPropagation?.();
    if (!tileCanSelect(tile)) return;
    emit('select', tile.outcome);
}
</script>

<template>
    <div
        class="miq-prob3"
        :class="[`miq-prob3--${size}`, { 'is-empty': !known, 'is-interactive': selectable && known }]"
        role="group"
        :aria-label="ariaLabel"
        :title="known ? undefined : 'Прогноз появится позже'"
        @click.stop
    >
        <component
            :is="tileCanSelect(t) ? 'button' : 'span'"
            v-for="t in tiles"
            :key="t.key"
            class="miq-prob3-tile"
            :type="tileCanSelect(t) ? 'button' : undefined"
            :class="{
                'is-top': known && topKey === t.key,
                'is-in-cart': t.outcome && cartOutcomeId === t.outcome.id,
                'is-picked': t.outcome && pickedOutcomeId === t.outcome.id,
                'is-selectable': tileCanSelect(t),
            }"
            :aria-pressed="tileCanSelect(t)
                ? (cartOutcomeId === t.outcome.id || pickedOutcomeId === t.outcome.id)
                : undefined"
            :aria-label="known
                ? `${t.label} ${t.value}%, +${t.points}${tileCanSelect(t) ? ', выбрать исход' : ''}`
                : t.label"
            @click="onSelect(t, $event)"
        >
            <span class="miq-prob3-label">{{ t.label }}</span>
            <span class="miq-prob3-meta">
                <span class="miq-prob3-val">{{ known ? `${t.value}%` : '—' }}</span>
                <span v-if="known && t.points != null" class="miq-prob3-pts">+{{ t.points }}</span>
            </span>
        </component>
    </div>
</template>
