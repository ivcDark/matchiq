<script setup>
import InputError from '@/Components/InputError.vue';
import PasswordInput from '@/Components/PasswordInput.vue';
import TournamentSectionNav from '@/Components/TournamentSectionNav.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatPoints, pickStatusText } from '@/lib/rating';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    profile: { type: Object, required: true },
    picks: { type: Array, default: () => [] },
    status: { type: String, default: null },
});

const SECTIONS = [
    { id: 'picks', label: 'Мои ставки' },
    { id: 'settings', label: 'Настройки' },
];
const DEFAULT_SECTION = 'picks';

function sectionFromUrl() {
    if (typeof window === 'undefined') {
        return DEFAULT_SECTION;
    }
    const params = new URLSearchParams(window.location.search);
    const tab = params.get('tab') || window.location.hash.replace('#', '');

    return SECTIONS.some((s) => s.id === tab) ? tab : DEFAULT_SECTION;
}

const section = ref(sectionFromUrl());

watch(section, (id) => {
    const url = id === DEFAULT_SECTION ? route('me') : `${route('me')}?tab=${id}`;
    window.history.replaceState(window.history.state, '', url);
});

const page = usePage();
const flashStatus = computed(() => props.status || page.props.flash?.status || null);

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

const profileForm = useForm({
    name: props.profile.name,
    email: props.profile.email,
});

watch(
    () => props.profile,
    (profile) => {
        profileForm.name = profile.name;
        profileForm.email = profile.email;
        profileForm.clearErrors();
    },
);

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const passwordMismatch = computed(() => {
    if (!passwordForm.password_confirmation) return '';
    if (passwordForm.password !== passwordForm.password_confirmation) {
        return 'Пароли не совпадают.';
    }
    return '';
});

function saveProfile() {
    profileForm.patch(route('profile.update'), {
        preserveScroll: true,
        onSuccess: () => {
            section.value = 'settings';
        },
    });
}

function savePassword() {
    if (passwordMismatch.value) return;
    passwordForm.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset();
            section.value = 'settings';
            router.reload({ only: ['profile', 'status'] });
        },
    });
}
</script>

<template>
    <Head title="Мой профиль" />

    <AppLayout>
        <div class="mx-auto max-w-3xl space-y-4">
            <header class="miq-panel px-4 py-4 sm:px-5">
                <p class="text-xs font-semibold uppercase tracking-wide text-miq-muted">Личный кабинет</p>
                <h1 class="miq-display mt-1 text-3xl font-bold text-miq-ink">{{ profile.name }}</h1>
                <p class="mt-3 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <span class="num-display text-3xl text-miq-pitch">{{ profile.points }}</span>
                    <span class="text-sm text-miq-muted">очков</span>
                    <Link :href="route('leaderboard')" class="text-sm font-semibold text-miq-pitch-deep hover:underline">
                        К рейтингу →
                    </Link>
                </p>
            </header>

            <TournamentSectionNav
                v-model="section"
                :sections="SECTIONS"
                id-prefix="me"
                label="Разделы профиля"
            />

            <div
                v-if="flashStatus"
                class="miq-auth-status"
                role="status"
            >
                {{ flashStatus }}
            </div>

            <section
                v-show="section === 'picks'"
                id="me-panel-picks"
                class="miq-panel"
                role="tabpanel"
                aria-labelledby="me-tab-picks"
            >
                <div class="miq-panel-head">
                    <h2 class="miq-panel-title">Мои ставки</h2>
                </div>

                <p v-if="picks.length === 0" class="p-6 text-center text-sm text-miq-muted">
                    Вы ещё ничего не выбирали.
                    <Link :href="route('matches.index')" class="font-semibold text-miq-pitch hover:underline">
                        К матчам
                    </Link>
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

            <div
                v-show="section === 'settings'"
                id="me-panel-settings"
                class="space-y-4"
                role="tabpanel"
                aria-labelledby="me-tab-settings"
            >
                <section class="miq-panel px-4 py-5 sm:px-5">
                    <h2 class="miq-panel-title">Профиль</h2>
                    <p class="mt-1 text-sm text-miq-muted">
                        Ник виден в рейтинге. Менять имеет смысл только если хотите другое имя.
                    </p>

                    <form class="mt-4 space-y-3.5" @submit.prevent="saveProfile">
                        <div>
                            <label class="miq-label" for="me-name">Ник</label>
                            <input
                                id="me-name"
                                v-model="profileForm.name"
                                type="text"
                                class="miq-input"
                                required
                                maxlength="255"
                                autocomplete="nickname"
                                spellcheck="false"
                            >
                            <p class="mt-1 text-[11px] leading-snug text-miq-muted">
                                При смене ника: от 5 символов, латиница, цифры и _.
                            </p>
                            <InputError class="mt-1.5" :message="profileForm.errors.name" />
                        </div>

                        <div>
                            <label class="miq-label" for="me-email">Email</label>
                            <input
                                id="me-email"
                                v-model="profileForm.email"
                                type="email"
                                class="miq-input"
                                required
                                autocomplete="username"
                            >
                            <InputError class="mt-1.5" :message="profileForm.errors.email" />
                        </div>

                        <div class="flex flex-wrap items-center gap-3 pt-1">
                            <button
                                type="submit"
                                class="miq-btn-primary"
                                :disabled="profileForm.processing"
                            >
                                Сохранить
                            </button>
                            <p
                                v-if="profileForm.recentlySuccessful"
                                class="text-sm font-medium text-miq-pitch-deep"
                            >
                                Сохранено
                            </p>
                        </div>
                    </form>
                </section>

                <section class="miq-panel px-4 py-5 sm:px-5">
                    <h2 class="miq-panel-title">
                        {{ profile.has_password ? 'Смена пароля' : 'Задать пароль' }}
                    </h2>
                    <p class="mt-1 text-sm text-miq-muted">
                        <template v-if="profile.has_password">
                            Укажите текущий пароль и новый (с подтверждением).
                        </template>
                        <template v-else>
                            Вы входите через
                            {{ (profile.oauth_providers || []).join(' / ') || 'соцсеть' }}.
                            Локального пароля ещё нет — можно задать его здесь, чтобы входить и по email.
                        </template>
                    </p>

                    <form class="mt-4 space-y-3.5" @submit.prevent="savePassword">
                        <div v-if="profile.has_password">
                            <label class="miq-label" for="me-current-password">Текущий пароль</label>
                            <PasswordInput
                                id="me-current-password"
                                v-model="passwordForm.current_password"
                                autocomplete="current-password"
                                required
                            />
                            <InputError class="mt-1.5" :message="passwordForm.errors.current_password" />
                        </div>

                        <div>
                            <label class="miq-label" for="me-password">Новый пароль</label>
                            <PasswordInput
                                id="me-password"
                                v-model="passwordForm.password"
                                autocomplete="new-password"
                                required
                            />
                            <p class="mt-1 text-[11px] leading-snug text-miq-muted">
                                Не меньше 8 символов.
                            </p>
                            <InputError class="mt-1.5" :message="passwordForm.errors.password" />
                        </div>

                        <div>
                            <label class="miq-label" for="me-password-confirmation">Подтверждение</label>
                            <PasswordInput
                                id="me-password-confirmation"
                                v-model="passwordForm.password_confirmation"
                                autocomplete="new-password"
                                required
                            />
                            <InputError
                                class="mt-1.5"
                                :message="passwordForm.errors.password_confirmation || passwordMismatch"
                            />
                        </div>

                        <div class="flex flex-wrap items-center gap-3 pt-1">
                            <button
                                type="submit"
                                class="miq-btn-primary"
                                :disabled="passwordForm.processing || !!passwordMismatch"
                            >
                                {{ profile.has_password ? 'Обновить пароль' : 'Задать пароль' }}
                            </button>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
