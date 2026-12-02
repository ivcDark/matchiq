<script setup>
import { formatPoints, pickStatusText } from '@/lib/rating';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    /** Черновик в корзине: { outcomeId, market, label, prob, points } — только пока нет подтверждённого pick */
    cart: { type: Object, default: null },
    /** Подтверждённый прогноз: финальный, сменить нельзя */
    userPick: { type: Object, default: null },
    pickOpen: { type: Boolean, default: false },
    isGuest: { type: Boolean, default: true },
    busy: { type: Boolean, default: false },
    error: { type: String, default: '' },
    justSaved: { type: Boolean, default: false },
});

const emit = defineEmits(['place', 'clear']);

/** После подтверждения корзина не показывается поверх pick — только финальный выбор. */
const draft = computed(() => (props.userPick ? null : props.cart));
const visible = computed(() => !!draft.value || !!props.userPick);
const settled = computed(() => props.userPick && ['won', 'lost', 'void'].includes(props.userPick.status));
const loginHref = computed(() => route('login'));
const registerHref = computed(() => route('register'));
</script>

<template>
    <Transition name="miq-cart">
        <aside
            v-if="visible"
            class="miq-cart-dock"
            aria-label="Ваш прогноз"
            aria-live="polite"
        >
            <div class="miq-cart" :class="{ 'is-saved': justSaved && !draft }">
                <!-- Черновик до подтверждения -->
                <template v-if="draft">
                    <div class="miq-cart-head">
                        <span class="miq-cart-badge">Ваш прогноз</span>
                        <span class="miq-cart-rule">одно событие · после сохранения не изменить</span>
                        <button
                            type="button"
                            class="miq-cart-x"
                            aria-label="Убрать событие из прогноза"
                            :disabled="busy"
                            @click="emit('clear')"
                        >
                            ×
                        </button>
                    </div>

                    <div class="miq-cart-item">
                        <div class="min-w-0">
                            <p class="miq-cart-market">{{ draft.market }}</p>
                            <p class="miq-cart-label">{{ draft.label }}</p>
                        </div>
                        <div class="miq-cart-reward">
                            <span class="miq-cart-pts num-display">{{ formatPoints(draft.points) }}</span>
                            <span class="miq-cart-prob">вероятность {{ draft.prob }}%</span>
                        </div>
                    </div>

                    <p v-if="error" class="miq-cart-error" role="alert">{{ error }}</p>

                    <template v-if="isGuest">
                        <Link :href="loginHref" class="miq-cart-cta">Войти, чтобы сохранить прогноз</Link>
                        <p class="miq-cart-guest">
                            Нет аккаунта?
                            <Link :href="registerHref" class="font-semibold underline-offset-2 hover:underline">Регистрация</Link>
                            · выбранное событие сохранится
                        </p>
                    </template>
                    <button
                        v-else
                        type="button"
                        class="miq-cart-cta"
                        :disabled="busy"
                        @click="emit('place')"
                    >
                        {{ busy ? 'Сохраняем…' : `Сохранить прогноз · ${formatPoints(draft.points)}` }}
                    </button>
                </template>

                <!-- Подтверждённый финальный выбор -->
                <template v-else-if="userPick">
                    <div class="miq-cart-head">
                        <span class="miq-cart-badge" :class="{ 'is-won': userPick.status === 'won', 'is-lost': userPick.status === 'lost' }">
                            {{ justSaved ? 'Прогноз сохранён' : 'Ваш прогноз на матч' }}
                        </span>
                    </div>

                    <div class="miq-cart-item">
                        <div class="min-w-0">
                            <p class="miq-cart-market">{{ userPick.market }}</p>
                            <p class="miq-cart-label">{{ userPick.label }}</p>
                        </div>
                        <div class="miq-cart-reward">
                            <span
                                class="miq-cart-pts num-display"
                                :class="{ 'is-won': userPick.status === 'won', 'is-lost': userPick.status === 'lost' }"
                            >
                                <template v-if="userPick.status === 'won'">{{ formatPoints(userPick.points) }}</template>
                                <template v-else-if="userPick.status === 'lost'">0 баллов</template>
                                <template v-else>{{ formatPoints(userPick.potential_points) }}</template>
                            </span>
                            <span class="miq-cart-prob">
                                {{ settled ? pickStatusText(userPick) : `вероятность ${userPick.probability}% · при успехе` }}
                            </span>
                        </div>
                    </div>

                    <p v-if="error" class="miq-cart-error" role="alert">{{ error }}</p>
                    <p v-if="userPick.status === 'pending' && pickOpen" class="miq-cart-hint">
                        Прогноз зафиксирован — изменить его нельзя.
                    </p>
                </template>
            </div>
        </aside>
    </Transition>
</template>
