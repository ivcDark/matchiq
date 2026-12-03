<script setup>
import { computed } from 'vue';

/**
 * Коды flagcdn.com: Англия → gb-eng (не UK), Европа → eu.
 * Без emoji — они ломаются на части ОС.
 * WW/EUR с бэка — невалидны для flagcdn (дают soccer-ball placeholder).
 */
const SPECIAL = {
    Россия: 'ru',
    Англия: 'gb-eng',
    Испания: 'es',
    Италия: 'it',
    Германия: 'de',
    Франция: 'fr',
    Европа: 'eu',
    World: 'eu',
    Нидерланды: 'nl',
};

const INVALID_FLAG_CODES = new Set(['ww', 'eur', 'world', 'int', 'xx']);

/** ЛЧ / ЛЕ / ЛК — логотип турнира вместо флага «Европа». */
const EURO_LOGOS = {
    'champions-league': 'https://s.scr365.net/s1/logo/21_69_9/to3rP5Z_16_19.svg',
    'europa-league': 'https://s.scr365.net/s1/logo/24_213_9/cH834G2W_16_20.png',
    'conference-league': 'https://s.scr365.net/s1/logo/24_188_10/CEUPcTo_16_2032.png',
    ЛЧ: 'https://s.scr365.net/s1/logo/21_69_9/to3rP5Z_16_19.svg',
    ЛЕ: 'https://s.scr365.net/s1/logo/24_213_9/cH834G2W_16_20.png',
    ЛК: 'https://s.scr365.net/s1/logo/24_188_10/CEUPcTo_16_2032.png',
    UCL: 'https://s.scr365.net/s1/logo/21_69_9/to3rP5Z_16_19.svg',
    UEL: 'https://s.scr365.net/s1/logo/24_213_9/cH834G2W_16_20.png',
    UECL: 'https://s.scr365.net/s1/logo/24_188_10/CEUPcTo_16_2032.png',
};

const props = defineProps({
    country: { type: String, default: '' },
    /** ISO / flagcdn-код с бэка (приоритетнее имени страны, кроме WW/EUR) */
    code: { type: String, default: null },
    /** slug лиги (`champions-league`) или short (`ЛЧ`) — для еврокубковых логотипов */
    league: { type: String, default: '' },
});

const euroLogo = computed(() => {
    const key = String(props.league || '').trim();
    return key ? (EURO_LOGOS[key] || null) : null;
});

const flagCode = computed(() => {
    if (euroLogo.value) return null;
    const raw = props.code ? String(props.code).toLowerCase() : '';
    if (raw && !INVALID_FLAG_CODES.has(raw)) return raw;
    return SPECIAL[props.country] || null;
});

const src = computed(() => {
    if (euroLogo.value) return euroLogo.value;
    return flagCode.value ? `https://flagcdn.com/w20/${flagCode.value}.png` : null;
});

const srcset = computed(() => {
    if (euroLogo.value || !flagCode.value) return undefined;
    return `https://flagcdn.com/w40/${flagCode.value}.png 2x`;
});
</script>

<template>
    <img
        v-if="src"
        class="miq-league-tab-flag"
        :class="{ 'is-logo': !!euroLogo }"
        :src="src"
        :srcset="srcset"
        alt=""
        width="18"
        height="14"
        loading="lazy"
        decoding="async"
        referrerpolicy="no-referrer"
        aria-hidden="true"
    />
</template>
