<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();

const oauth = computed(() => page.props.oauth || { yandex: false, vk: false });

function hrefFor(provider) {
    return route('oauth.redirect', { provider });
}
</script>

<template>
    <div class="space-y-2.5">
        <div class="miq-auth-divider" role="separator">
            <span>или</span>
        </div>

        <a
            :href="hrefFor('yandex')"
            class="miq-oauth-btn is-yandex"
        >
            <svg class="miq-oauth-icon" viewBox="3.45 4 16 16" aria-hidden="true">
                <path
                    fill="#fff"
                    d="M13.32 7.666h-.924c-1.694 0-2.585.858-2.585 2.123 0 1.43.616 2.1 1.881 2.959l1.045.704-3.003 4.487H7.49l2.695-4.014c-1.55-1.111-2.42-2.19-2.42-4.015 0-2.288 1.595-3.85 4.62-3.85h3.003v11.868H13.32V7.666z"
                />
            </svg>
            <span>Войти через Яндекс ID</span>
            <span
                v-if="!oauth.yandex"
                class="miq-oauth-hint"
            >скоро</span>
        </a>

        <a
            :href="hrefFor('vk')"
            class="miq-oauth-btn is-vk"
        >
            <svg class="miq-oauth-icon" viewBox="2.5 3.5 19 17" aria-hidden="true">
                <path
                    fill="#fff"
                    d="M19.376 17.123h-1.744c-.66 0-.862-.525-2.049-1.714-1.033-1-1.49-1.135-1.744-1.135-.356 0-.458.102-.458.593v1.575c0 .424-.135.678-1.253.678-1.846 0-3.896-1.118-5.335-3.202C4.624 10.857 4.03 8.57 4.03 8.096c0-.254.102-.491.593-.491h1.744c.44 0 .61.203.78.677.863 2.49 2.303 4.675 2.896 4.675.22 0 .322-.102.322-.66V9.721c-.068-1.186-.695-1.287-.695-1.71 0-.204.17-.407.44-.407h2.744c.373 0 .508.203.508.643v3.473c0 .372.17.508.271.508.22 0 .407-.136.813-.542 1.254-1.406 2.151-3.574 2.151-3.574.119-.254.322-.491.763-.491h1.744c.525 0 .644.27.525.643-.22 1.017-2.354 4.031-2.354 4.031-.186.305-.254.44 0 .78.186.254.796.779 1.203 1.253.745.847 1.32 1.558 1.473 2.05.17.49-.085.744-.576.744z"
                />
            </svg>
            <span>Войти через VK ID</span>
            <span
                v-if="!oauth.vk"
                class="miq-oauth-hint"
            >скоро</span>
        </a>
    </div>
</template>
