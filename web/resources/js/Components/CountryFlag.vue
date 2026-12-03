<script setup>
import { computed } from 'vue';

/**
 * Коды flagcdn.com: Англия → gb-eng (не UK), Европа → eu.
 * Без emoji — они ломаются на части ОС.
 */
const SPECIAL = {
    Россия: 'ru',
    Англия: 'gb-eng',
    Испания: 'es',
    Италия: 'it',
    Германия: 'de',
    Франция: 'fr',
    Европа: 'eu',
    Нидерланды: 'nl',
};

const props = defineProps({
    country: { type: String, default: '' },
    /** ISO / flagcdn-код с бэка (приоритетнее имени страны) */
    code: { type: String, default: null },
});

const flagCode = computed(() => {
    if (props.code) return String(props.code).toLowerCase();
    return SPECIAL[props.country] || null;
});

const src = computed(() => (flagCode.value ? `https://flagcdn.com/w20/${flagCode.value}.png` : null));
const srcset = computed(() => (flagCode.value ? `https://flagcdn.com/w40/${flagCode.value}.png 2x` : null));
</script>

<template>
    <img
        v-if="src"
        class="miq-league-tab-flag"
        :src="src"
        :srcset="srcset"
        alt=""
        width="18"
        height="14"
        loading="lazy"
        decoding="async"
        aria-hidden="true"
    />
</template>
