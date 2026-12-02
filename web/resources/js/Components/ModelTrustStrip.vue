<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <section class="miq-trust" aria-label="Как работает рейтинг">
        <div class="miq-trust-row">
            <div class="miq-trust-steps">
                <span><b>1</b> Выберите один прогноз</span>
                <span class="miq-trust-arrow" aria-hidden="true">→</span>
                <span><b>2</b> Получите очки за верный риск</span>
                <span class="miq-trust-arrow" aria-hidden="true">→</span>
                <span><b>3</b> Поднимайтесь в рейтинге</span>
            </div>
            <Link :href="route('leaderboard')" class="miq-trust-cta">
                Как считаются очки
                <span aria-hidden="true">→</span>
            </Link>
        </div>
    </section>
</template>
