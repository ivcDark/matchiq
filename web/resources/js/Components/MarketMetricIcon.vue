<script setup>
defineProps({
    /** ai | people */
    kind: { type: String, required: true },
});
</script>

<template>
    <svg
        v-if="kind === 'ai'"
        class="miq-metric-ico"
        viewBox="0 0 16 16"
        fill="none"
        aria-hidden="true"
    >
        <path
            d="M8 1.5l.9 2.7L11.6 5l-2.7.9L8 8.6l-.9-2.7L4.4 5l2.7-.8L8 1.5zM12.5 8.2l.55 1.65L14.7 10.4l-1.65.55-.55 1.65-.55-1.65-1.65-.55 1.65-.55.55-1.65zM3.8 9.4l.45 1.35L5.6 11.2l-1.35.45-.45 1.35-.45-1.35L2 11.2l1.35-.45.45-1.35z"
            fill="currentColor"
        />
    </svg>
    <svg
        v-else
        class="miq-metric-ico"
        viewBox="0 0 16 16"
        fill="none"
        aria-hidden="true"
    >
        <path
            d="M5.5 7.2a2.1 2.1 0 1 0 0-4.2 2.1 2.1 0 0 0 0 4.2zM10.8 7.6a1.85 1.85 0 1 0 0-3.7 1.85 1.85 0 0 0 0 3.7zM2.2 13.2c0-1.85 1.55-3.05 3.3-3.05s3.3 1.2 3.3 3.05v.3H2.2v-.3zM9.2 13.2c.15-1.15.8-2.05 1.75-2.5.45-.2.95-.3 1.45-.3 1.4 0 2.4.9 2.4 2.5v.3H9.2v-.3z"
            fill="currentColor"
        />
    </svg>
</template>
