<script setup lang="ts">
import { useRoute } from 'vue-router';
import Dashboard from './Dashboard.vue';
import HeaderActionSamples from '../components/HeaderActionSamples.vue';
const route=useRoute();
</script>
<template><Dashboard><template #before-summary><HeaderActionSamples v-if="route.name==='ST-091'" /></template></Dashboard></template>
