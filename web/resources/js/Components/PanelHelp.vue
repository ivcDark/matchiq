<script setup>
import { onMounted, onUnmounted, ref } from 'vue';

defineProps({
    /** Короткий текст: что за данные в блоке */
    text: { type: String, required: true },
    /** Подпись для screen reader / title */
    label: { type: String, default: 'Что за данные' },
});

const open = ref(false);

const closeOnEscape = (e) => {
    if (e.key === 'Escape') open.value = false;
};

onMounted(() => document.addEventListener('keydown', closeOnEscape));
onUnmounted(() => document.removeEventListener('keydown', closeOnEscape));
</script>

<template>
    <div class="miq-panel-help">
        <button
            type="button"
            class="miq-panel-help-btn"
            :aria-expanded="open"
            :aria-label="label"
            :title="label"
            @click.stop="open = !open"
        >
            ?
        </button>

        <div
            v-show="open"
            class="miq-panel-help-backdrop"
            aria-hidden="true"
            @click="open = false"
        />

        <Transition
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="opacity-0 translate-y-0.5"
            enter-to-class="opacity-100 translate-y-0"
            leave-active-class="transition duration-100 ease-in"
            leave-from-class="opacity-100 translate-y-0"
            leave-to-class="opacity-0 translate-y-0.5"
        >
            <div
                v-show="open"
                class="miq-panel-help-pop"
                role="dialog"
                :aria-label="label"
                @click.stop
            >
                <p class="miq-panel-help-text">{{ text }}</p>
            </div>
        </Transition>
    </div>
</template>
