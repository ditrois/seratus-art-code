<script setup>
import { ShieldCheckIcon } from '@heroicons/vue/24/outline';
import ApplicationLogo from './ApplicationLogo.vue';
defineProps({ type: String });
</script>

<template>
    <div v-if="type === 'login'" aria-hidden="true" class="flex aspect-square items-center justify-center">
        <div class="flex h-60 w-60 flex-col items-center justify-center gap-5 rounded-3xl border border-white/30 bg-white/10 p-8 shadow-lg">
            <ApplicationLogo class="h-24 w-24" />
            <p class="text-lg font-semibold tracking-widest">SERATUS ART</p>
            <ShieldCheckIcon class="h-10 w-10 text-white/80" />
        </div>
    </div>
</template>
