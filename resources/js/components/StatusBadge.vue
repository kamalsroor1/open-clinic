<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ status: string; label: string }>();

const tone = computed(() => {
    switch (props.status) {
        case 'done':
        case 'paid':
            return 'bg-emerald-50 text-emerald-700 ring-emerald-600/20';
        case 'arrived':
            return 'bg-sky-50 text-sky-700 ring-sky-600/20';
        case 'confirmed':
            return 'bg-teal-50 text-teal-700 ring-teal-600/20';
        case 'booked':
        case 'draft':
            return 'bg-slate-50 text-slate-700 ring-slate-500/20';
        case 'no_show':
        case 'overdue':
            return 'bg-rose-50 text-rose-700 ring-rose-600/20';
        case 'issued':
        case 'partially_paid':
        case 'pending_approval':
            return 'bg-amber-50 text-amber-800 ring-amber-600/20';
        default:
            return 'bg-zinc-100 text-zinc-500 ring-zinc-500/20 line-through decoration-zinc-400/60';
    }
});
</script>

<template>
    <span
        :class="[
            'inline-flex shrink-0 items-center rounded-md px-2 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset',
            tone,
        ]"
    >
        {{ label }}
    </span>
</template>
