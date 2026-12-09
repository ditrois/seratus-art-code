<script setup>
import { InboxIcon } from '@heroicons/vue/24/outline';
defineProps({ name: String });
</script>

<template>
    <InboxIcon v-if="name === 'nodata'" aria-hidden="true" />
</template>
